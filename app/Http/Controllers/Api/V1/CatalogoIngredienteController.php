<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListarIngredientesRequest;
use App\Http\Resources\Api\V1\IngredienteResource;
use App\Models\Ingrediente;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogoIngredienteController extends Controller
{
    public function index(ListarIngredientesRequest $request): AnonymousResourceCollection
    {
        $perPage = (int) $request->input('per_page', 15);

        $ingredientes = Ingrediente::query()
            ->buscarPorNombre($request->validated('buscar'))
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return IngredienteResource::collection($ingredientes);
    }
}
