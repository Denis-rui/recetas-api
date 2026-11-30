<?php

use App\Actions\Notificaciones\ConsultarComprobanteExpo;
use App\Actions\Notificaciones\EnviarResultadoRevision;
use App\Actions\Notificaciones\ExpoPush;
use App\Actions\Recetas\ProcesarRevision;
use App\Models\DispositivoPush;
use App\Models\SolicitudRevision;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\NewAccessToken;

const RUTA_DISPOSITIVO_PUSH = '/api/v1/notificaciones/dispositivo';
const EXPO_ENVIO = 'https://exp.host/--/api/v2/push/send';
const EXPO_COMPROBANTES = 'https://exp.host/--/api/v2/push/getReceipts';

function registroPushPara(NewAccessToken $sesion, string $token): void
{
    app('auth')->forgetGuards();
    test()->withToken($sesion->plainTextToken)
        ->putJson(RUTA_DISPOSITIVO_PUSH, ['expo_push_token' => $token])
        ->assertNoContent();
    app('auth')->forgetGuards();
}

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.expo_push.enabled' => true]);
});

test('el registro de push exige token de sesion y valida el formato Expo', function () {
    $this->putJson(RUTA_DISPOSITIVO_PUSH, ['expo_push_token' => 'ExpoPushToken[prueba]'])->assertUnauthorized();
    $sesion = User::factory()->create()->createToken('Android');

    $this->withToken($sesion->plainTextToken)->putJson(RUTA_DISPOSITIVO_PUSH, ['expo_push_token' => 'token-fcm'])
        ->assertUnprocessable()->assertJsonValidationErrors('expo_push_token');
});

test('rota el token de un celular y permite quitarlo desde esa misma sesion', function () {
    $usuario = User::factory()->create();
    $android = $usuario->createToken('Android');
    $ios = $usuario->createToken('iOS');

    registroPushPara($android, 'ExpoPushToken[android-previo]');
    registroPushPara($ios, 'ExponentPushToken[iphone]');
    registroPushPara($android, 'ExpoPushToken[android-actual]');
    registroPushPara($android, 'ExpoPushToken[android-actual]');

    $this->assertDatabaseCount('dispositivos_push', 2);
    $this->assertDatabaseHas('dispositivos_push', [
        'personal_access_token_id' => $android->accessToken->id,
        'token_hash' => hash('sha256', 'ExpoPushToken[android-actual]'),
    ]);
    $this->assertDatabaseMissing('dispositivos_push', ['token_hash' => hash('sha256', 'ExpoPushToken[android-previo]')]);

    $this->withToken($android->plainTextToken)->deleteJson(RUTA_DISPOSITIVO_PUSH)->assertNoContent();
    $this->assertDatabaseMissing('dispositivos_push', ['personal_access_token_id' => $android->accessToken->id]);
    $this->assertDatabaseHas('dispositivos_push', ['personal_access_token_id' => $ios->accessToken->id]);
});

