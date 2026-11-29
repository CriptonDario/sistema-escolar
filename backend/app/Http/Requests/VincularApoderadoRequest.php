<?php

namespace App\Http\Requests;

use App\Enums\Parentesco;
use App\Models\Apoderado;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Vincular un padre, madre o apoderado con un alumno, por su celular. */
class VincularApoderadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('telefono')) {
            $this->merge(['telefono' => Apoderado::normalizarTelefono((string) $this->input('telefono'))]);
        }
    }

    public function rules(): array
    {
        return [
            // El nombre solo hace falta si el celular todavía no es de ningún apoderado.
            'nombres' => ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => Apoderado::conCelular((string) $this->input('telefono')) === null)],
            'telefono' => ['required', 'string', 'digits_between:7,15', function (string $atributo, mixed $telefono, Closure $fallar) {
                if (! Apoderado::celularDisponible((string) $telefono)) {
                    $fallar("El celular {$telefono} ya es el usuario de otra cuenta que no es de apoderado.");
                }
            }],
            'parentesco' => ['required', Rule::enum(Parentesco::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'nombres.required' => 'Ese celular aún no está registrado: escribe el nombre del padre, madre o apoderado.',
            'telefono.required' => 'Escribe el celular del padre, madre o apoderado.',
            'telefono.digits_between' => 'Escribe un celular válido (7 a 15 dígitos).',
            'parentesco.required' => 'Indica el parentesco: padre, madre o apoderado.',
            'parentesco.enum' => 'El parentesco debe ser padre, madre o apoderado.',
        ];
    }
}
