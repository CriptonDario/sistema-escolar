<?php

namespace App\Support;

use App\Enums\Rol;
use App\Models\User;

/**
 * Los módulos del panel que ve cada rol. Los usan el menú lateral y los
 * accesos de la pantalla de inicio, para que siempre muestren lo mismo.
 */
final class MenuDelPanel
{
    /** @return array<string, list<array{string, string, string, string}>> título => [ruta, patrón que la marca activa, icono, texto] */
    public static function para(User $usuario): array
    {
        $esAdmin = $usuario->tieneRol(Rol::Admin);
        $puerta = $usuario->tieneRol(Rol::Admin, Rol::Guardia);
        $consulta = $usuario->tieneRol(Rol::Admin, Rol::Direccion);

        $todas = [
            'Asistencia y acceso' => [
                ['visitas.index', 'visitas.*', 'bi-person-vcard', 'Visitantes', $puerta],
                ['incidencias.index', 'incidencias.*', 'bi-journal-text', 'Bitácora', true],
                ['historial.index', 'historial.*', 'bi-clock-history', 'Historial de asistencia', $consulta],
                ['permisos.index', 'permisos.*', 'bi-card-checklist', 'Permisos', $esAdmin],
                ['apoderados.index', 'apoderados.*', 'bi-people-fill', 'Apoderados (app)', $esAdmin],
            ],
            'Gestión académica' => [
                ['alumnos.index', 'alumnos.*', 'bi-mortarboard', 'Alumnos', $esAdmin],
                ['personal.index', 'personal.*', 'bi-person-badge', 'Personal', $esAdmin],
                ['grados.index', 'grados.*', 'bi-diagram-3-fill', 'Grados y secciones', $esAdmin],
                ['matriculas.index', 'matriculas.*', 'bi-journal-bookmark-fill', 'Matrículas', $esAdmin],
                ['materias.index', 'materias.*', 'bi-book-fill', 'Materias', $esAdmin],
                ['asignaciones.index', 'asignaciones.*', 'bi-person-workspace', 'Asig. docentes', $esAdmin],
                ['notas.index', 'notas.*', 'bi-journal-check', 'Notas', $esAdmin],
                ['horarios.index', 'horarios.*', 'bi-calendar-week', 'Horarios', $esAdmin],
                ['tareas.index', 'tareas.*', 'bi-list-task', 'Tareas y agenda', $esAdmin],
                ['conducta.index', 'conducta.*', 'bi-award-fill', 'Conducta', $esAdmin],
                ['comunicados.index', 'comunicados.*', 'bi-megaphone-fill', 'Comunicados', $esAdmin],
            ],
            'Administración' => [
                ['pagos.index', 'pagos.*', 'bi-cash-coin', 'Pagos', $esAdmin],
                ['conceptos.index', 'conceptos.*', 'bi-tags-fill', 'Conceptos de pago', $esAdmin],
                ['gastos.index', 'gastos.*', 'bi-receipt', 'Gastos', $esAdmin],
                ['inventario.index', 'inventario.*', 'bi-box-seam-fill', 'Inventario', $esAdmin],
            ],
            'Sistema' => [
                ['usuarios.index', 'usuarios.*', 'bi-person-gear', 'Usuarios del sistema', $esAdmin],
                ['integraciones.editar', 'integraciones.*', 'bi-plug-fill', 'Integraciones', $esAdmin],
                ['seguridad.index', 'seguridad.*', 'bi-shield-lock-fill', 'Seguridad', $esAdmin],
                ['ajustes.editar', 'ajustes.*', 'bi-gear-fill', 'Configuración', $esAdmin],
            ],
        ];

        $visibles = [];
        foreach ($todas as $titulo => $enlaces) {
            foreach ($enlaces as [$ruta, $patron, $icono, $texto, $seMuestra]) {
                if ($seMuestra) {
                    $visibles[$titulo][] = [$ruta, $patron, $icono, $texto];
                }
            }
        }

        return $visibles;
    }
}
