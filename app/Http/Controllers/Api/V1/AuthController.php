<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IniciarSesionApi;
use App\Actions\Auth\RegistrarUsuarioApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginApiRequest;
use App\Http\Requests\Api\V1\Auth\RegistroApiRequest;
use App\Http\Resources\Api\V1\PerfilResource;
use App\Models\RegistroPendiente;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function registro(RegistroApiRequest $request, RegistrarUsuarioApi $accion): JsonResponse
    {
        return $this->respuestaRegistroPendiente($accion->iniciar($request->validated()));
    }

    public function reenviarCodigoRegistro(Request $request, RegistrarUsuarioApi $accion): JsonResponse
    {
        $datos = $request->validate(['solicitud_id' => ['required', 'uuid']]);

        return $this->respuestaRegistroPendiente($accion->reenviar($datos['solicitud_id']));
    }

    public function verificarCodigoRegistro(Request $request, RegistrarUsuarioApi $accion): JsonResponse
    {
        $datos = $request->validate([
            'solicitud_id' => ['required', 'uuid'],
            'codigo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ], ['codigo.regex' => 'El código debe tener exactamente 6 dígitos.']);

        $usuario = $accion->verificar($datos['solicitud_id'], $datos['codigo']);
        if (! $usuario instanceof User) {
            return response()->json([
                'codigo' => $usuario,
                'mensaje' => match ($usuario) {
                    'CODIGO_VENCIDO' => 'El código venció. Solicita uno nuevo.',
                    'CODIGO_AGOTADO' => 'Alcanzaste el límite de intentos. Solicita un código nuevo.',
                    default => 'El código ingresado es incorrecto.',
                },
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'mensaje' => 'Cuenta registrada exitosamente.',
            'usuario' => new PerfilResource($usuario),
        ], Response::HTTP_CREATED);
    }

    private function respuestaRegistroPendiente(RegistroPendiente $solicitud): JsonResponse
    {
        return response()->json([
            'mensaje' => 'Solicitamos el envío de un código de verificación a tu correo.',
            'solicitud_id' => $solicitud->solicitud_id,
            'codigo_expira_en' => $solicitud->codigo_expira_en->toIso8601String(),
            'solicitud_expira_en' => $solicitud->solicitud_expira_en->toIso8601String(),
            'reenviar_en' => $solicitud->reenviar_en->toIso8601String(),
        ], Response::HTTP_ACCEPTED);
    }

    /**
     * Inicia sesión para usuarios normales y administradores activos, devolviendo el Bearer token (200 OK).
     */
    public function login(LoginApiRequest $request, IniciarSesionApi $accion): JsonResponse
    {
        $emailNormalizado = strtolower(trim((string) $request->input('email')));
        $password = (string) $request->input('password');

        $resultado = $accion->ejecutar(
            $emailNormalizado,
            $password,
            $request->filled('dispositivo') ? (string) $request->input('dispositivo') : 'Dispositivo móvil',
        );

        // Rechazo genérico tanto si no existe, si la contraseña es errónea o si la cuenta está deshabilitada
        if ($resultado === null) {
            return response()->json([
                'mensaje' => 'Las credenciales proporcionadas son incorrectas o la cuenta se encuentra inactiva.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json([
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $resultado['token'],
            'token_type' => 'Bearer',
            'usuario' => new PerfilResource($resultado['usuario']),
        ], Response::HTTP_OK);
    }

    /**
     * Cierra la sesión activa revocando únicamente el token utilizado en esta petición (200 OK).
     */
    public function logout(Request $request): JsonResponse
    {
        $tokenActual = $request->user()?->currentAccessToken();

        if ($tokenActual) {
            $tokenActual->delete();
        }

        return response()->json([
            'mensaje' => 'Sesión cerrada correctamente.',
        ], Response::HTTP_OK);
    }
}
