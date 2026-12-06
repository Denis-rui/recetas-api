<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Receta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class RecetaCompartidaController extends Controller
{
    /**
     * Redirige el enlace público de una receta publicada al esquema de la app.
     */
    public function redirigir(int $receta): RedirectResponse
    {
        $recetaPublicada = Receta::query()
            ->publicada()
            ->findOrFail($receta);

        return redirect()->away(sprintf(
            '%s://receta/%d',
            config('enlaces.esquema_app', 'quepreparamos'),
            $recetaPublicada->id,
        ));
    }

    /**
     * Asociación de Android App Links para el dominio público.
     */
    public function assetlinks(): JsonResponse
    {
        $huellas = config('enlaces.android_sha256', []);

        if ($huellas === []) {
            abort(404);
        }

        return response()->json([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => config('enlaces.android_package', 'com.quepreparamos.app'),
                    'sha256_cert_fingerprints' => array_values($huellas),
                ],
            ],
        ]);
    }
}
