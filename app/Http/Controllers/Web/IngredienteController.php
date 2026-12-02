<?php

namespace App\Http\Controllers\Web;

use App\Actions\Ingredientes\EliminarIngrediente;
use App\Actions\Ingredientes\GuardarIngrediente;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ingredientes\GuardarIngredienteRequest;
use App\Models\Ingrediente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IngredienteController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Ingrediente::class);

        $termino = $request->query('buscar');
        $buscar = is_string($termino) ? mb_substr(trim($termino), 0, 150) : '';
        $ingredientes = Ingrediente::query()
            ->buscarPorNombre($buscar)
            ->withExists(['recetas as en_uso' => fn (Builder $query): Builder => $query->withTrashed()])
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(20)
            ->appends($buscar === '' ? [] : ['buscar' => $buscar]);

        return view('ingredientes.index', compact('ingredientes', 'buscar'));
    }

    public function store(GuardarIngredienteRequest $request, GuardarIngrediente $accion): RedirectResponse
    {
        $ingrediente = $accion->ejecutar($request->user(), $request->validated('nombre'));

        return redirect()->route('ingredientes.index')
            ->with('exito', "El ingrediente «{$ingrediente->nombre}» fue creado correctamente.");
    }

    public function update(GuardarIngredienteRequest $request, Ingrediente $ingrediente, GuardarIngrediente $accion): RedirectResponse
    {
        $actualizado = $accion->ejecutar($request->user(), $request->validated('nombre'), $ingrediente);

        return redirect()->route('ingredientes.index')
            ->with('exito', "El ingrediente «{$actualizado->nombre}» fue guardado correctamente.");
    }

    public function destroy(Request $request, Ingrediente $ingrediente, EliminarIngrediente $accion): RedirectResponse
    {
        try {
            $nombre = $accion->ejecutar($request->user(), $ingrediente);
        } catch (ValidationException $excepcion) {
            return redirect()->route('ingredientes.index')
                ->withErrors($excepcion->errors())
                ->with('error', $excepcion->errors()['eliminacion'][0]);
        }

        return redirect()->route('ingredientes.index')
            ->with('exito', "El ingrediente «{$nombre}» fue eliminado correctamente.");
    }
}
