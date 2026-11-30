<?php

namespace App\Actions\Notificaciones;

use App\Models\DispositivoPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use UnexpectedValueException;

class ConsultarComprobanteExpo implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 180, 300];

    public function __construct(
        public string $ticketId,
        public int $dispositivoId,
        public string $versionRegistro,
    ) {}

    public function handle(ExpoPush $expo): void
    {
        if (! config('services.expo_push.enabled')) {
            return;
        }

        $dispositivo = DispositivoPush::query()->whereKey($this->dispositivoId)
            ->where('version_registro', $this->versionRegistro);
        if (! $dispositivo->exists()) {
            return;
        }

        try {
            $comprobante = $expo->comprobante($this->ticketId);
        } catch (UnexpectedValueException $exception) {
            $this->fail($exception);

            return;
        }

        if ($comprobante === null) {
            $this->release(300);

            return;
        }

        if (($comprobante['details']['error'] ?? null) === 'DeviceNotRegistered') {
            $dispositivo->delete();

            return;
        }

        if (($comprobante['status'] ?? null) !== 'ok') {
            $this->fail(new UnexpectedValueException('Expo informó un error en la entrega del aviso de revisión.'));
        }
    }
}
