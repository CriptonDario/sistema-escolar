<?php

namespace App\Actions;

use App\Enums\Parentesco;
use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Services\Cuentas\CreadorDeCuentas;
use App\Support\FotoDePersona;
use Illuminate\Support\Facades\DB;

/**
 * Crea o actualiza un alumno y mantiene al día su cuenta de acceso y sus
 * padres o apoderados. La usan la API, el panel web y la importación de Excel.
 */
class GuardarAlumno
{
    private const CAMPOS = ['codigo', 'nombres', 'apellidos', 'dni', 'fecha_nacimiento', 'seccion_id', 'activo'];

    public function __construct(
        private readonly CreadorDeCuentas $cuentas,
        private readonly VincularApoderado $vincularApoderado,
    ) {}

    /**
     * @param  array<string, mixed>  $datos  ya validados (GuardarAlumnoRequest)
     */
    public function ejecutar(array $datos, ?Alumno $alumno = null): Alumno
    {
        return DB::transaction(function () use ($datos, $alumno) {
            $alumno ??= new Alumno;
            $alumno->fill(array_intersect_key($datos, array_flip(self::CAMPOS)))->save();

            FotoDePersona::guardar($alumno, $datos, 'alumnos');

            // Con correo el alumno tiene cuenta; si cambia, cambia su usuario.
            if (! empty($datos['correo'])) {
                $this->cuentas->sincronizar($alumno, $datos['correo'], Rol::Alumno);
            }

            // Un alumno dado de baja tampoco entra a la app.
            $alumno->user?->update(['activo' => $alumno->activo]);

            $this->apoderados($alumno, $datos);

            return $alumno;
        });
    }

    /**
     * Vincula a los padres o apoderados escritos en la ficha. Se reconocen por
     * su celular: si ya hay un apoderado con ese número (por ejemplo, el de un
     * hermano) se le agrega este hijo; si no, se le crea su cuenta de la app,
     * cuyo usuario es ese celular.
     *
     * @param  array<string, mixed>  $datos
     */
    private function apoderados(Alumno $alumno, array $datos): void
    {
        $quitar = array_map('intval', $datos['quitar_apoderados'] ?? []);
        if ($quitar !== []) {
            $alumno->apoderados()->detach($quitar);
        }

        foreach ($datos['apoderados'] ?? [] as $fila) {
            $telefono = Apoderado::normalizarTelefono((string) ($fila['telefono'] ?? ''));

            if ($telefono !== '') {
                $this->vincularApoderado->ejecutar($alumno, (string) $fila['nombres'], $telefono, Parentesco::tryFrom((string) ($fila['parentesco'] ?? '')));
            }
        }

        $alumno->unsetRelation('apoderados');
    }
}