test('un celular que cambia de cuenta solo queda en la sesion nueva y se desvincula al cerrar sesion', function () {
    $anterior = User::factory()->create()->createToken('Android');
    $actual = User::factory()->create()->createToken('Android');
    $token = 'ExpoPushToken[celular-compartido]';
    registroPushPara($anterior, $token);
    registroPushPara($actual, $token);

    $this->assertDatabaseCount('dispositivos_push', 1);
    $this->assertDatabaseHas('dispositivos_push', ['personal_access_token_id' => $actual->accessToken->id]);

    $this->withToken($actual->plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();
    $this->assertDatabaseCount('dispositivos_push', 0);
});

test('una revision confirmada encola un aviso por dispositivo vigente del autor', function (bool $correccion, string $decision, string $estado, string $titulo) {
    Bus::fake([EnviarResultadoRevision::class, ConsultarComprobanteExpo::class]);
    config(['services.expo_push.access_token' => 'acceso-de-prueba']);
    Storage::fake('local');
    $solicitud = ($correccion ? SolicitudRevision::factory()->correccion() : SolicitudRevision::factory())->create();
    Storage::disk('local')->put($solicitud->contenido['imagen'], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8V8AAAAASUVORK5CYII='));
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    $autor = $solicitud->solicitante;
    registroPushPara($autor->createToken('Android'), 'ExpoPushToken[autor-android]');
    registroPushPara($autor->createToken('iOS'), 'ExpoPushToken[autor-iphone]');
    registroPushPara($admin->createToken('Android'), 'ExpoPushToken[admin]');
    $sesionVencida = $autor->createToken('Android anterior', ['*'], now()->addMinute());
    registroPushPara($sesionVencida, 'ExpoPushToken[autor-anterior]');
    $sesionVencida->accessToken->forceFill(['expires_at' => now()->subMinute()])->save();

    $ruta = "/revision-recetas/{$solicitud->id}/{$decision}";
    $datos = ['confirmar_correccion_menor' => '1', 'motivo_rechazo' => 'Motivo privado del autor'];
    $this->actingAs($admin)->post($ruta, $datos)->assertSessionHas('exito');
    $this->assertDatabaseHas('solicitudes_revision', ['id' => $solicitud->id, 'estado' => $estado]);
    $this->post($ruta, $datos)->assertSessionHasErrors('revision');
    Bus::assertDispatchedTimes(EnviarResultadoRevision::class, 2);
    Http::assertNothingSent();

    Http::fake([EXPO_ENVIO => Http::response(['data' => ['status' => 'ok', 'id' => 'ticket-prueba']])]);
    foreach (Bus::dispatched(EnviarResultadoRevision::class) as $trabajo) {
        $trabajo->handle(app(ExpoPush::class));
    }
    Http::assertSentCount(2);
    foreach (['autor-android', 'autor-iphone'] as $dispositivo) {
        Http::assertSent(fn (Request $request) => $request->url() === EXPO_ENVIO
            && $request->hasHeader('Authorization', 'Bearer acceso-de-prueba')
            && $request['to'] === "ExpoPushToken[{$dispositivo}]"
            && $request['title'] === $titulo
            && $request['data'] === ['tipo' => 'resultado_revision', 'solicitud_id' => $solicitud->id, 'estado' => $estado]
            && ! str_contains($request->body(), 'Motivo privado'));
    }
    Bus::assertDispatchedTimes(ConsultarComprobanteExpo::class, 2);
})->with([
    'publicacion aprobada' => [false, 'aprobar', 'aprobada', 'Tu receta fue publicada'],
    'publicacion rechazada' => [false, 'rechazar', 'rechazada', 'Tu solicitud fue rechazada'],
    'correccion aprobada' => [true, 'aprobar', 'aprobada', 'Tu corrección fue aprobada'],
    'correccion rechazada' => [true, 'rechazar', 'rechazada', 'Tu corrección fue rechazada'],
]);

test('revertir la transaccion descarta el aviso de revision', function () {
    Bus::fake([EnviarResultadoRevision::class]);
    $solicitud = SolicitudRevision::factory()->create();
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    registroPushPara($solicitud->solicitante->createToken('Android'), 'ExpoPushToken[autor]');

    DB::beginTransaction();
    try {
        app(ProcesarRevision::class)->ejecutar($admin, $solicitud, 'rechazar', 'Motivo válido');
        Bus::assertNotDispatched(EnviarResultadoRevision::class);
    } finally {
        DB::rollBack();
    }

    expect($solicitud->fresh()->estado)->toBe('pendiente');
    Bus::assertNotDispatched(EnviarResultadoRevision::class);
});

test('se omite un aviso encolado si el celular ya cambio de cuenta', function () {
    Bus::fake([EnviarResultadoRevision::class]);
    $solicitud = SolicitudRevision::factory()->create();
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    $token = 'ExpoPushToken[cambio-cuenta]';
    registroPushPara($solicitud->solicitante->createToken('Android'), $token);
    app(ProcesarRevision::class)->ejecutar($admin, $solicitud, 'rechazar', 'Motivo válido');

    registroPushPara(User::factory()->create()->createToken('Android'), $token);
    $trabajo = Bus::dispatched(EnviarResultadoRevision::class)->sole();
    $trabajo->handle(app(ExpoPush::class));

    Http::assertNothingSent();
});

test('un comprobante DeviceNotRegistered elimina solo el registro que recibio ese ticket', function () {
    Bus::fake([EnviarResultadoRevision::class, ConsultarComprobanteExpo::class]);
    $solicitud = SolicitudRevision::factory()->create();
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    registroPushPara($solicitud->solicitante->createToken('Android'), 'ExpoPushToken[invalido]');
    app(ProcesarRevision::class)->ejecutar($admin, $solicitud, 'rechazar', 'Motivo válido');

    Http::fake([
        EXPO_ENVIO => Http::response(['data' => ['status' => 'ok', 'id' => 'ticket-invalido']]),
        EXPO_COMPROBANTES => Http::response(['data' => ['ticket-invalido' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]]),
    ]);
    Bus::dispatched(EnviarResultadoRevision::class)->sole()->handle(app(ExpoPush::class));
    $comprobante = Bus::dispatched(ConsultarComprobanteExpo::class)->sole();
    expect($comprobante->delay)->toBeGreaterThan(now());
    $comprobante->handle(app(ExpoPush::class));
    Http::assertSent(fn (Request $request) => $request->url() === EXPO_COMPROBANTES && $request['ids'] === ['ticket-invalido']);
    $this->assertDatabaseCount('dispositivos_push', 0);
});

test('un comprobante antiguo no elimina la inscripcion renovada del mismo celular', function () {
    Bus::fake([EnviarResultadoRevision::class, ConsultarComprobanteExpo::class]);
    $solicitud = SolicitudRevision::factory()->create();
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    $sesion = $solicitud->solicitante->createToken('Android');
    $token = 'ExpoPushToken[inscripcion-renovada]';
    registroPushPara($sesion, $token);

    Http::fake([
        EXPO_ENVIO => Http::response(['data' => ['status' => 'ok', 'id' => 'ticket-anterior']]),
        EXPO_COMPROBANTES => Http::response(['data' => ['ticket-anterior' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]]),
    ]);
    app(ProcesarRevision::class)->ejecutar($admin, $solicitud, 'rechazar', 'Motivo válido');
    Bus::dispatched(EnviarResultadoRevision::class)->sole()->handle(app(ExpoPush::class));
    registroPushPara($sesion, $token);

    Bus::dispatched(ConsultarComprobanteExpo::class)->sole()->handle(app(ExpoPush::class));
    $this->assertDatabaseHas('dispositivos_push', ['personal_access_token_id' => $sesion->accessToken->id]);
});

test('la cola de base de datos reintenta un 429 y programa la consulta del comprobante', function () {
    config([
        'queue.default' => 'database',
        'queue.connections.database.connection' => 'sqlite',
        'queue.connections.database.table' => 'jobs',
        'queue.connections.database.queue' => 'default',
    ]);
    $this->freezeSecond();
    $solicitud = SolicitudRevision::factory()->create();
    $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
    $sesion = $solicitud->solicitante->createToken('Android');
    DispositivoPush::factory()->create(['personal_access_token_id' => $sesion->accessToken->id]);
    Http::fake([EXPO_ENVIO => Http::sequence()
        ->pushStatus(429)
        ->push(['data' => ['status' => 'ok', 'id' => 'ticket-reintento']])]);

    app(ProcesarRevision::class)->ejecutar($admin, $solicitud, 'rechazar', 'Motivo válido');
    Http::assertNothingSent();
    $this->assertDatabaseCount('jobs', 1);
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    Http::assertSentCount(1);
    $this->assertDatabaseHas('jobs', ['attempts' => 1, 'available_at' => now()->addSeconds(30)->timestamp]);

    $this->travel(30)->seconds();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    Http::assertSentCount(2);
    $this->assertDatabaseCount('jobs', 1);
    $trabajo = DB::table('jobs')->first();
    expect(json_decode($trabajo->payload, true)['displayName'])->toBe(ConsultarComprobanteExpo::class);
    expect((int) $trabajo->available_at)->toBe(now()->addMinutes(15)->timestamp);
});
