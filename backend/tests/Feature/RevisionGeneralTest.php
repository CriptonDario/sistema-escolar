<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\ConceptoPago;
use App\Models\Grado;
use App\Models\Pago;
use App\Models\Personal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fallos encontrados al usar el sistema de punta a punta (24/11/2026). */
class RevisionGeneralTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['rol' => Rol::Admin]);
    }

    public function test_el_codigo_se_reconoce_en_minusculas(): void
    {
        Alumno::factory()->create(['codigo' => '2SB-01']);

        $this->actingAs($this->admin)->postJson('/kiosco/marcar', ['codigo' => ' 2sb-01 '])->assertOk()->assertJsonPath('registrado', true);
    }

    public function test_alumno_y_trabajador_no_comparten_codigo(): void
    {
        Alumno::factory()->create(['codigo' => 'X-1']);
        Personal::factory()->create(['codigo' => 'X-2']);

        $this->actingAs($this->admin)->post('/personal', ['nombres' => 'A', 'apellidos' => 'B', 'codigo' => 'x-1', 'tipo' => 'docente'])
            ->assertSessionHasErrors(['codigo' => 'Ya hay un alumno con ese código.']);
        $this->actingAs($this->admin)->post('/alumnos', ['nombres' => 'A', 'apellidos' => 'B', 'codigo' => 'X-2'])
            ->assertSessionHasErrors(['codigo' => 'Ya hay un trabajador con ese código.']);
    }

    public function test_al_editar_se_conserva_el_propio_codigo(): void
    {
        $alumno = Alumno::factory()->create(['codigo' => 'X-1']);

        $this->actingAs($this->admin)->put("/alumnos/{$alumno->id}", ['nombres' => 'Nuevo', 'apellidos' => 'B', 'codigo' => 'X-1', 'seccion_id' => $alumno->seccion_id])
            ->assertSessionHasNoErrors();
        $this->assertSame('Nuevo', $alumno->fresh()->nombres);
    }

    public function test_el_doble_toque_no_duplica_un_pago(): void
    {
        $datos = [
            'alumno_id' => Alumno::factory()->create()->id, 'anio' => now()->year, 'monto' => 300, 'metodo' => 'efectivo', 'fecha' => today()->toDateString(),
            'concepto_id' => ConceptoPago::query()->create(['nombre' => 'Matrícula', 'tipo' => 'matricula', 'monto' => 300])->id,
        ];

        $this->actingAs($this->admin)->post('/pagos', $datos)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/pagos', $datos)->assertSessionHasErrors('monto');
        $this->assertSame(1, Pago::query()->count());

        $this->travel(2)->minutes();
        $this->actingAs($this->admin)->post('/pagos', $datos)->assertSessionHasNoErrors();
    }

    public function test_un_grado_con_apostrofo_sigue_pidiendo_confirmacion(): void
    {
        Grado::query()->create(['nivel' => 'primaria', 'nombre' => "7mo D'Prueba", 'orden' => 7]);

        $this->actingAs($this->admin)->get('/grados')->assertOk()
            ->assertDontSee("confirm('¿Eliminar el grado 7mo D&#039;Prueba", false)
            ->assertSee('7mo D\u0027Prueba', false);
    }

    public function test_busca_sin_tildes_ni_mayusculas(): void
    {
        Alumno::factory()->create(['nombres' => 'Íñigo', 'apellidos' => 'Pérez Núñez']);
        Alumno::factory()->create(['nombres' => 'Otro', 'apellidos' => 'Salas']);

        $this->assertSame(1, Alumno::query()->buscar('PEREZ inigo')->count());
        $this->assertSame(0, Alumno::query()->buscar('%')->count());
    }

    public function test_la_api_no_muestra_nombres_internos(): void
    {
        $this->actingAs($this->admin)->getJson('/api/v1/alumnos/9999/foto')->assertNotFound()->assertJsonMissing(['exception']);
        $this->assertStringNotContainsString('App\\', $this->getJson('/api/v1/nada')->getContent());
    }

    public function test_no_se_publican_tareas_con_fecha_pasada(): void
    {
        $alumno = Alumno::factory()->create();

        $this->actingAs($this->admin)->post('/tareas', ['seccion_id' => $alumno->seccion_id, 'tipo' => 'tarea', 'titulo' => 'x', 'fecha_entrega' => '2020-01-01'])
            ->assertSessionHasErrors(['fecha_entrega' => 'La fecha de entrega no puede ser anterior a hoy.']);
    }
}
