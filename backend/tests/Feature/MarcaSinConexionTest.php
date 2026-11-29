<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La portería guarda las marcas cuando se cae el internet y las envía al
 * volver. Cuentan con la hora en que se escaneó, no con la hora del envío.
 */
class MarcaSinConexionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['colegio.asistencia.hora_entrada' => '07:30', 'colegio.asistencia.tolerancia_minutos' => 0]);
        Alumno::factory()->create(['codigo' => 'ANA01']);
        $this->comoRol(Rol::Guardia);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_una_marca_enviada_tarde_cuenta_con_la_hora_en_que_se_escaneo(): void
    {
        // Escaneada a las 07:20 sin internet; se envía a las 07:50.
        CarbonImmutable::setTestNow('2026-11-23 07:50:00');

        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ANA01', 'hace_segundos' => 1800])
            ->assertOk()
            ->assertJsonPath('evento', 'entrada')
            ->assertJsonPath('entrada', '07:20');
    }

    public function test_sin_hace_segundos_cuenta_la_hora_actual(): void
    {
        CarbonImmutable::setTestNow('2026-11-23 07:50:00');

        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ANA01'])
            ->assertOk()
            ->assertJsonPath('evento', 'tardanza');
    }

    public function test_una_marca_de_ayer_ya_no_se_registra(): void
    {
        // Escaneada a las 23:50 de ayer, enviada a las 00:10.
        CarbonImmutable::setTestNow('2026-11-23 00:10:00');

        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ANA01', 'hace_segundos' => 1200])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hace_segundos');
    }

    public function test_no_acepta_marcas_de_mas_de_doce_horas(): void
    {
        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ANA01', 'hace_segundos' => 50000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hace_segundos');
    }
}
