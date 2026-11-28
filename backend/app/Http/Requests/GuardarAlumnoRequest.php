<?php

namespace App\Http\Requests;

use App\Enums\Parentesco;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Support\FotoDePersona;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarAlumnoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Los celulares de los apoderados se validan y se guardan ya normalizados
     * (solo dígitos). Si lo escrito no tiene ningún dígito ("sin cel"), se deja
     * tal cual para que la validación lo rechace en vez de tomarlo como vacío.
     */
    protected function prepareForValidation(): void
    {
        $apoderados = $this->input('apoderados');

        if (is_array($apoderados)) {
            $this->merge(['apoderados' => array_map(function ($fila) {
                if (! is_array($fila) || ! isset($fila['telefono'])) {
                    return $fila;
                }
                $normalizado = Apoderado::normalizarTelefono((string) $fila['telefono']);

                return ['telefono' => $normalizado === '' ? trim((string) $fila['telefono']) : $normalizado] + $fila;
            }, $apoderados)]);
        }
    }

    public function rules(): array
    {
        return self::reglasDeDatos($this->route('alumno')) + FotoDePersona::reglas();
    }

    /**
     * Reglas de los datos (sin la foto). Las usa también la importación desde Excel.
     *
     * @return array<string, mixed>
     */
    public static function reglasDeDatos(?Alumno $alumno): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('alumnos', 'codigo')->ignore($alumno)],
            'nombres' => ['required', 'string', 'max:80'],
            'apellidos' => ['required', 'string', 'max:80'],
            'dni' => ['nullable', 'string', 'max:15'],
            'fecha_nacimiento' => ['nullable', 'date', 'before:today'],
            'seccion_id' => ['nullable', 'integer', Rule::exists('secciones', 'id')],
            'activo' => ['sometimes', 'boolean'],
            // Con correo, el alumno tiene cuenta para entrar a la app.
            'correo' => ['nullable', 'email', 'max:120', Rule::unique('users', 'usuario')->ignore($alumno?->user_id)],
            // Padres o apoderados: se reconocen por su celular, que es su usuario en la app.
            'apoderados' => ['sometimes', 'array', 'max:3'],
            'apoderados.*.nombres' => ['nullable', 'string', 'max:120', 'required_with:apoderados.*.telefono'],
            'apoderados.*.telefono' => ['nullable', 'string', 'required_with:apoderados.*.nombres', 'digits_between:7,15', self::celularLibre(...)],
            'apoderados.*.parentesco' => ['nullable', Rule::enum(Parentesco::class)],
            'quitar_apoderados' => ['sometimes', 'array'],
            'quitar_apoderados.*' => ['integer'],
        ];
    }

    private static function celularLibre(string $atributo, mixed $telefono, Closure $fallar): void
    {
        if (! Apoderado::celularDisponible((string) $telefono)) {
            $fallar("El celular {$telefono} ya es el usuario de otra cuenta que no es de apoderado.");
        }
    }

    public function messages(): array
    {
        return self::mensajesDeDatos() + FotoDePersona::mensajes();
    }

    /** @return array<string, string> */
    public static function mensajesDeDatos(): array
    {
        return [
            'codigo.unique' => 'Ya hay un alumno con ese código.',
            'codigo.regex' => 'El código solo puede tener letras, números y guiones.',
            'correo.unique' => 'Ese correo ya lo usa otra cuenta.',
            'apoderados.*.nombres.required_with' => 'Escribe el nombre del padre, madre o apoderado.',
            'apoderados.*.telefono.required_with' => 'Falta el celular del padre, madre o apoderado: es su usuario en la app.',
            'apoderados.*.telefono.digits_between' => 'Escribe un celular válido para el apoderado (7 a 15 dígitos).',
            'apoderados.*.parentesco' => 'El parentesco debe ser Padre, Madre o Apoderado.',
        ];
    }
}
