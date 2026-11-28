<?php

namespace App\Http\Requests;

use App\Enums\Nivel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros de las listas de alumnos: la pantalla, su descarga en Excel y la
 * API usan los mismos (ver Alumno::scopeFiltrar).
 */
class FiltrarAlumnosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:60'],
            'nivel' => ['nullable', Rule::enum(Nivel::class)],
            // El id del aula, o "ninguna" para los alumnos que aún no tienen.
            'seccion_id' => ['nullable', 'regex:/^(\d+|ninguna)$/'],
            'estado' => ['nullable', Rule::in(['activos', 'baja', 'todos'])],
            'sin_apoderado' => ['nullable', 'boolean'],
        ];
    }

    /** @return array{q?: string, nivel?: string, seccion_id?: string, estado: string, sin_apoderado: bool} */
    public function filtros(): array
    {
        $datos = array_filter($this->validated(), fn ($valor) => $valor !== null && $valor !== '');

        return ['estado' => $datos['estado'] ?? 'activos', 'sin_apoderado' => $this->boolean('sin_apoderado')] + $datos;
    }
}
