<?php

use App\Mail\CodigoRegistroMail;
use App\Models\RegistroPendiente;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

beforeEach(function () {
    RateLimiter::clear('login_account:usuario@ejemplo.com');
    RateLimiter::clear('login_ip:127.0.0.1');
});

test('registro crea la cuenta verificada solamente cuando se confirma el codigo', function () {
    Mail::fake();

    $response = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Carlos Mendoza',
        'email' => ' CARLOS@ejemplo.com ',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ]);

    $response->assertAccepted()->assertJsonStructure([
        'mensaje', 'solicitud_id', 'codigo_expira_en', 'solicitud_expira_en', 'reenviar_en',
    ])->assertJsonMissingPath('usuario');

    $this->assertDatabaseMissing('users', ['email' => 'carlos@ejemplo.com']);
    Mail::assertQueued(CodigoRegistroMail::class, 'carlos@ejemplo.com');
    $pendiente = RegistroPendiente::where('email', 'carlos@ejemplo.com')->sole();
    expect(Hash::check('PasswordSegura2026*', $pendiente->password))->toBeTrue();

    $datos = [
        'solicitud_id' => $response->json('solicitud_id'),
        'codigo' => Mail::queued(CodigoRegistroMail::class)->sole()->codigo,
    ];

    $this->postJson('/api/v1/auth/registro/verificar', $datos)->assertCreated()
        ->assertJsonStructure([
            'mensaje',
            'usuario' => ['id', 'name', 'email', 'foto_perfil_url', 'rol', 'activo'],
        ])
        ->assertJsonPath('usuario.name', 'Carlos Mendoza')
        ->assertJsonPath('usuario.email', 'carlos@ejemplo.com')
        ->assertJsonPath('usuario.rol', 'usuario')
        ->assertJsonPath('usuario.activo', true)
        ->assertJsonMissingPath('token');

    $this->assertDatabaseHas('users', [
        'email' => 'carlos@ejemplo.com',
        'rol' => 'usuario',
        'activo' => 1,
    ]);
    $usuario = User::where('email', 'carlos@ejemplo.com')->sole();
    expect($usuario->email_verified_at)->not->toBeNull();
    $this->assertDatabaseMissing('registros_pendientes', ['email' => 'carlos@ejemplo.com']);
    $this->postJson('/api/v1/auth/registro/verificar', $datos)->assertGone();
    $this->postJson('/api/v1/auth/login', [
        'email' => 'carlos@ejemplo.com',
        'password' => 'PasswordSegura2026*',
    ])->assertOk();
});

test('registro rechaza correos duplicados con 422', function () {
    Mail::fake();
    User::factory()->create(['email' => 'Duplicado@ejemplo.com']);

    $response = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Otro Nombre',
        'email' => 'duplicado@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
    Mail::assertNothingOutgoing();
});

test('registro no permite asignarse rol administrador ni modificar activo o email_verified_at', function () {
    Mail::fake();
    $this->freezeSecond();
    $response = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Intento Admin',
        'email' => 'intento@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
        'rol' => 'administrador',
        'activo' => false,
        'email_verified_at' => '2000-01-01 00:00:00',
    ]);

    $response->assertAccepted();

    $this->postJson('/api/v1/auth/registro/verificar', [
        'solicitud_id' => $response->json('solicitud_id'),
        'codigo' => Mail::queued(CodigoRegistroMail::class)->sole()->codigo,
    ])->assertCreated()
        ->assertJsonPath('usuario.rol', 'usuario')
        ->assertJsonPath('usuario.activo', true);

    $user = User::where('email', 'intento@ejemplo.com')->first();
    expect($user->rol)->toBe('usuario')
        ->and($user->activo)->toBeTrue()
        ->and($user->email_verified_at->toDateTimeString())->toBe(now()->toDateTimeString());
});

