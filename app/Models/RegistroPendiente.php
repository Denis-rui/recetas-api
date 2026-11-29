<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['solicitud_id', 'email', 'name', 'password', 'codigo_hash', 'intentos', 'reenviar_en', 'codigo_expira_en', 'solicitud_expira_en'])]
#[Hidden(['password', 'codigo_hash'])]
class RegistroPendiente extends Model
{
    use MassPrunable;

    public const MAX_INTENTOS = 5;

    public $timestamps = false;

    protected $table = 'registros_pendientes';

    protected function casts(): array
    {
        return [
            'intentos' => 'integer',
            'reenviar_en' => 'datetime',
            'codigo_expira_en' => 'datetime',
            'solicitud_expira_en' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->where('solicitud_expira_en', '<=', now());
    }
}
