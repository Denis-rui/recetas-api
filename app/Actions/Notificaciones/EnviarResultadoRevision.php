<?php

namespace App\Actions\Notificaciones;

use App\Models\DispositivoPush;
use App\Models\SolicitudRevision;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use RuntimeException;
use UnexpectedValueException;

class EnviarResultadoRevision implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public int $solicitudId,
        public int $dispositivoId,
        public int $sesionId,
    ) {}

    public function handle(ExpoPush $expo): void
    {
        if (! config('services.expo_push.enabled')) {
            return;
        }

        $solicitud = SolicitudRevision::with('solicitante')->find($this->solicitudId);
        $autor = $solicitud?->solicitante;
        if (! $autor?->estaActivo() || ! in_array($solicitud->estado, ['aprobada', 'rechazada'], true)) {
            return;
        }

        $dispositivo = DispositivoPush::query()->paraUsuario($autor)
            ->where('personal_access_token_id', $this->sesionId)->find($this->dispositivoId);
        if (! $dispositivo) {
            return;
        }

        $titulo = match ([$solicitud->tipo, $solicitud->estado]) {
            ['publicacion', 'aprobada'] => 'Tu receta fue publicada',
            ['correccion', 'aprobada'] => 'Tu corrección fue aprobada',
            ['correccion', 'rechazada'] => 'Tu corrección fue rechazada',
            default => 'Tu solicitud fue rechazada',
        };

        try {
            $ticket = $expo->enviar([
                'to' => $dispositivo->expo_push_token,
                'title' => $titulo,
                'body' => 'Abre la app para ver el resultado en Mis solicitudes.',
                'ttl' => 3600,
                'data' => [
                    'tipo' => 'resultado_revision',
                    'solicitud_id' => $solicitud->id,
                    'estado' => $solicitud->estado,
                ],
            ]);
        } catch (UnexpectedValueException $exception) {
            $this->fail($exception);

            return;
        }

        $error = $ticket['details']['error'] ?? null;
        if ($error === 'DeviceNotRegistered') {
            DispositivoPush::query()->whereKey($this->dispositivoId)
                ->where('version_registro', $dispositivo->version_registro)->delete();

            return;
        }

        if ($error === 'MessageRateExceeded') {
            throw new RuntimeException('Expo limitó temporalmente los envíos al dispositivo.');
        }

        $ticketId = $ticket['id'] ?? null;
        if ($ticket['status'] !== 'ok' || ! is_string($ticketId) || $ticketId === '') {
            $this->fail(new UnexpectedValueException('Expo rechazó el aviso de revisión.'));

            return;
        }

        rescue(fn () => Bus::dispatch((new ConsultarComprobanteExpo($ticketId, $this->dispositivoId, $dispositivo->version_registro))
            ->delay(now()->addMinutes(15))));
    }
}
