<?php

namespace App\Http\Resources;

use App\Support\ResumenDeAulas;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Los alumnos por nivel, grado y sección, para la app del administrador: los
 * mismos números que la pantalla de alumnos del panel web.
 *
 * @property ResumenDeAulas $resource
 */
class ResumenDeAulasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $resumen = $this->resource;

        return [
            'total' => $resumen->total,
            'sin_apoderado' => $resumen->sinApoderado,
            'sin_aula' => $resumen->sinAula,
            'de_baja' => $resumen->deBaja,
            'niveles' => array_values(array_map(fn (array $nivel) => [
                'nivel' => $nivel['nivel']->value,
                'etiqueta' => $nivel['nivel']->etiqueta(),
                'total' => $nivel['total'],
                'sin_apoderado' => $nivel['sinApoderado'],
                'grados' => array_map(fn (array $grado) => [
                    'id' => $grado['grado']->id,
                    'nombre' => $grado['grado']->nombre,
                    'total' => $grado['total'],
                    'sin_apoderado' => $grado['sinApoderado'],
                    'secciones' => array_map(fn (array $seccion) => [
                        'id' => $seccion['seccion']->id,
                        'nombre' => $seccion['seccion']->nombre,
                        'aula' => $seccion['seccion']->nombreCompleto(),
                        'total' => $seccion['total'],
                        'sin_apoderado' => $seccion['sinApoderado'],
                    ], $grado['secciones']),
                ], $nivel['grados']),
            ], $resumen->niveles)),
        ];
    }
}
