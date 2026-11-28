<?php

namespace App\Support;

use App\Enums\Nivel;
use App\Models\Grado;
use App\Models\Seccion;
use Illuminate\Support\Facades\DB;

/**
 * Cuántos alumnos activos hay en cada nivel, grado y sección, y cuántos
 * siguen sin padre, madre ni apoderado. Todo sale de una sola consulta
 * agrupada, así que cuesta lo mismo con 100 que con 2000 alumnos.
 */
final class ResumenDeAulas
{
    /**
     * @param  array<string, array{nivel: Nivel, total: int, sinApoderado: int, grados: list<array{grado: Grado, total: int, sinApoderado: int, secciones: list<array{seccion: Seccion, total: int, sinApoderado: int}>}>}>  $niveles
     */
    private function __construct(
        public readonly array $niveles,
        public readonly int $total,
        public readonly int $sinApoderado,
        public readonly int $sinAula,
        public readonly int $deBaja,
    ) {}

    public static function calcular(): self
    {
        // Una sola consulta: por aula y estado, cuántos hay y cuántos sin apoderado.
        // El EXISTS usa la clave primaria de alumno_apoderado (alumno_id primero).
        $filas = DB::table('alumnos')
            ->groupBy('seccion_id', 'activo')
            ->selectRaw('seccion_id, activo, COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN EXISTS (SELECT 1 FROM alumno_apoderado WHERE alumno_apoderado.alumno_id = alumnos.id) THEN 0 ELSE 1 END) AS sin_apoderado')
            ->get();

        /** @var array<int, array{total: int, sin: int}> $porAula */
        $porAula = [];
        $total = $sinApoderado = $sinAula = $deBaja = 0;
        foreach ($filas as $fila) {
            $cantidad = (int) $fila->total;
            $sin = (int) $fila->sin_apoderado;

            if (! $fila->activo) {
                $deBaja += $cantidad;
            } elseif ($fila->seccion_id === null) {
                $sinAula += $cantidad;
            } else {
                $porAula[(int) $fila->seccion_id] = ['total' => $cantidad, 'sin' => $sin];
            }

            if ($fila->activo) {
                $total += $cantidad;
                $sinApoderado += $sin;
            }
        }

        // Nivel > grado > sección, en el orden de Aulas::activas().
        $niveles = [];
        $grados = [];
        $aulas = Aulas::activas();
        foreach ($aulas as $seccion) {
            $conteo = $porAula[$seccion->id] ?? ['total' => 0, 'sin' => 0];
            $grado = $seccion->grado;
            $clave = $grado->nivel->value;

            $niveles[$clave] ??= ['nivel' => $grado->nivel, 'total' => 0, 'sinApoderado' => 0, 'grados' => []];
            $niveles[$clave]['total'] += $conteo['total'];
            $niveles[$clave]['sinApoderado'] += $conteo['sin'];

            $grados[$clave][$grado->id] ??= ['grado' => $grado, 'total' => 0, 'sinApoderado' => 0, 'secciones' => []];
            $grados[$clave][$grado->id]['total'] += $conteo['total'];
            $grados[$clave][$grado->id]['sinApoderado'] += $conteo['sin'];
            $grados[$clave][$grado->id]['secciones'][] = ['seccion' => $seccion, 'total' => $conteo['total'], 'sinApoderado' => $conteo['sin']];
        }

        foreach ($grados as $clave => $delNivel) {
            $niveles[$clave]['grados'] = array_values($delNivel);
        }

        // Alumnos activos en un aula (o grado) desactivada: no aparecen en la
        // navegación, así que se cuentan como "sin aula" para reasignarlos.
        $activas = $aulas->pluck('id')->flip();
        foreach ($porAula as $id => $conteo) {
            if (! $activas->has($id)) {
                $sinAula += $conteo['total'];
            }
        }

        return new self($niveles, $total, $sinApoderado, $sinAula, $deBaja);
    }

    /**
     * Qué se está viendo, para el título de la lista: "2do Secundaria A",
     * "Primaria", "Sin aula" o "Todos los alumnos".
     *
     * @param  array<string, mixed>  $filtros
     */
    public function titulo(array $filtros): string
    {
        $seccion = $filtros['seccion_id'] ?? null;

        if ($seccion === 'ninguna') {
            return 'Alumnos sin aula';
        }

        if (is_numeric($seccion)) {
            return ($this->seccion((int) $seccion)['seccion'] ?? null)?->nombreCompleto() ?? 'Aula';
        }

        if (isset($filtros['nivel'], $this->niveles[$filtros['nivel']])) {
            return $this->niveles[$filtros['nivel']]['nivel']->etiqueta();
        }

        return 'Todos los alumnos';
    }

    /**
     * El nivel que debe verse abierto en la navegación: el del filtro o el del aula elegida.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function nivelAbierto(array $filtros): ?string
    {
        if (isset($filtros['nivel'])) {
            return $filtros['nivel'];
        }

        $seccion = $filtros['seccion_id'] ?? null;

        return is_numeric($seccion) ? ($this->seccion((int) $seccion)['seccion'] ?? null)?->grado->nivel->value : null;
    }

    /**
     * El aula elegida, para el título de la lista.
     *
     * @return array{seccion: Seccion, total: int, sinApoderado: int}|null
     */
    public function seccion(int $id): ?array
    {
        foreach ($this->niveles as $nivel) {
            foreach ($nivel['grados'] as $grado) {
                foreach ($grado['secciones'] as $seccion) {
                    if ($seccion['seccion']->id === $id) {
                        return $seccion;
                    }
                }
            }
        }

        return null;
    }
}
