<?php

namespace App\Actions\Ingredientes;

use App\Models\Ingrediente;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GuardarIngrediente
{
    public const NOMBRE_DUPLICADO = 'Ya existe un ingrediente con este nombre.';

    public function ejecutar(User $administrador, string $nombre, ?Ingrediente $ingrediente = null): Ingrediente
    {
        try {
            return DB::transaction(function () use ($administrador, $nombre, $ingrediente): Ingrediente {
                $adminActual = User::query()->whereKey($administrador->id)->lockForUpdate()->first();
                $gate = Gate::forUser($adminActual);

                if ($ingrediente === null) {
                    $gate->authorize('create', Ingrediente::class);

                    return Ingrediente::query()->create(['nombre' => $nombre]);
                }

                $ingredienteActual = Ingrediente::query()->whereKey($ingrediente->id)->lockForUpdate()->firstOrFail();
                $gate->authorize('update', $ingredienteActual);
                $ingredienteActual->update(['nombre' => $nombre]);

                return $ingredienteActual;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => self::NOMBRE_DUPLICADO]);
        }
    }
}
