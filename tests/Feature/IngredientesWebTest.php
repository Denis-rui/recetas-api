<?php

use App\Models\Ingrediente;
use App\Models\Receta;
use App\Models\SolicitudRevision;
use App\Models\User;

function adminIngredientes(): User
{
    return User::factory()->create(['rol' => 'administrador', 'activo' => true]);
}

test('solo un administrador activo puede acceder al crud web de ingredientes', function (?string $rol, bool $activo) {
    $ingrediente = Ingrediente::factory()->create(['nombre' => 'Cebolla']);

    if ($rol !== null) {
        $this->actingAs(User::factory()->create(['rol' => $rol, 'activo' => $activo]));
    }

    $this->get('/ingredientes')->assertRedirect('/login');
    $this->post('/ingredientes', ['nombre' => 'Limón'])->assertRedirect('/login');
    $this->put("/ingredientes/{$ingrediente->id}", ['nombre' => 'Cebolla roja'])->assertRedirect('/login');
    $this->delete("/ingredientes/{$ingrediente->id}")->assertRedirect('/login');

    $this->assertDatabaseHas('ingredientes', ['id' => $ingrediente->id, 'nombre' => 'Cebolla']);
    $this->assertDatabaseMissing('ingredientes', ['nombre' => 'Limón']);
})->with([
    'invitado' => [null, false],
    'usuario normal' => ['usuario', true],
    'administrador deshabilitado' => ['administrador', false],
]);

test('registra ingredientes web en el catalogo compartido y permite eliminar los que no estan en uso', function () {
    $this->actingAs(adminIngredientes())
        ->post('/ingredientes', ['nombre' => '  Ají amarillo  '])
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    $ingrediente = Ingrediente::query()->where('nombre', 'Ají amarillo')->firstOrFail();

    $this->get('/ingredientes')
        ->assertOk()
        ->assertSee('Gestión de ingredientes')
        ->assertSee('Ají amarillo');

    $this->getJson('/api/v1/ingredientes')
        ->assertOk()
        ->assertJsonFragment(['id' => $ingrediente->id, 'nombre' => 'Ají amarillo']);

    $this->delete("/ingredientes/{$ingrediente->id}")
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    $this->assertModelMissing($ingrediente);
});

test('busca nombres literalmente y conserva el filtro al paginar', function () {
    foreach (range(1, 21) as $numero) {
        Ingrediente::factory()->create(['nombre' => sprintf('Cacao 100%% %02d', $numero)]);
    }
    Ingrediente::factory()->create(['nombre' => 'Cacao 100 grados']);

    $this->actingAs(adminIngredientes())
        ->get('/ingredientes?buscar=Cacao+100%25')
        ->assertOk()
        ->assertSeeInOrder(['Cacao 100% 01', 'Cacao 100% 20'])
        ->assertDontSee('Cacao 100 grados')
        ->assertDontSee('Cacao 100% 21')
        ->assertSee('buscar=Cacao%20100%25&amp;page=2', false);

    $this->get('/ingredientes?buscar=Cacao+100%25&page=2')
        ->assertOk()
        ->assertSee('Cacao 100% 21')
        ->assertDontSee('Cacao 100% 01');
});

test('devuelve solo el listado filtrado y paginado para la búsqueda asíncrona', function () {
    foreach (range(1, 21) as $numero) {
        Ingrediente::factory()->create(['nombre' => sprintf('Albahaca %02d', $numero)]);
    }
    Ingrediente::factory()->create(['nombre' => 'Cebolla']);

    $this->actingAs(adminIngredientes())
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/ingredientes?buscar=Albahaca&page=2')
        ->assertOk()
        ->assertHeader('X-Listado-Ingredientes', '1')
        ->assertSee('Albahaca 21')
        ->assertDontSee('Albahaca 01')
        ->assertDontSee('Cebolla')
        ->assertDontSee('Nuevo ingrediente')
        ->assertSee('buscar=Albahaca&amp;page=1', false);
});

test('exige una sesión para devolver el listado asíncrono', function () {
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/ingredientes?buscar=Arroz')
        ->assertUnauthorized();
});

