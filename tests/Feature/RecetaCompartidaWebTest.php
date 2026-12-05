<?php

use App\Models\Receta;

test('redirige el enlace publico de una receta publicada a la app', function () {
    $receta = Receta::factory()->publicada()->create();

    $response = $this->get('/receta/'.$receta->id);

    $response->assertRedirect()
        ->assertHeader('Location', 'quepreparamos://receta/'.$receta->id);
});

test('no redirige recetas sin publicar', function () {
    $receta = Receta::factory()->create();

    $this->get('/receta/'.$receta->id)->assertNotFound();
});

test('no redirige recetas inexistentes', function () {
    $this->get('/receta/999999')->assertNotFound();
});

test('publica la asociacion de App Links para Android', function () {
    $response = $this->get('/.well-known/assetlinks.json');

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('0.relation.0', 'delegate_permission/common.handle_all_urls')
        ->assertJsonPath('0.target.namespace', 'android_app')
        ->assertJsonPath('0.target.package_name', 'com.quepreparamos.app')
        ->assertJsonPath('0.target.sha256_cert_fingerprints.0', '5D:24:C0:C7:9D:88:A7:12:B7:F4:7B:CF:D0:E6:E6:AD:98:37:58:2E:6C:06:97:FD:CE:88:90:00:49:26:39:74');
});
