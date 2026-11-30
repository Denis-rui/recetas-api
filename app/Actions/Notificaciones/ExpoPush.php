<?php

namespace App\Actions\Notificaciones;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use UnexpectedValueException;

class ExpoPush
{
    private const string URL = 'https://exp.host/--/api/v2/push/';

    /** @param array{to: string, title: string, body: string, ttl: int, data: array{tipo: string, solicitud_id: int, estado: string}} $aviso */
    public function enviar(array $aviso): array
    {
        $respuesta = $this->solicitar('send', $aviso);

        if (! is_array($respuesta['data'] ?? null) || ! isset($respuesta['data']['status'])) {
            throw new UnexpectedValueException('Expo no devolvió un ticket válido para el aviso.');
        }

        return $respuesta['data'];
    }

    public function comprobante(string $ticket): ?array
    {
        $respuesta = $this->solicitar('getReceipts', ['ids' => [$ticket]]);

        if (! is_array($respuesta['data'] ?? null)) {
            throw new UnexpectedValueException('Expo no devolvió datos de comprobantes válidos.');
        }

        return $respuesta['data'][$ticket] ?? null;
    }

    /** @param array<string, mixed> $datos */
    private function solicitar(string $operacion, array $datos): array
    {
        $peticion = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();
        $token = config('services.expo_push.access_token');
        if (is_string($token) && $token !== '') {
            $peticion->withToken($token);
        }

        $respuesta = $peticion->post(self::URL.$operacion, $datos);

        if ($respuesta->tooManyRequests() || $respuesta->serverError()) {
            throw new RuntimeException("Expo respondió con un error transitorio HTTP {$respuesta->status()}.");
        }

        if (! $respuesta->successful() || ! is_array($respuesta->json())) {
            throw new UnexpectedValueException("Expo devolvió una respuesta inválida o rechazó la petición HTTP {$respuesta->status()}.");
        }

        return $respuesta->json();
    }
}
