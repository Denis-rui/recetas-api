<?php

namespace App\Models;

use Database\Factories\DispositivoPushFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['token_hash', 'expo_push_token'])]
class DispositivoPush extends Model
{
    /** @use HasFactory<DispositivoPushFactory> */
    use HasFactory;

    protected $table = 'dispositivos_push';

    protected function casts(): array
    {
        return ['expo_push_token' => 'encrypted'];
    }

    /** @param Builder<DispositivoPush> $query */
    public function scopeParaUsuario(Builder $query, User $usuario): Builder
    {
        $ahora = now();
        $expiracion = (int) config('sanctum.expiration');
        $sesiones = $usuario->tokens()->select('id')
            ->where(fn (Builder $sesion) => $sesion->whereNull('expires_at')->orWhere('expires_at', '>=', $ahora))
            ->when($expiracion, fn (Builder $sesion) => $sesion->where('created_at', '>', $ahora->copy()->subMinutes($expiracion)));

        return $query->whereIn('personal_access_token_id', $sesiones);
    }
}
