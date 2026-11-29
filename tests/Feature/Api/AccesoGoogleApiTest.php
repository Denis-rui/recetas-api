<?php

use App\Actions\Auth\VerificarCredencialGoogle;
use App\Models\User;
use Firebase\JWT\JWT;
use Google\Auth\AccessToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->verificadorGoogle = $this->mock(VerificarCredencialGoogle::class);
});

test('google crea una cuenta verificada sin correo y vuelve a entrar con el mismo identificador', function () {
    Mail::fake();
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('credencial-inicial')->andReturn([
        'sub' => '10987000001',
        'email' => 'nueva@gmail.com',
        'nombre' => 'Nueva Usuaria',
        'correo_acreditado' => true,
    ]);
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('credencial-posterior')->andReturn([
        'sub' => '10987000001',
        'email' => 'nuevo-correo@gmail.com',
        'nombre' => 'Nombre en Google',
        'correo_acreditado' => true,
    ]);

    $primero = $this->postJson('/api/v1/auth/google', ['id_token' => 'credencial-inicial'])
        ->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('usuario.email', 'nueva@gmail.com')
        ->assertJsonPath('usuario.rol', 'usuario')
        ->assertJsonPath('usuario.solo_google', true)
        ->assertJsonPath('usuario.google_vinculado', true);
    $usuario = User::where('email', 'nueva@gmail.com')->sole();
    expect($usuario->email_verified_at)->not->toBeNull();
    $this->withToken($primero->json('token'))->getJson('/api/v1/perfil')->assertOk();

    $this->postJson('/api/v1/auth/google', ['id_token' => 'credencial-posterior'])
        ->assertOk()
        ->assertJsonPath('usuario.id', $usuario->id)
        ->assertJsonPath('usuario.email', 'nueva@gmail.com');
    $this->assertDatabaseMissing('users', ['email' => 'nuevo-correo@gmail.com']);
    Mail::assertNothingOutgoing();
});

test('google rechaza una credencial invalida o un alta con correo de otro proveedor', function () {
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('invalida')->andReturnNull();
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('externa')->andReturn([
        'sub' => '10987000002',
        'email' => 'usuario@outlook.com',
        'nombre' => 'Usuario Externo',
        'correo_acreditado' => false,
    ]);

    $this->postJson('/api/v1/auth/google', ['id_token' => 'invalida'])
        ->assertUnauthorized()->assertJsonMissingPath('token');
    $this->postJson('/api/v1/auth/google', ['id_token' => 'externa'])
        ->assertUnprocessable()->assertJsonMissingPath('token');
    $this->assertDatabaseMissing('users', ['email' => 'usuario@outlook.com']);
});

test('una cuenta manual exige vincular google durante su propia sesion y con su contrasena', function () {
    $manual = User::factory()->create([
        'email' => 'manual@gmail.com',
        'password' => Hash::make('SecretoManual2026*'),
        'rol' => 'usuario',
        'activo' => true,
    ]);
    $credencial = ['id_token' => 'credencial-manual'];
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('credencial-manual')->andReturn([
        'sub' => '10987000003',
        'email' => 'manual@gmail.com',
        'nombre' => 'Nombre Google',
        'correo_acreditado' => true,
    ]);
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('credencial-otro-correo')->andReturn([
        'sub' => '10987000007',
        'email' => 'otra@gmail.com',
        'nombre' => 'Otra Persona',
        'correo_acreditado' => true,
    ]);

    $this->postJson('/api/v1/auth/google', $credencial)->assertConflict()->assertJsonMissingPath('token');
    $this->postJson('/api/v1/perfil/google', $credencial + ['current_password' => 'SecretoManual2026*'])
        ->assertUnauthorized();

    $this->withToken($manual->createToken('Pruebas')->plainTextToken)
        ->postJson('/api/v1/perfil/google', $credencial + ['current_password' => 'Incorrecta'])
        ->assertUnprocessable();
    $this->postJson('/api/v1/perfil/google', [
        'id_token' => 'credencial-otro-correo', 'current_password' => 'SecretoManual2026*',
    ])->assertUnprocessable()->assertJsonValidationErrors('id_token');
    $this->postJson('/api/v1/perfil/google', $credencial + ['current_password' => 'SecretoManual2026*'])
        ->assertOk()
        ->assertJsonPath('usuario.google_vinculado', true)
        ->assertJsonPath('usuario.solo_google', false);

    $this->postJson('/api/v1/auth/google', $credencial)->assertOk()->assertJsonPath('usuario.id', $manual->id);
    $this->postJson('/api/v1/auth/login', [
        'email' => 'manual@gmail.com',
        'password' => 'SecretoManual2026*',
    ])->assertOk()->assertJsonPath('usuario.id', $manual->id);
    expect(User::where('email', 'manual@gmail.com')->count())->toBe(1);
});

