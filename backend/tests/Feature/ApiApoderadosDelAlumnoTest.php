<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La API identifica al padre, la madre o el apoderado de cada alumno por su
 * parentesco, y a cada apoderado por su celular.
 */
class ApiApoderadosDelAlumnoTest extends TestCase
{
    use RefreshDatabase;

    private Alumno $pepe;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->pepe = Alumno::factory()->create(['codigo' => 'ALU0002', 'nombres' => 'Pepe', 'apellidos' => 'Moya']);
        Sanctum::actingAs(User::factory()->rol(Rol::Admin)->create());
    }

    private function vincular(string $nombres, string $telefono, string $parentesco, ?Alumno $alumno = null): TestResponse
    {
        $alumno ??= $this->pepe;

        return $this->postJson("/api/v1/admin/alumnos/{$alumno->id}/apoderados", compact('nombres', 'telefono', 'parentesco'));
    }

    public function test_vincula_a_la_madre_y_al_padre_y_los_identifica_por_parentesco(): void
    {
        $this->vincular('Carmen Condori', '+51 987 654 321', 'madre')
            ->assertCreated()
            ->assertJsonPath('data.nombres', 'Carmen Condori')
            ->assertJsonPath('data.telefono', '987654321')
            ->assertJsonPath('data.parentesco', 'madre')
            ->assertJsonPath('data.parentesco_etiqueta', 'Madre')
            ->assertJsonPath('data.usa_la_app', false)
            ->assertJsonPath('cuenta_nueva', true);
        $this->vincular('Dario Moya', '920278687', 'padre')->assertCreated();

        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados")->assertOk()
            ->assertJsonPath('alumno.codigo', 'ALU0002')
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['nombres' => 'Carmen Condori', 'parentesco' => 'madre'])
            ->assertJsonFragment(['nombres' => 'Dario Moya', 'parentesco' => 'padre']);

        // Solo la madre.
        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados?parentesco=madre")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombres', 'Carmen Condori');

        // La ficha del alumno en la API también los trae.
        $this->getJson("/api/v1/admin/alumnos/{$this->pepe->id}")->assertOk()
            ->assertJsonFragment(['nombres' => 'Dario Moya', 'telefono' => '920278687', 'parentesco' => 'padre', 'parentesco_etiqueta' => 'Padre']);
    }

    public function test_un_celular_ya_registrado_se_reutiliza_para_el_hermano(): void
    {
        $lucia = Alumno::factory()->create(['codigo' => 'ALU0003']);
        $this->vincular('Carmen Condori', '987654321', 'madre')->assertCreated();

        // Para el hermano basta el celular: el nombre ya está registrado.
        $this->postJson("/api/v1/admin/alumnos/{$lucia->id}/apoderados", ['telefono' => '987654321', 'parentesco' => 'madre'])
            ->assertOk()->assertJsonPath('cuenta_nueva', false);

        $this->assertSame(1, Apoderado::query()->count());

        // Identificar al padre por su celular: con sus hijos y qué es de cada uno.
        $this->getJson('/api/v1/admin/apoderados?telefono=+51%20987-654-321')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombres', 'Carmen Condori')
            ->assertJsonCount(2, 'data.0.hijos')
            ->assertJsonFragment(['codigo' => 'ALU0003', 'parentesco' => 'madre']);

        $this->getJson("/api/v1/admin/apoderados?alumno_id={$lucia->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/apoderados?telefono=999999999')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_valida_los_datos_del_vinculo(): void
    {
        User::factory()->rol(Rol::Personal)->create(['usuario' => '955555555']);

        $this->postJson("/api/v1/admin/alumnos/{$this->pepe->id}/apoderados", ['telefono' => '987654321', 'parentesco' => 'madre'])
            ->assertUnprocessable()->assertJsonValidationErrors(['nombres' => 'Ese celular aún no está registrado']);
        $this->vincular('Carmen', '12', 'madre')->assertJsonValidationErrors('telefono');
        $this->vincular('Carmen', '955555555', 'madre')->assertJsonValidationErrors(['telefono' => 'ya es el usuario de otra cuenta']);
        $this->vincular('Carmen', '987654321', 'tia')->assertJsonValidationErrors('parentesco');
        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados?parentesco=tia")->assertJsonValidationErrors('parentesco');

        $this->assertSame(0, Apoderado::query()->count());
    }

    public function test_desvincula_sin_borrar_la_cuenta(): void
    {
        $id = $this->vincular('Carmen Condori', '987654321', 'madre')->json('data.id');
        $otro = Apoderado::factory()->create();

        $this->deleteJson("/api/v1/admin/alumnos/{$this->pepe->id}/apoderados/{$otro->id}")->assertNotFound();
        $this->deleteJson("/api/v1/admin/alumnos/{$this->pepe->id}/apoderados/{$id}")->assertOk();

        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados")->assertJsonCount(0, 'data');
        $this->assertTrue(Apoderado::query()->whereKey($id)->exists());
    }

    public function test_la_puerta_consulta_pero_no_modifica_y_un_apoderado_no_ve_a_otras_familias(): void
    {
        $this->vincular('Carmen Condori', '987654321', 'madre');

        Sanctum::actingAs(User::factory()->rol(Rol::Guardia)->create());
        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados")->assertOk()->assertJsonPath('data.0.parentesco', 'madre');
        $this->vincular('Intruso', '911111111', 'padre')->assertForbidden();

        $otraFamilia = User::factory()->rol(Rol::Apoderado)->create();
        Apoderado::factory()->create(['user_id' => $otraFamilia->id]);
        Sanctum::actingAs($otraFamilia);
        $this->getJson("/api/v1/alumnos/{$this->pepe->id}/apoderados")->assertForbidden();
        $this->getJson("/api/v1/hijos/{$this->pepe->id}/asistencia")->assertForbidden();

        // La madre sí lo ve, y en su lista de hijos figura como "madre".
        $carmen = Apoderado::query()->where('telefono', '987654321')->sole()->user;
        $carmen->update(['debe_cambiar_clave' => false]);
        Sanctum::actingAs($carmen);
        $this->getJson('/api/v1/hijos')->assertOk()
            ->assertJsonPath('data.0.codigo', 'ALU0002')
            ->assertJsonPath('data.0.parentesco', 'madre');
    }
}
