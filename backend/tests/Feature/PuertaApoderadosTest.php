<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\Grado;
use App\Models\Personal;
use App\Models\Seccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * En la puerta, al marcar o buscar a un alumno, el guardia ve al instante
 * quién puede recogerlo: madre, padre o apoderado, con su celular.
 */
class PuertaApoderadosTest extends TestCase
{
    use RefreshDatabase;

    private Alumno $pepe;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTime(7, 10));

        $aula = Seccion::factory()->for(Grado::factory()->create(['nombre' => '2do Secundaria']))->create(['nombre' => 'A']);
        $this->pepe = Alumno::factory()->for($aula)->create(['codigo' => 'ALU0002', 'nombres' => 'Pepe', 'apellidos' => 'Moya']);

        // Se vinculan en desorden: la respuesta los trae madre, padre y luego apoderados.
        $tio = Apoderado::factory()->create(['nombres' => 'Juan Moya', 'telefono' => '911111111']);
        $padre = Apoderado::factory()->create(['nombres' => 'Dario Moya', 'telefono' => '920278687']);
        $madre = Apoderado::factory()->create(['nombres' => 'Carmen Condori', 'telefono' => '987654321']);
        $tio->hijos()->attach($this->pepe, ['parentesco' => 'apoderado']);
        $padre->hijos()->attach($this->pepe, ['parentesco' => 'padre']);
        $madre->hijos()->attach($this->pepe, ['parentesco' => 'madre']);

        Sanctum::actingAs(User::factory()->rol(Rol::Guardia)->create());
    }

    public function test_al_marcar_al_alumno_la_puerta_ve_quien_puede_recogerlo(): void
    {
        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ALU0002'])->assertOk()
            ->assertJsonPath('persona.id', $this->pepe->id)
            ->assertJsonPath('persona.tipo', 'alumno')
            ->assertJsonPath('persona.apoderados.0.nombres', 'Carmen Condori')
            ->assertJsonPath('persona.apoderados.0.parentesco', 'madre')
            ->assertJsonPath('persona.apoderados.0.parentesco_etiqueta', 'Madre')
            ->assertJsonPath('persona.apoderados.0.telefono', '987654321')
            ->assertJsonPath('persona.apoderados.1.parentesco', 'padre')
            ->assertJsonPath('persona.apoderados.2.nombres', 'Juan Moya')
            ->assertJsonPath('persona.apoderados.2.parentesco_etiqueta', 'Apoderado');
    }

    public function test_el_personal_y_los_visitantes_no_traen_apoderados(): void
    {
        Personal::factory()->create(['codigo' => 'DOC-01']);

        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'DOC-01'])->assertOk()
            ->assertJsonPath('persona.tipo', 'personal')
            ->assertJsonPath('persona.apoderados', []);
    }

    public function test_buscar_y_el_resumen_del_dia_traen_a_los_apoderados_sin_consultas_de_mas(): void
    {
        $this->getJson('/api/v1/asistencia/personas?q=moya')->assertOk()
            ->assertJsonPath('personas.0.nombre', 'Pepe Moya')
            ->assertJsonCount(3, 'personas.0.apoderados');

        // Diez alumnos marcados cuestan las mismas consultas que uno.
        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ALU0002']);
        $contar = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/asistencia/hoy')->assertOk();

            return count(DB::getQueryLog());
        };
        $conUno = $contar();

        $madre = Apoderado::query()->where('telefono', '987654321')->sole();
        foreach (Alumno::factory()->count(9)->for($this->pepe->seccion)->create() as $alumno) {
            $madre->hijos()->attach($alumno, ['parentesco' => 'madre']);
            $this->postJson('/api/v1/asistencia/marcar', ['codigo' => $alumno->codigo])->assertOk();
        }

        $this->assertSame($conUno, $contar());
        $this->getJson('/api/v1/asistencia/hoy')->assertJsonPath('ultimas.0.persona.apoderados.0.parentesco', 'madre');
    }

    public function test_el_carne_del_alumno_lleva_a_sus_apoderados_con_su_parentesco(): void
    {
        $usuario = User::factory()->rol(Rol::Alumno)->create();
        $this->pepe->update(['user_id' => $usuario->id]);
        Sanctum::actingAs($usuario);

        $this->getJson('/api/v1/perfil')->assertOk()
            ->assertJsonPath('data.carne.apoderados', 'Carmen Condori (madre) - Dario Moya (padre) - Juan Moya (apoderado)')
            ->assertJsonPath('data.carne.telefono', '987654321');
    }
}
