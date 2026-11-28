<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para que la lista de alumnos responda igual de rápido con miles de
 * registros: por aula y estado (lo que filtra la pantalla) y por apellidos
 * (el orden de la lista).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alumnos', function (Blueprint $table) {
            $table->index(['activo', 'apellidos', 'nombres'], 'alumnos_activo_apellidos_index');
            $table->index(['seccion_id', 'activo', 'apellidos', 'nombres'], 'alumnos_seccion_activo_index');
        });
    }

    public function down(): void
    {
        // En MySQL, el índice compuesto que empieza por seccion_id reemplazó al de
        // su clave foránea: antes de quitarlo, la clave foránea recibe uno propio.
        if (! Schema::hasIndex('alumnos', 'alumnos_seccion_id_index')) {
            Schema::table('alumnos', function (Blueprint $table) {
                $table->index('seccion_id', 'alumnos_seccion_id_index');
            });
        }

        Schema::table('alumnos', function (Blueprint $table) {
            $table->dropIndex('alumnos_activo_apellidos_index');
            $table->dropIndex('alumnos_seccion_activo_index');
        });
    }
};