test('registro exige contrasena de al menos 12 caracteres y confirmacion', function () {
    $response = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Usuario Corto',
        'email' => 'corto@ejemplo.com',
        'password' => 'corta123',
        'password_confirmation' => 'corta123',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['password']);

    $responseMismatch = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Usuario Desigual',
        'email' => 'desigual@ejemplo.com',
        'password' => 'PasswordValida123*',
        'password_confirmation' => 'OtraPassword123*',
    ]);

    $responseMismatch->assertStatus(422)
        ->assertJsonValidationErrors(['password']);
});

test('el codigo de registro vence a los diez minutos y el reenvio extiende la solicitud', function () {
    Mail::fake();
    $this->freezeSecond();
    $registro = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Persona Nueva',
        'email' => 'vigencia@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ])->assertAccepted();
    $solicitud = ['solicitud_id' => $registro->json('solicitud_id')];
    $anterior = Mail::queued(CodigoRegistroMail::class)->sole()->codigo;

    $this->postJson('/api/v1/auth/registro/reenviar', $solicitud)->assertTooManyRequests()
        ->assertHeader('Retry-After', '60');

    $this->travel(10)->minutes();
    $this->postJson('/api/v1/auth/registro/verificar', $solicitud + ['codigo' => $anterior])
        ->assertUnprocessable()->assertJsonPath('codigo', 'CODIGO_VENCIDO');

    $this->travel(15)->minutes();
    $this->postJson('/api/v1/auth/registro/reenviar', $solicitud)->assertAccepted()
        ->assertJsonPath('solicitud_expira_en', now()->addMinutes(30)->toIso8601String());
    $nuevo = Mail::queued(CodigoRegistroMail::class)->last()->codigo;
    expect($nuevo)->not->toBe($anterior);

    $this->travel(6)->minutes();
    $this->postJson('/api/v1/auth/registro/verificar', $solicitud + ['codigo' => $anterior])
        ->assertUnprocessable()->assertJsonPath('codigo', 'CODIGO_INCORRECTO');
    $this->postJson('/api/v1/auth/registro/verificar', $solicitud + ['codigo' => $nuevo])
        ->assertCreated();
});

test('cinco errores invalidan el codigo aunque despues se ingrese el correcto', function () {
    Mail::fake();
    $registro = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Persona Nueva',
        'email' => 'intentos@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ])->assertAccepted();
    $solicitud = ['solicitud_id' => $registro->json('solicitud_id')];
    $correcto = Mail::queued(CodigoRegistroMail::class)->sole()->codigo;
    $incorrecto = $correcto === '000000' ? '000001' : '000000';

    for ($intento = 1; $intento <= 5; $intento++) {
        $this->postJson('/api/v1/auth/registro/verificar', $solicitud + ['codigo' => $incorrecto])
            ->assertUnprocessable()
            ->assertJsonPath('codigo', $intento === 5 ? 'CODIGO_AGOTADO' : 'CODIGO_INCORRECTO');
    }

    $this->postJson('/api/v1/auth/registro/verificar', $solicitud + ['codigo' => $correcto])
        ->assertUnprocessable()->assertJsonPath('codigo', 'CODIGO_AGOTADO');
    $this->assertDatabaseMissing('users', ['email' => 'intentos@ejemplo.com']);
});

