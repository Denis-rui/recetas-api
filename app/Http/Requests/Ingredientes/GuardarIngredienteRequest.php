<?php

namespace App\Http\Requests\Ingredientes;

use App\Actions\Ingredientes\GuardarIngrediente;
use App\Models\Ingrediente;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarIngredienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ingrediente = $this->route('ingrediente');

        return $ingrediente instanceof Ingrediente
            ? $this->user()->can('update', $ingrediente)
            : $this->user()->can('create', Ingrediente::class);
    }

    protected function prepareForValidation(): void
    {
        $nombre = $this->input('nombre');

        if (is_string($nombre)) {
            $this->merge([
                'nombre' => preg_replace('/\A[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+\z/u', '', $nombre) ?? $nombre,
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ingrediente = $this->route('ingrediente');
        $nombreUnico = Rule::unique(Ingrediente::class, 'nombre');

        if ($ingrediente instanceof Ingrediente) {
            $nombreUnico->ignore($ingrediente);
        }

        return ['nombre' => ['bail', 'required', 'string', 'max:150', $nombreUnico]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del ingrediente es obligatorio.',
            'nombre.string' => 'El nombre del ingrediente debe ser un texto válido.',
            'nombre.max' => 'El nombre del ingrediente no puede superar los 150 caracteres.',
            'nombre.unique' => GuardarIngrediente::NOMBRE_DUPLICADO,
        ];
    }
}
