<?php

namespace App\Actions;

use App\Enums\Parentesco;
use App\Models\Alumno;
use App\Models\Apoderado;
use Illuminate\Support\Facades\DB;

/**
 * Vincula a un padre, madre o apoderado con un alumno. Se le reconoce por su
 * celular: si ya hay un apoderado con ese número (por ejemplo, el de un
 * hermano) se le agrega este hijo; si no, se le crea su cuenta de la app,
 * cuyo usuario es ese celular. La usan el panel, el Excel y la API.
 */
class VincularApoderado
{
    public function __construct(private readonly GuardarApoderado $guardarApoderado) {}

    public function ejecutar(Alumno $alumno, string $nombres, string $telefono, ?Parentesco $parentesco = null): Apoderado
    {
        return DB::transaction(function () use ($alumno, $nombres, $telefono, $parentesco) {
            $apoderado = Apoderado::conCelular($telefono)
                ?? $this->guardarApoderado->ejecutar(['nombres' => $nombres, 'telefono' => Apoderado::normalizarTelefono($telefono)]);

            $this->guardarApoderado->vincular($apoderado, $alumno->id, ($parentesco ?? Parentesco::Apoderado)->value);
            $alumno->unsetRelation('apoderados');

            return $apoderado;
        });
    }
}
