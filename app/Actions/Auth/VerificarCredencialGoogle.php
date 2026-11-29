<?php

namespace App\Actions\Auth;

use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Google\Auth\AccessToken;
use Google\Auth\OAuth2;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use UnexpectedValueException;

class VerificarCredencialGoogle
{
    /** @return array{sub: string, email: string, nombre: string, correo_acreditado: bool}|null */
    public function ejecutar(string $token): ?array
    {
        $clientId = config('services.google.client_id');
        if (! is_string($clientId) || blank($clientId)) {
            throw new ServiceUnavailableHttpException(null, 'El acceso con Google todavía no está configurado.');
        }

        if (! preg_match('/\A[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+){2}\z/', $token)) {
            return null;
        }

        $oauth = new OAuth2(['audience' => $clientId]);
        $oauth->setIdToken($token);
        $claves = $this->obtenerClaves();

        try {
            $payload = $oauth->verifyIdToken($claves);
        } catch (DomainException|InvalidArgumentException|UnexpectedValueException) {
            return null;
        }

        $sub = $payload->sub ?? null;
        $email = $payload->email ?? null;
        $exp = $payload->exp ?? null;
        if (! in_array($payload->iss ?? null, [AccessToken::OAUTH2_ISSUER, AccessToken::OAUTH2_ISSUER_HTTPS], true)
            || ($payload->aud ?? null) !== $clientId
            || ! is_int($exp) || $exp <= now()->timestamp
            || ! is_string($sub) || $sub === '' || strlen($sub) > 255
            || ! is_string($email) || strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($payload->email_verified ?? null) !== true) {
            return null;
        }

        $email = Str::lower($email);
        $nombre = is_string($payload->name ?? null) ? trim($payload->name) : '';

        return [
            'sub' => $sub,
            'email' => $email,
            'nombre' => $nombre !== '' ? Str::substr($nombre, 0, 255) : Str::before($email, '@'),
            'correo_acreditado' => str_ends_with($email, '@gmail.com')
                || (is_string($payload->hd ?? null) && trim($payload->hd) !== ''),
        ];
    }

    /** @return array<string, Key> */
    private function obtenerClaves(): array
    {
        $cacheKey = 'auth.google.claves_publicas';
        $documento = Cache::get($cacheKey);

        try {
            if (! is_array($documento)) {
                $respuesta = Http::acceptJson()->connectTimeout(3)->timeout(5)->get(AccessToken::FEDERATED_SIGNON_CERT_URL);
                $documento = $respuesta->successful() ? $respuesta->json() : null;
                if (! is_array($documento)) {
                    throw new ServiceUnavailableHttpException(null, 'No pudimos conectar con Google. Inténtalo nuevamente.');
                }

                $claves = JWK::parseKeySet($documento, 'RS256');
                $vigencia = preg_match('/(?:^|,)\s*max-age=(\d+)/i', $respuesta->header('Cache-Control'), $coincidencias)
                    ? max(0, (int) $coincidencias[1] - (int) $respuesta->header('Age'))
                    : 300;
                Cache::put($cacheKey, $documento, min($vigencia, 21600));

                return $claves;
            }

            return JWK::parseKeySet($documento, 'RS256');
        } catch (ConnectionException|DomainException|InvalidArgumentException|UnexpectedValueException) {
            throw new ServiceUnavailableHttpException(null, 'No pudimos verificar el acceso con Google. Inténtalo nuevamente.');
        }
    }
}
