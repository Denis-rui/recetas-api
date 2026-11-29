<?php

namespace App\Actions\Auth;

use App\Mail\CodigoRegistroMail;
use App\Models\RegistroPendiente;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class RegistrarUsuarioApi
{
    private const MENSAJE_CORREO_OCUPADO = 'Este correo electrónico ya está registrado. Utiliza tu método habitual para iniciar sesión.';

    private const ESPERA_REENVIO = 60;

    /**
     * @param  array{name: string, email: string, password: string}  $datos
     */
    public function iniciar(array $datos): RegistroPendiente
    {
        $email = Str::lower(trim($datos['email']));

        try {
            return DB::transaction(function () use ($datos, $email): RegistroPendiente {
                $mensaje = $this->mensajeCorreoOcupado($email);
                if ($mensaje !== null) {
                    throw ValidationException::withMessages(['email' => $mensaje]);
                }

                $solicitud = RegistroPendiente::query()->where('email', $email)->lockForUpdate()->first()
                    ?? new RegistroPendiente(['email' => $email]);
                $this->comprobarEspera($solicitud);

                // Otro formulario recibe su propio identificador y no puede reutilizar el anterior.
                $solicitud->fill([
                    'solicitud_id' => (string) Str::uuid(),
                    'name' => $datos['name'],
                    'password' => Hash::make($datos['password']),
                ]);

                return $this->emitirCodigo($solicitud);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new TooManyRequestsHttpException(self::ESPERA_REENVIO, 'Espera antes de solicitar otro código para este correo.');
        }
    }

    public function reenviar(string $solicitudId): RegistroPendiente
    {
        return DB::transaction(function () use ($solicitudId): RegistroPendiente {
            $solicitud = $this->bloquearSolicitudVigente($solicitudId);
            $mensaje = $this->mensajeCorreoOcupado($solicitud->email);
            if ($mensaje !== null) {
                throw new ConflictHttpException($mensaje);
            }

            $this->comprobarEspera($solicitud);

            return $this->emitirCodigo($solicitud);
        }, 3);
    }

    /** @return User|'CODIGO_INCORRECTO'|'CODIGO_VENCIDO'|'CODIGO_AGOTADO' */
    public function verificar(string $solicitudId, string $codigo): User|string
    {
        try {
            return DB::transaction(function () use ($solicitudId, $codigo): User|string {
                $solicitud = $this->bloquearSolicitudVigente($solicitudId);

                if ($solicitud->codigo_expira_en->lessThanOrEqualTo(now())) {
                    return 'CODIGO_VENCIDO';
                }

                if ($solicitud->intentos >= RegistroPendiente::MAX_INTENTOS) {
                    return 'CODIGO_AGOTADO';
                }

                if (! Hash::check($codigo, $solicitud->codigo_hash)) {
                    $solicitud->increment('intentos');

                    // Devolver el error deja confirmado el incremento del contador.
                    return $solicitud->intentos >= RegistroPendiente::MAX_INTENTOS
                        ? 'CODIGO_AGOTADO'
                        : 'CODIGO_INCORRECTO';
                }

                $mensaje = $this->mensajeCorreoOcupado($solicitud->email);
                if ($mensaje !== null) {
                    throw new ConflictHttpException($mensaje);
                }

                $usuario = new User([
                    'name' => $solicitud->name,
                    'email' => $solicitud->email,
                    'password' => $solicitud->password,
                    'rol' => 'usuario',
                    'activo' => true,
                ]);
                $usuario->email_verified_at = now();
                $usuario->save();
                $solicitud->delete();

                return $usuario;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(self::MENSAJE_CORREO_OCUPADO);
        }
    }

    private function mensajeCorreoOcupado(string $email): ?string
    {
        $usuario = User::query()->whereRaw('LOWER(email) = ?', [$email])->first(['id', 'solo_google']);

        return match (true) {
            $usuario === null => null,
            ! $usuario->permitePassword() => 'Este correo ya está registrado. Continúa con Google para acceder a tu cuenta.',
            default => self::MENSAJE_CORREO_OCUPADO,
        };
    }

    private function bloquearSolicitudVigente(string $solicitudId): RegistroPendiente
    {
        $solicitud = RegistroPendiente::query()->where('solicitud_id', $solicitudId)->lockForUpdate()->first();

        if (! $solicitud || $solicitud->solicitud_expira_en->lessThanOrEqualTo(now())) {
            throw new GoneHttpException('La solicitud de registro ya no está disponible. Vuelve al formulario o inicia sesión si ya confirmaste tu cuenta.');
        }

        return $solicitud;
    }

    private function comprobarEspera(RegistroPendiente $solicitud): void
    {
        $segundos = ($solicitud->reenviar_en?->getTimestamp() ?? 0) - now()->getTimestamp();
        if ($segundos > 0) {
            throw new TooManyRequestsHttpException($segundos, 'Espera antes de solicitar otro código para este correo.');
        }
    }

    private function emitirCodigo(RegistroPendiente $solicitud): RegistroPendiente
    {
        do {
            $codigo = sprintf('%06d', random_int(0, 999999));
        } while ($solicitud->codigo_hash !== null && Hash::check($codigo, $solicitud->codigo_hash));

        $emision = now()->toImmutable();
        $solicitud->fill([
            'codigo_hash' => Hash::make($codigo),
            'intentos' => 0,
            'reenviar_en' => $emision->addSeconds(self::ESPERA_REENVIO),
            'codigo_expira_en' => $emision->addMinutes(10),
            'solicitud_expira_en' => $emision->addMinutes(30),
        ]);
        $solicitud->save();

        Mail::to($solicitud->email)->queue(
            (new CodigoRegistroMail($codigo, $solicitud->id, $solicitud->codigo_hash))->afterCommit()
        );

        return $solicitud;
    }
}