test('una solicitud caducada se elimina sin crear cuenta y permite empezar de nuevo', function () {
    Mail::fake();
    $datos = [
        'name' => 'Persona Nueva',
        'email' => 'caducado@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ];
    $registro = $this->postJson('/api/v1/auth/registro', $datos)->assertAccepted();
    $solicitud = ['solicitud_id' => $registro->json('solicitud_id')];

    $this->travel(30)->minutes();
    $this->postJson('/api/v1/auth/registro/reenviar', $solicitud)->assertGone();
    $this->artisan('model:prune', ['--model' => [RegistroPendiente::class]])->assertSuccessful();
    $this->assertDatabaseMissing('registros_pendientes', ['email' => 'caducado@ejemplo.com']);
    $this->assertDatabaseMissing('users', ['email' => 'caducado@ejemplo.com']);
    Mail::assertQueuedCount(1);
    $this->postJson('/api/v1/auth/registro', $datos)->assertAccepted();
});

test('una solicitud ajena y un correo ocupado antes de confirmar no permiten crear cuenta', function () {
    Mail::fake();
    $registro = $this->postJson('/api/v1/auth/registro', [
        'name' => 'Persona Nueva',
        'email' => 'ocupado@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ])->assertAccepted();
    $codigo = Mail::queued(CodigoRegistroMail::class)->sole()->codigo;

    $this->postJson('/api/v1/auth/registro/verificar', [
        'solicitud_id' => (string) Str::uuid(),
        'codigo' => $codigo,
    ])->assertGone();

    $usuario = User::factory()->create(['email' => 'OCUPADO@ejemplo.com']);
    $this->postJson('/api/v1/auth/registro/verificar', [
        'solicitud_id' => $registro->json('solicitud_id'),
        'codigo' => $codigo,
    ])->assertConflict();
    expect(User::whereRaw('LOWER(email) = ?', ['ocupado@ejemplo.com'])->sole()->id)->toBe($usuario->id);
});

test('iniciar el registro desde otro dispositivo respeta la espera y reemplaza la solicitud previa', function () {
    Mail::fake();
    $this->freezeSecond();
    $datos = [
        'name' => 'Persona Nueva',
        'email' => 'reemplazo@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'password_confirmation' => 'PasswordSegura2026*',
    ];
    $primera = $this->postJson('/api/v1/auth/registro', $datos)->assertAccepted();
    $codigoAnterior = Mail::queued(CodigoRegistroMail::class)->sole()->codigo;
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
        ->postJson('/api/v1/auth/registro', $datos)->assertTooManyRequests();
    Mail::assertQueuedCount(1);

    $this->travel(60)->seconds();
    $segunda = $this->postJson('/api/v1/auth/registro', array_replace($datos, ['name' => 'Otro Nombre']))
        ->assertAccepted();
    expect($segunda->json('solicitud_id'))->not->toBe($primera->json('solicitud_id'));

    $this->postJson('/api/v1/auth/registro/verificar', [
        'solicitud_id' => $primera->json('solicitud_id'),
        'codigo' => $codigoAnterior,
    ])->assertGone();
    $this->assertDatabaseMissing('users', ['email' => 'reemplazo@ejemplo.com']);
});

test('login exitoso permite ingresar a usuario normal y administrador activo con token Bearer', function () {
    $usuario = User::factory()->create([
        'email' => 'usuario.normal@ejemplo.com',
        'password' => Hash::make('PasswordSegura2026*'),
        'rol' => 'usuario',
        'activo' => true,
    ]);

    $admin = User::factory()->create([
        'email' => 'admin.activo@ejemplo.com',
        'password' => Hash::make('PasswordAdmin2026*'),
        'rol' => 'administrador',
        'activo' => true,
    ]);

    // Login usuario normal
    $respUser = $this->postJson('/api/v1/auth/login', [
        'email' => 'usuario.normal@ejemplo.com',
        'password' => 'PasswordSegura2026*',
        'dispositivo' => 'Pixel 7',
    ]);

    $respUser->assertOk()
        ->assertJsonStructure([
            'mensaje',
            'token',
            'token_type',
            'usuario' => ['id', 'name', 'email', 'foto_perfil_url', 'rol', 'activo'],
        ])
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('usuario.rol', 'usuario');

    // Login administrador activo
    $respAdmin = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin.activo@ejemplo.com',
        'password' => 'PasswordAdmin2026*',
        'dispositivo' => 'iPhone 15',
    ]);

    $respAdmin->assertOk()
        ->assertJsonPath('usuario.rol', 'administrador');
});

test('login rechaza credenciales incorrectas con 401 y mensaje generico', function () {
    User::factory()->create([
        'email' => 'usuario@ejemplo.com',
        'password' => Hash::make('PasswordCorrecta2026*'),
        'activo' => true,
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'usuario@ejemplo.com',
        'password' => 'PasswordIncorrecta*',
    ]);

    $response->assertStatus(401)
        ->assertJson([
            'mensaje' => 'Las credenciales proporcionadas son incorrectas o la cuenta se encuentra inactiva.',
        ]);
});

test('login rechaza cuentas inexistentes con 401 y el mismo mensaje generico', function () {
    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'noexiste@ejemplo.com',
        'password' => 'CualquierPassword2026*',
    ]);

    $response->assertStatus(401)
        ->assertJson([
            'mensaje' => 'Las credenciales proporcionadas son incorrectas o la cuenta se encuentra inactiva.',
        ]);
});

