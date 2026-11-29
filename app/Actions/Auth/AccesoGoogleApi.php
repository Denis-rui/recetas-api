<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AccesoGoogleApi
{
    /**
     * @param  array{sub: string, email: string, nombre: string, correo_acreditado: bool}  $identidad
     * @return array{usuario: User, token: string}
     */
    public function iniciarSesion(array $identidad, string $dispositivo): array
    {
        try {
            return DB::transaction(function () use ($identidad, $dispositivo): array {
                $usuario = User::where('google_sub', $identidad['sub'])->lockForUpdate()->first();

                if (! $usuario) {
                    $usuario = $this->registrar($identidad);
                }

                return $this->emitirSesion($usuario, $dispositivo);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return DB::transaction(function () use ($identidad, $dispositivo): array {
                $usuario = User::where('google_sub', $identidad['sub'])->lockForUpdate()->first();
                if (! $usuario) {
                    throw new ConflictHttpException('Ya existe una cuenta con ese correo.');
                }

                return $this->emitirSesion($usuario, $dispositivo);
            }, 3);
        }
    }

    /** @param array{sub: string, email: string, nombre: string, correo_acreditado: bool} $identidad */
    public function vincular(User $actual, array $identidad, string $password): User
    {
        try {
            return DB::transaction(function () use ($actual, $identidad, $password): User {
                $usuario = User::whereKey($actual->id)->lockForUpdate()->first();
                if (! $usuario || ! $usuario->estaActivo() || ! $usuario->permitePassword()) {
                    throw new AccessDeniedHttpException('La cuenta no está disponible para vincular Google.');
                }

                if (! Hash::check($password, $usuario->password)) {
                    throw ValidationException::withMessages([
                        'current_password' => 'La contraseña actual no es correcta.',
                    ]);
                }

                if (Str::lower($usuario->email) !== $identidad['email']) {
                    throw ValidationException::withMessages([
                        'id_token' => 'Selecciona una cuenta de Google con el mismo correo de tu perfil.',
                    ]);
                }

                if ($usuario->google_sub !== null && $usuario->google_sub !== $identidad['sub']) {
                    throw new ConflictHttpException('Ya tienes otra cuenta de Google vinculada.');
                }

                $usuario->google_sub = $identidad['sub'];
                if ($identidad['correo_acreditado'] && $usuario->email_verified_at === null) {
                    $usuario->email_verified_at = now();
                }
                $usuario->save();

                return $usuario;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Esa cuenta de Google ya está vinculada a otro perfil.');
        }
    }

    /** @param array{sub: string, email: string, nombre: string, correo_acreditado: bool} $identidad */
    private function registrar(array $identidad): User
    {
        $existente = User::whereRaw('LOWER(email) = ?', [$identidad['email']])->first();
        if ($existente) {
            $mensaje = $existente->permitePassword() && $existente->google_sub === null
                ? 'Ya tienes una cuenta con este correo. Inicia sesión con tu contraseña y vincula Google desde Mi perfil.'
                : 'Ya existe una cuenta con este correo. Utiliza tu método habitual para entrar.';
            throw new ConflictHttpException($mensaje);
        }

        if (! $identidad['correo_acreditado']) {
            throw ValidationException::withMessages([
                'id_token' => 'El registro con Google requiere un correo Gmail o Google Workspace verificado. Puedes registrarte con tu correo y contraseña.',
            ]);
        }

        $usuario = new User([
            'name' => $identidad['nombre'],
            'email' => $identidad['email'],
            'password' => Str::random(64),
            'rol' => 'usuario',
            'activo' => true,
        ]);
        $usuario->google_sub = $identidad['sub'];
        $usuario->solo_google = true;
        $usuario->email_verified_at = now();
        $usuario->save();

        return $usuario;
    }

    /** @return array{usuario: User, token: string} */
    private function emitirSesion(User $usuario, string $dispositivo): array
    {
        if (! $usuario->estaActivo()) {
            throw new AccessDeniedHttpException('La cuenta se encuentra deshabilitada.');
        }

        return [
            'usuario' => $usuario,
            'token' => $usuario->createToken($dispositivo)->plainTextToken,
        ];
    }
}