test('valida el nombre y permite guardar el mismo nombre al editar un ingrediente', function () {
    $ingrediente = Ingrediente::factory()->create(['nombre' => 'Azúcar']);
    Ingrediente::factory()->create(['nombre' => 'Sal']);
    $this->actingAs(adminIngredientes())->from('/ingredientes');

    foreach (['', str_repeat('a', 151), '  Sal  '] as $nombre) {
        $this->post('/ingredientes', ['nombre' => $nombre])
            ->assertRedirect('/ingredientes')
            ->assertSessionHasErrors('nombre');
    }

    $this->get('/ingredientes')
        ->assertOk()
        ->assertSee('name="_formulario" value="editar_ingrediente_'.$ingrediente->id.'"', false);

    $respuesta = $this->post("/ingredientes/{$ingrediente->id}", [
        '_method' => 'PUT',
        '_formulario' => "editar_ingrediente_{$ingrediente->id}",
        'nombre' => 'Sal',
    ])
        ->assertRedirect('/ingredientes')
        ->assertSessionHasErrors(['nombre' => 'Ya existe un ingrediente con este nombre.'])
        ->assertSessionHasInput('_formulario', "editar_ingrediente_{$ingrediente->id}")
        ->assertSessionHasInput('nombre', 'Sal');

    $cookieSesion = $respuesta->getCookie(config('session.cookie'));

    $this->withCookie($cookieSesion->getName(), $cookieSesion->getValue())
        ->get('/ingredientes')
        ->assertOk()
        ->assertSee('id="editar_ingrediente_'.$ingrediente->id.'_error"', false)
        ->assertDontSee('id="crear_ingrediente_error"', false);

    $this->put("/ingredientes/{$ingrediente->id}", ['nombre' => 'Azúcar'])
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    $this->assertDatabaseCount('ingredientes', 2);
});

test('renombra un ingrediente en uso conservando las cantidades y unidades de la receta', function () {
    $ingrediente = Ingrediente::factory()->create(['nombre' => 'Tomate']);
    $receta = Receta::factory()->publicada()->create();
    $receta->ingredientes()->attach($ingrediente, ['cantidad' => 2, 'unidad' => 'unidades', 'orden' => 1]);

    $this->actingAs(adminIngredientes())
        ->put("/ingredientes/{$ingrediente->id}", ['nombre' => 'Tomate rojo'])
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    expect($receta->ingredientes()->firstOrFail()->nombre)->toBe('Tomate rojo');

    $this->assertDatabaseHas('ingrediente_receta', [
        'receta_id' => $receta->id,
        'ingrediente_id' => $ingrediente->id,
        'cantidad' => 2,
        'unidad' => 'unidades',
        'orden' => 1,
    ]);
});

test('bloquea eliminar ingredientes de recetas aunque la receta haya sido eliminada', function (bool $recetaEliminada) {
    $ingrediente = Ingrediente::factory()->create();
    $receta = Receta::factory()->create();
    $receta->ingredientes()->attach($ingrediente, ['orden' => 1]);

    if ($recetaEliminada) {
        $receta->delete();
    }

    $this->actingAs(adminIngredientes())
        ->delete("/ingredientes/{$ingrediente->id}")
        ->assertRedirect('/ingredientes')
        ->assertSessionHasErrors('eliminacion')
        ->assertSessionHas('error', "No se puede eliminar «{$ingrediente->nombre}» porque está asociado a una receta.");

    $this->assertModelExists($ingrediente);
})->with([false, true]);

test('solo una correccion pendiente impide eliminar un ingrediente que no esta vinculado a ninguna receta', function () {
    $solicitud = SolicitudRevision::factory()->correccion()->create();
    $ingrediente = Ingrediente::query()->findOrFail($solicitud->contenido['ingredientes'][0]['ingrediente_id']);
    $ingredienteSinUso = Ingrediente::factory()->create();

    $this->actingAs(adminIngredientes())
        ->delete("/ingredientes/{$ingredienteSinUso->id}")
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    $this->delete("/ingredientes/{$ingrediente->id}")
        ->assertRedirect('/ingredientes')
        ->assertSessionHasErrors('eliminacion')
        ->assertSessionHas('error', "No se puede eliminar «{$ingrediente->nombre}» porque aparece en una corrección pendiente.");

    $this->assertModelExists($ingrediente);

    $solicitud->forceFill(['estado' => 'cancelada', 'cancelada_en' => now()])->save();

    $this->delete("/ingredientes/{$ingrediente->id}")
        ->assertRedirect('/ingredientes')
        ->assertSessionHas('exito');

    $this->assertModelMissing($ingrediente);
});
