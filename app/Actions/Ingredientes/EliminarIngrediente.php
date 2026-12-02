<?php

namespace App\Actions\Ingredientes;

use App\Models\Ingrediente;
use App\Models\SolicitudRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EliminarIngrediente
{
    public function ejecutar(User $administrador, Ingrediente $ingrediente): string
    {
        return DB::transaction(function () use ($administrador, $ingrediente): string {
            $adminActual = User::query()->whereKey($administrador->id)->lockForUpdate()->first();

            // El envío de una corrección toma un bloqueo compartido sobre sus ingredientes hasta guardarla.
            $ingredienteActual = Ingrediente::query()->whereKey($ingrediente->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($adminActual)->authorize('delete', $ingredienteActual);

            $nombre = $ingredienteActual->nombre;

            if ($ingredienteActual->recetas()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'eliminacion' => "No se puede eliminar «{$nombre}» porque está asociado a una receta.",
                ]);
            }

            $enCorreccionPendiente = SolicitudRevision::query()
                ->where('estado', 'pendiente')
                ->where('tipo', 'correccion')
                ->whereNotNull('contenido')
                ->select(['id', 'contenido'])
                ->lazyById(100)
                ->contains(function (SolicitudRevision $solicitud) use ($ingredienteActual): bool {
                    $ids = array_column($solicitud->contenido['ingredientes'] ?? [], 'ingrediente_id');
                    $id = $ingredienteActual->id;

                    return in_array($id, $ids, true) || in_array((string) $id, $ids, true);
                });

            if ($enCorreccionPendiente) {
                throw ValidationException::withMessages([
                    'eliminacion' => "No se puede eliminar «{$nombre}» porque aparece en una corrección pendiente.",
                ]);
            }

            $ingredienteActual->delete();

            return $nombre;
        });
    }
}
