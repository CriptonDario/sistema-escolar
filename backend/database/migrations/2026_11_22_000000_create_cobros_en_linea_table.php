<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cobros en línea de pensiones: el apoderado elige los meses, paga en la
 * pasarela y, cuando esta confirma, se registra un pago por cada mes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cobros_en_linea', function (Blueprint $table) {
            $table->id();
            $table->string('referencia', 64)->unique()->comment('La que viaja a la pasarela (external_reference)');
            $table->foreignId('alumno_id')->constrained('alumnos')->restrictOnDelete();
            $table->foreignId('apoderado_id')->nullable()->constrained('apoderados')->nullOnDelete();
            $table->foreignId('concepto_id')->constrained('conceptos_pago')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->json('meses');
            $table->decimal('monto', 8, 2);
            $table->string('estado', 20)->default('pendiente');
            $table->string('pasarela_id', 100)->nullable()->comment('Id del cobro (preferencia) en la pasarela');
            $table->string('pago_externo_id', 50)->nullable()->comment('Id del pago aprobado en la pasarela');
            $table->timestamp('pagado_en')->nullable();
            $table->timestamps();

            $table->index(['alumno_id', 'anio', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cobros_en_linea');
    }
};
