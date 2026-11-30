<?php

namespace App\Http\Requests\Api\V1\Notificaciones;

use Illuminate\Foundation\Http\FormRequest;
use Laravel\Sanctum\PersonalAccessToken;

class RegistrarDispositivoPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->currentAccessToken() instanceof PersonalAccessToken;
    }

    /** @return array{expo_push_token: list<string>} */
    public function rules(): array
    {
        return [
            'expo_push_token' => ['required', 'string', 'max:255', 'regex:/\AExpo(?:nent)?PushToken\[[A-Za-z0-9_-]+\]\z/'],
        ];
    }

    public function messages(): array
    {
        return [
            'expo_push_token.required' => 'Envía el token de notificaciones del dispositivo.',
            'expo_push_token.regex' => 'El token de notificaciones debe ser un token de Expo válido.',
        ];
    }
}
