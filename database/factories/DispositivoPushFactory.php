<?php

namespace Database\Factories;

use App\Models\DispositivoPush;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DispositivoPush>
 */
class DispositivoPushFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $token = 'ExpoPushToken['.Str::random(24).']';

        return [
            'personal_access_token_id' => fn () => User::factory()->create()->createToken('Dispositivo de prueba')->accessToken->id,
            'token_hash' => hash('sha256', $token),
            'expo_push_token' => $token,
            'version_registro' => (string) Str::uuid(),
        ];
    }
}
