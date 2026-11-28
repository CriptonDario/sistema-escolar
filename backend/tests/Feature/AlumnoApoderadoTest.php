<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\Grado;
use App\Models\Seccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * El padre, madre o apoderado se registra desde la ficha del alumno, y en la
 * app solo ve a los hijos que el colegio le vinculó.
 */
class AlumnoApoderadoTest extends TestCase
{
    use RefreshDatabase;

    private Seccion $aula;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->aula = Seccion::factory()->for(Grado::factory()->create(['nombre' => '2do Secundaria']))->create(['nombre' => 'A']);
        $this->actingAs(User::factory()->rol(Rol::Admin)->create());
    }

    /** @param  array<string, mixed>  $extra */
    private function alumno(array $extra = []): array
    {
        return $extra + ['codigo' => 'ALU0002', 'nombres' => 'Pepe', 'apellidos' => 'Moya Condori', 'seccion_id' => $this->aula->id];
    }

    public function test_al_registrar_al_alumno_se_crean_las_cuentas_de_sus_padres(): void
    {
        $this->post('/alumnos', $this->alumno(['apoderados' => [
            ['nombres' => 'Carmen Condori', 'telefono' => '+51 987-654-321', 'parentesco' => 'madre'],
            ['nombres' => 'Dario Moya', 'telefono' => '920278687', 'parentesco' => 'padre'],
        ]]))->assertRedirect('/alumnos')->assertSessionHasNoErrors();

        $pepe = Alumno::query()->where('codigo', 'ALU0002')->sole();
        $this->assertSame(['Carmen Condori' => 'madre', 'Dario Moya' => 'padre'], $pepe->apoderados->pluck('pivot.parentesco', 'nombres')->sort()->all());

        $carmen = Apoderado::query()->where('telefono', '987654321')->sole();
        $this->assertSame('987654321', $carmen->user->usuario, 'Entra a la app con su celular.');
        $this->assertSame(Rol::Apoderado, $carmen->user->rol);
        $this->assertTrue($carmen->user->debe_cambiar_clave, 'Debe crear su propia contraseña al primer ingreso.');

        $this->get('/alumnos')->assertSee('Carmen Condori')->assertSee('987654321');
        $this->get("/alumnos/{$pepe->id}/edit")->assertOk()->assertSee('Carmen Condori')->assertSee('Madre')->assertSee('Aún no entra a la app');
    }

    public function test_las_filas_vacias_se_ignoran_y_un_alumno_sin_apoderado_se_marca_en_la_lista(): void
    {
        $this->post('/alumnos', $this->alumno(['apoderados' => [
            ['nombres' => null, 'telefono' => null, 'parentesco' => 'madre'],
            ['nombres' => null, 'telefono' => null, 'parentesco' => 'padre'],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(0, Apoderado::query()->count());
        $this->get('/alumnos')->assertSee('Sin apoderado');
    }

    public function test_un_hermano_con_el_mismo_celular_se_agrega_a_la_misma_cuenta(): void
    {
        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen Condori', 'telefono' => '987654321', 'parentesco' => 'madre']]]));
        $this->post('/alumnos', $this->alumno(['codigo' => 'ALU0003', 'nombres' => 'Lucía', 'apoderados' => [
            ['nombres' => 'Carmen C.', 'telefono' => '987 654 321', 'parentesco' => 'madre'],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(1, Apoderado::query()->count());
        $carmen = Apoderado::query()->sole();
        $this->assertSame('Carmen Condori', $carmen->nombres, 'El nombre ya registrado no se pisa.');
        $this->assertSame(['ALU0002', 'ALU0003'], $carmen->hijos->pluck('codigo')->sort()->values()->all());
    }

    public function test_al_editar_se_agrega_otro_apoderado_o_se_desvincula(): void
    {
        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen Condori', 'telefono' => '987654321', 'parentesco' => 'madre']]]));
        $pepe = Alumno::query()->sole();
        $carmen = Apoderado::query()->sole();

        $this->get("/alumnos/{$pepe->id}/edit")->assertSee('Desvincular')->assertSee('Para agregar otro, llena la fila.');

        $this->put("/alumnos/{$pepe->id}", $this->alumno([
            'activo' => '1',
            'quitar_apoderados' => [$carmen->id],
            'apoderados' => [['nombres' => 'Dario Moya', 'telefono' => '920278687', 'parentesco' => 'padre']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['Dario Moya'], $pepe->apoderados()->pluck('nombres')->all());
        $this->assertTrue(Apoderado::query()->whereKey($carmen->id)->exists(), 'Desvincular no borra la cuenta del apoderado.');
    }

    public function test_valida_nombre_celular_y_que_el_celular_no_sea_de_otra_cuenta(): void
    {
        User::factory()->rol(Rol::Personal)->create(['usuario' => '955555555']);

        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => null, 'telefono' => '987654321', 'parentesco' => 'madre']]]))
            ->assertSessionHasErrors(['apoderados.0.nombres' => 'Escribe el nombre del padre, madre o apoderado.']);

        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen', 'telefono' => '12', 'parentesco' => 'madre']]]))
            ->assertSessionHasErrors('apoderados.0.telefono');

        // Con nombre pero sin celular (o sin ningún número) no se guarda en silencio.
        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen', 'telefono' => null, 'parentesco' => 'madre']]]))
            ->assertSessionHasErrors(['apoderados.0.telefono' => 'Falta el celular del padre, madre o apoderado: es su usuario en la app.']);
        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen', 'telefono' => 'sin cel', 'parentesco' => 'madre']]]))
            ->assertSessionHasErrors('apoderados.0.telefono');

        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen', 'telefono' => '955555555', 'parentesco' => 'madre']]]))
            ->assertSessionHasErrors(['apoderados.0.telefono' => 'El celular 955555555 ya es el usuario de otra cuenta que no es de apoderado.']);

        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen', 'telefono' => '987654321', 'parentesco' => 'tia']]]))
            ->assertSessionHasErrors('apoderados.0.parentesco');

        $this->assertSame(0, Alumno::query()->count());
    }

    public function test_en_la_app_cada_padre_ve_solo_a_sus_hijos(): void
    {
        $this->post('/alumnos', $this->alumno(['apoderados' => [['nombres' => 'Carmen Condori', 'telefono' => '987654321', 'parentesco' => 'madre']]]));
        $this->post('/alumnos', $this->alumno(['codigo' => 'OTRO-1', 'nombres' => 'Hijo', 'apellidos' => 'De Otra Familia', 'apoderados' => [
            ['nombres' => 'Otra Familia', 'telefono' => '911111111', 'parentesco' => 'padre'],
        ]]));
        $pepe = Alumno::query()->where('codigo', 'ALU0002')->sole();
        $ajeno = Alumno::query()->where('codigo', 'OTRO-1')->sole();

        $carmen = Apoderado::query()->where('telefono', '987654321')->sole()->user;
        $carmen->update(['debe_cambiar_clave' => false]);
        Sanctum::actingAs($carmen);

        $this->getJson('/api/v1/hijos')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pepe->id);

        $this->getJson("/api/v1/hijos/{$pepe->id}/asistencia")->assertOk();
        $this->getJson("/api/v1/hijos/{$ajeno->id}/asistencia")->assertForbidden();
        $this->getJson("/api/v1/hijos/{$ajeno->id}/notas")->assertForbidden();
    }
}
