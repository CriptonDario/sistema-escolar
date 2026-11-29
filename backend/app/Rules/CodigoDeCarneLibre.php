<?php

namespace App\Rules;

use App\Models\Alumno;
use App\Models\Personal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * El código del carné no puede ser el de nadie más, ni alumno ni trabajador:
 * si se repite, en la puerta no se sabe a quién marcar.
 */
class CodigoDeCarneLibre implements ValidationRule
{
    public function __construct(private readonly Alumno|Personal|null $actual = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach ([[Alumno::class, 'Ya hay un alumno con ese código.'], [Personal::class, 'Ya hay un trabajador con ese código.']] as [$modelo, $mensaje]) {
            $repetido = $modelo::query()
                ->whereRaw('UPPER(codigo) = ?', [mb_strtoupper(trim($value))])
                ->when($this->actual instanceof $modelo, fn ($q) => $q->whereKeyNot($this->actual->getKey()))
                ->exists();

            if ($repetido) {
                $fail($mensaje);

                return;
            }
        }
    }
}
