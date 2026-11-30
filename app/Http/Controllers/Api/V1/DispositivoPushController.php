<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notificaciones\RegistrarDispositivoPushRequest;
use App\Models\DispositivoPush;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class DispositivoPushController extends Controller
{
    public function actualizar(RegistrarDispositivoPushRequest $request): Response
    {
        $sesion = $request->user()->currentAccessToken();
        $expoToken = $request->validated('expo_push_token');
        $hash = hash('sha256', $expoToken);

        DB::transaction(function () use ($sesion, $expoToken, $hash): void {
            abort_unless($sesion->newQuery()->lockForUpdate()->find($sesion->getKey()), 401);

            DispositivoPush::query()->where('personal_access_token_id', $sesion->getKey())
                ->where('token_hash', '!=', $hash)
                ->delete();

            DispositivoPush::query()->upsert([[
                'personal_access_token_id' => $sesion->getKey(),
                'token_hash' => $hash,
                'expo_push_token' => Crypt::encryptString($expoToken),
                'version_registro' => (string) Str::uuid(),
            ]], ['token_hash'], ['personal_access_token_id', 'expo_push_token', 'version_registro']);
        }, attempts: 3);

        return response()->noContent();
    }

    public function eliminar(Request $request): Response
    {
        $sesion = $request->user()->currentAccessToken();
        abort_unless($sesion instanceof PersonalAccessToken, 403);

        DB::transaction(function () use ($sesion): void {
            if ($sesion->newQuery()->lockForUpdate()->find($sesion->getKey())) {
                DispositivoPush::query()->where('personal_access_token_id', $sesion->getKey())->delete();
            }
        }, attempts: 3);

        return response()->noContent();
    }
}