test('login rechaza cuentas deshabilitadas con 401 y el mismo mensaje generico', function () {
    User::factory()->create([
        'email' => 'deshabilitado@ejemplo.com',
        'password' => Hash::make('PasswordValida2026*'),
        'activo' => false,
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'deshabilitado@ejemplo.com',
        'password' => 'PasswordValida2026*',
    ]);

    $response->assertStatus(401)
        ->assertJson([
            'mensaje' => 'Las credenciales proporcionadas son incorrectas o la cuenta se encuentra inactiva.',
        ]);
});

test('login aplica limitacion de intentos por cuenta e ip respondiendo 429 con Retry-After', function () {
    User::factory()->create([
        'email' => 'usuario@ejemplo.com',
        'password' => Hash::make('PasswordReal2026*'),
        'activo' => true,
    ]);

    // Ejecutar 5 intentos fallidos
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'usuario@ejemplo.com',
            'password' => 'PasswordErronea*',
        ])->assertStatus(401);
    }

    // El 6to intento debe responder 429 con cabecera Retry-After
    $limitResponse = $this->postJson('/api/v1/auth/login', [
        'email' => 'usuario@ejemplo.com',
        'password' => 'PasswordErronea*',
    ]);

    $limitResponse->assertStatus(429)
        ->assertHeader('Retry-After');
});

test('logout revoca unicamente el token actual sin cerrar sesiones de otros dispositivos', function () {
    $usuario = User::factory()->create(['activo' => true]);

    $token1 = $usuario->createToken('Dispositivo 1')->plainTextToken;
    $token2 = $usuario->createToken('Dispositivo 2')->plainTextToken;

    // Logout desde Dispositivo 1
    $response = $this->withHeader('Authorization', 'Bearer '.$token1)
        ->postJson('/api/v1/auth/logout');

    $response->assertOk()
        ->assertJson(['mensaje' => 'Sesión cerrada correctamente.']);

    // Dispositivo 1 ya no tiene acceso
    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token1)
        ->getJson('/api/v1/perfil')
        ->assertStatus(401);

    // Dispositivo 2 sigue funcionando normalmente
    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token2)
        ->getJson('/api/v1/perfil')
        ->assertOk();
});

test('token invalido o revocado no permite acceso a rutas protegidas', function () {
    $this->withHeader('Authorization', 'Bearer token_invalido_totalmente')
        ->getJson('/api/v1/perfil')
        ->assertStatus(401);
});

test('cuenta deshabilitada con token previo recibe 403 Forbidden', function () {
    $usuario = User::factory()->create(['activo' => true]);
    $token = $usuario->createToken('Movil')->plainTextToken;

    // Se deshabilita la cuenta directamente
    $usuario->update(['activo' => false]);

    $response = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/perfil');

    $response->assertStatus(403)
        ->assertJson([
            'mensaje' => 'Su cuenta se encuentra deshabilitada. Comuníquese con la administración.',
        ]);
});

test('ruta protegida anterior /api/user devuelve PerfilResource y valida cuenta activa', function () {
    $usuario = User::factory()->create([
        'name' => 'Usuario Antiguo',
        'email' => 'antiguo@ejemplo.com',
        'activo' => true,
    ]);
    $token = $usuario->createToken('Test')->plainTextToken;

    $response = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/user');

    $response->assertOk()
        ->assertJsonPath('data.name', 'Usuario Antiguo')
        ->assertJsonPath('data.email', 'antiguo@ejemplo.com')
        ->assertJsonMissing(['password', 'remember_token']);

    // Si se deshabilita, /api/user responde 403
    $usuario->update(['activo' => false]);
    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/user')
        ->assertStatus(403);
});
