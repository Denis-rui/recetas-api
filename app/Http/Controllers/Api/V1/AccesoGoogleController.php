<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AccesoGoogleApi;
use App\Actions\Auth\VerificarCredencialGoogle;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PerfilResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccesoGoogleController extends Controller
{
    public function login(Request $request, VerificarCredencialGoogle $verificador, AccesoGoogleApi $accion): JsonResponse
    {
        $datos = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
            'dispositivo' => ['nullable', 'string', 'max:255'],
        ]);

        $identidad = $verificador->ejecutar($datos['id_token']);
        if ($identidad === null) {
            return $this->credencialInvalida();
        }

        $resultado = $accion->iniciarSesion($identidad, $datos['dispositivo'] ?? 'Dispositivo móvil');

        return response()->json([
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $resultado['token'],
            'token_type' => 'Bearer',
            'usuario' => new PerfilResource($resultado['usuario']),
        ]);
    }

    public function vincular(Request $request, VerificarCredencialGoogle $verificador, AccesoGoogleApi $accion): JsonResponse
    {
        $datos = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
            'current_password' => ['required', 'string'],
        ]);

        $identidad = $verificador->ejecutar($datos['id_token']);
        if ($identidad === null) {
            return $this->credencialInvalida();
        }

        $usuario = $accion->vincular($request->user(), $identidad, $datos['current_password']);

        return response()->json([
            'mensaje' => 'Cuenta de Google vinculada.',
            'usuario' => new PerfilResource($usuario),
        ]);
    }

    private function credencialInvalida(): JsonResponse
    {
        return response()->json([
            'mensaje' => 'No pudimos verificar tu cuenta de Google. Vuelve a seleccionarla.',
        ], 401);
    }
}