test('una cuenta solo google no admite password manual, registro duplicado ni recuperacion', function () {
    Mail::fake();
    $usuario = User::factory()->create([
        'email' => 'solo@gmail.com',
        'google_sub' => '10987000004',
        'solo_google' => true,
        'password' => Hash::make('SecretoInterno2026*'),
        'activo' => true,
    ]);
    $this->postJson('/api/v1/auth/login', [
        'email' => $usuario->email,
        'password' => 'SecretoInterno2026*',
    ])->assertUnauthorized();
    $this->postJson('/api/v1/auth/registro', [
        'name' => 'Duplicada',
        'email' => $usuario->email,
        'password' => 'SecretoInterno2026*',
        'password_confirmation' => 'SecretoInterno2026*',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    $this->postJson('/api/v1/auth/recuperacion/solicitar', ['email' => $usuario->email])->assertOk();
    $this->assertDatabaseMissing('recuperaciones_password', ['user_id' => $usuario->id]);
    $this->withToken($usuario->createToken('Pruebas')->plainTextToken)->putJson('/api/v1/perfil/password', [
        'current_password' => 'SecretoInterno2026*',
        'password' => 'IntentoNuevo2026*',
        'password_confirmation' => 'IntentoNuevo2026*',
    ])->assertUnprocessable();
    $this->patchJson('/api/v1/perfil', [
        'email' => 'otro-correo@example.test',
        'current_password' => 'SecretoInterno2026*',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->patchJson('/api/v1/perfil', ['name' => 'Nombre Editado'])->assertOk()
        ->assertJsonPath('usuario.name', 'Nombre Editado');
    Mail::assertNothingOutgoing();
});

test('google no permite el acceso de una cuenta deshabilitada', function () {
    User::factory()->create([
        'email' => 'inactiva@gmail.com',
        'google_sub' => '10987000005',
        'solo_google' => true,
        'activo' => false,
    ]);
    $this->verificadorGoogle->shouldReceive('ejecutar')->with('credencial-inactiva')->andReturn([
        'sub' => '10987000005',
        'email' => 'inactiva@gmail.com',
        'nombre' => 'Cuenta inactiva',
        'correo_acreditado' => true,
    ]);

    $this->postJson('/api/v1/auth/google', ['id_token' => 'credencial-inactiva'])
        ->assertForbidden()->assertJsonMissingPath('token');
});

test('la biblioteca comprueba firma, audiencia, emisor y vigencia y reconoce un dominio workspace', function () {
    $audiencia = '123-pruebas.apps.googleusercontent.com';
    config(['services.google.client_id' => $audiencia]);
    $configOpenSsl = tempnam(sys_get_temp_dir(), 'google-ssl-');
    file_put_contents($configOpenSsl, "[req]\ndistinguished_name=nombre\n[nombre]\n");
    try {
        $privada = openssl_pkey_new([
            'config' => $configOpenSsl,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        expect($privada)->toBeInstanceOf(OpenSSLAsymmetricKey::class);
        $detalles = openssl_pkey_get_details($privada)['rsa'];
        expect(openssl_pkey_export($privada, $pem, null, ['config' => $configOpenSsl]))->toBeTrue();
    } finally {
        unlink($configOpenSsl);
    }
    Http::preventStrayRequests();
    Http::fake([
        AccessToken::FEDERATED_SIGNON_CERT_URL => Http::response([
            'keys' => [[
                'kid' => 'prueba',
                'kty' => 'RSA',
                'alg' => 'RS256',
                'n' => JWT::urlsafeB64Encode($detalles['n']),
                'e' => JWT::urlsafeB64Encode($detalles['e']),
            ]],
        ], 200, ['Cache-Control' => 'public, max-age=120']),
    ]);

    $claims = [
        'iss' => 'https://accounts.google.com',
        'aud' => $audiencia,
        'exp' => now()->addMinutes(5)->timestamp,
        'sub' => '10987000006',
        'email' => 'workspace@example.test',
        'email_verified' => true,
        'hd' => 'example.test',
    ];
    $verificador = new VerificarCredencialGoogle;
    $credencial = JWT::encode($claims, $pem, 'RS256', 'prueba');
    expect($verificador->ejecutar($credencial))->toMatchArray([
        'sub' => '10987000006', 'email' => 'workspace@example.test', 'correo_acreditado' => true,
    ]);
    foreach ([
        ['aud' => 'otro-cliente'],
        ['iss' => 'https://otro-emisor.example.test'],
        ['exp' => now()->subMinute()->timestamp],
        ['email_verified' => false],
    ] as $cambio) {
        expect($verificador->ejecutar(JWT::encode(array_replace($claims, $cambio), $pem, 'RS256', 'prueba')))->toBeNull();
    }
    [$header, $payload, $firma] = explode('.', $credencial);
    $firmaAlterada = ($firma[0] === 'A' ? 'B' : 'A').substr($firma, 1);
    expect($verificador->ejecutar($header.'.'.$payload.'.'.$firmaAlterada))->toBeNull();
    $externo = JWT::encode(array_replace($claims, ['email' => 'correo@outlook.com', 'hd' => null]), $pem, 'RS256', 'prueba');
    expect($verificador->ejecutar($externo))->toMatchArray(['correo_acreditado' => false]);

    Http::assertSentCount(1);
});
