<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\Grado;
use App\Models\Seccion;
use App\Models\User;
use App\Support\ResumenDeAulas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * La lista de alumnos organizada por nivel, grado y sección, con sus filtros,
 * la búsqueda en vivo y los mismos filtros en la API y en el Excel.
 */
class ListaDeAlumnosTest extends TestCase
{
    use RefreshDatabase;

    private Seccion $primeroA;

    private Seccion $primeroB;

    private Seccion $quintoSec;

    protected function setUp(): void
    {
        parent::setUp();

        $primero = Grado::factory()->create(['nivel' => 'primaria', 'nombre' => '1ro Primaria', 'orden' => 1]);
        $quinto = Grado::factory()->create(['nivel' => 'secundaria', 'nombre' => '5to Secundaria', 'orden' => 5]);
        $this->primeroA = Seccion::factory()->for($primero)->create(['nombre' => 'A']);
        $this->primeroB = Seccion::factory()->for($primero)->create(['nombre' => 'B']);
        $this->quintoSec = Seccion::factory()->for($quinto)->create(['nombre' => 'A']);

        // 1ro A: 3 alumnos, uno sin apoderado. 1ro B: 1. 5to A: 2, ambos con apoderado.
        // Sin aula: 1. De baja: 1 (en 1ro A).
        $madre = Apoderado::factory()->create();
        foreach ([['Ana', 'Quispe', $this->primeroA, true], ['Luis', 'Ramos', $this->primeroA, true], ['Rosa', 'Flores', $this->primeroA, false],
            ['Iván', 'Torres', $this->primeroB, true], ['Sofía', 'Vargas', $this->quintoSec, true], ['Diego', 'Chávez', $this->quintoSec, true],
            ['Nuevo', 'Sinaula', null, false]] as [$nombre, $apellido, $aula, $conApoderado]) {
            $alumno = Alumno::factory()->create(['nombres' => $nombre, 'apellidos' => $apellido, 'seccion_id' => $aula?->id]);
            if ($conApoderado) {
                $madre->hijos()->attach($alumno, ['parentesco' => 'madre']);
            }
        }
        Alumno::factory()->create(['nombres' => 'Baja', 'apellidos' => 'Retirado', 'seccion_id' => $this->primeroA->id, 'activo' => false]);

        $this->actingAs(User::factory()->rol(Rol::Admin)->create());
    }

    /** @return list<string> apellidos en el orden de la lista */
    private function apellidos(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('/fw-bold text-body text-decoration-none">([^,]+),/', $html, $m);

        return $m[1];
    }

    public function test_el_resumen_cuenta_por_nivel_grado_y_seccion_en_pocas_consultas(): void
    {
        DB::enableQueryLog();
        $resumen = ResumenDeAulas::calcular();
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()), 'El resumen no crece con la cantidad de alumnos ni de aulas.');

        $this->assertSame(7, $resumen->total);
        $this->assertSame(2, $resumen->sinApoderado);
        $this->assertSame(1, $resumen->sinAula);
        $this->assertSame(1, $resumen->deBaja);

        $primaria = $resumen->niveles['primaria'];
        $this->assertSame(4, $primaria['total']);
        $this->assertSame(1, $primaria['sinApoderado']);
        $this->assertSame('1ro Primaria', $primaria['grados'][0]['grado']->nombre);
        $this->assertSame([3, 1], array_column($primaria['grados'][0]['secciones'], 'total'));
        $this->assertSame(2, $resumen->niveles['secundaria']['total']);
        $this->assertSame(0, $resumen->niveles['secundaria']['sinApoderado']);
    }

    public function test_los_alumnos_de_un_aula_desactivada_se_cuentan_y_se_listan_como_sin_aula(): void
    {
        $this->primeroB->update(['activo' => false]);

        $resumen = ResumenDeAulas::calcular();
        $this->assertSame(7, $resumen->total);
        $this->assertSame(2, $resumen->sinAula, 'Torres quedó en 1ro B, que ya no está activa.');
        $this->assertSame(3, $resumen->niveles['primaria']['total']);
        $this->assertSame($resumen->total, $resumen->sinAula + array_sum(array_column($resumen->niveles, 'total')), 'Los contadores cuadran.');

        $this->assertSame(['Sinaula', 'Torres'], $this->apellidos('/alumnos?seccion_id=ninguna'));
    }

    public function test_la_pantalla_muestra_grados_secciones_y_contadores(): void
    {
        $this->get('/alumnos')->assertOk()
            ->assertSee('Grados y secciones')
            ->assertSee('Primaria')->assertSee('Secundaria')
            ->assertSee('1ro Primaria')->assertSee('5to Secundaria')
            ->assertSee('Alumnos activos')->assertSee('Sin apoderado')->assertSee('Sin aula')->assertSee('De baja')
            ->assertSee('Todos los alumnos')
            ->assertSee('Mostrando 1–7 de');
    }

    public function test_filtra_por_nivel_aula_estado_y_sin_apoderado(): void
    {
        $this->assertSame(['Chávez', 'Flores', 'Quispe', 'Ramos', 'Sinaula', 'Torres', 'Vargas'], $this->apellidos('/alumnos'), 'Por apellidos, solo activos.');
        $this->assertSame(['Flores', 'Quispe', 'Ramos', 'Torres'], $this->apellidos('/alumnos?nivel=primaria'));
        $this->assertSame(['Flores', 'Quispe', 'Ramos'], $this->apellidos("/alumnos?seccion_id={$this->primeroA->id}"));
        $this->assertSame(['Sinaula'], $this->apellidos('/alumnos?seccion_id=ninguna'));
        $this->assertSame(['Flores', 'Sinaula'], $this->apellidos('/alumnos?sin_apoderado=1'));
        $this->assertSame(['Retirado'], $this->apellidos('/alumnos?estado=baja'));
        $this->assertSame(['Flores', 'Quispe', 'Ramos', 'Retirado'], $this->apellidos("/alumnos?seccion_id={$this->primeroA->id}&estado=todos"),
            'Con "todos", primero los activos y al final los de baja.');
        $this->assertSame(['Quispe'], $this->apellidos('/alumnos?nivel=primaria&q=quis'));

        $this->get("/alumnos?seccion_id={$this->primeroA->id}")->assertSee('<h2 class="h5 fw-bold mb-3">1ro Primaria A</h2>', false);
        $this->get('/alumnos?nivel=secundaria')->assertSee('<h2 class="h5 fw-bold mb-3">Secundaria</h2>', false);

        $this->get('/alumnos?seccion_id=abc')->assertSessionHasErrors('seccion_id');
        $this->get('/alumnos?estado=otro')->assertSessionHasErrors('estado');
    }

    public function test_la_busqueda_en_vivo_recibe_solo_la_tabla(): void
    {
        $respuesta = $this->get('/alumnos?q=ramos', ['X-Parcial' => '1'])->assertOk();

        $respuesta->assertSee('Ramos, Luis')->assertDontSee('Quispe, Ana')
            ->assertDontSee('Grados y secciones')->assertDontSee('<html', false);
        $this->assertStringContainsString('X-Parcial', (string) $respuesta->headers->get('Vary'));
        $respuesta->assertHeader('X-Parcial', '1');
        $completa = $this->get('/alumnos?q=ramos');
        $this->assertStringContainsString('<html', $completa->getContent());
        $completa->assertHeaderMissing('X-Parcial');

        // Con la sesión vencida no llega una tabla marcada: el navegador abre el inicio de sesión.
        auth()->logout();
        $this->get('/alumnos?q=ramos', ['X-Parcial' => '1'])->assertRedirect('/login')->assertHeaderMissing('X-Parcial');
    }

    public function test_la_lista_no_hace_mas_consultas_con_mas_alumnos(): void
    {
        $contar = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/alumnos')->assertOk();

            // Solo las de la lista: los ajustes del colegio quedan en caché tras la primera vez.
            return count(array_filter(DB::getQueryLog(), fn (array $consulta) => ! str_contains($consulta['query'], 'ajustes')));
        };

        $agregar = function (): void {
            $madre = Apoderado::factory()->create();
            foreach (Alumno::factory()->count(40)->create(['seccion_id' => $this->primeroB->id]) as $alumno) {
                $madre->hijos()->attach($alumno, ['parentesco' => 'madre']);
            }
        };

        $agregar();
        $con47 = $contar();
        $agregar();

        $this->assertSame($con47, $contar(), 'Sin consultas N+1: 87 alumnos cuestan lo mismo que 47.');
    }

    public function test_la_api_y_el_excel_usan_los_mismos_filtros(): void
    {
        $this->get("/alumnos/excel/exportar?seccion_id={$this->primeroA->id}&sin_apoderado=1")->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($ruta, $this->get("/alumnos/excel/exportar?seccion_id={$this->primeroA->id}&sin_apoderado=1")->streamedContent());
        $hoja = IOFactory::load($ruta)->getSheetByName('Alumnos');
        $this->assertSame('Flores', $hoja->getCell('B2')->getValue());
        $this->assertNull($hoja->getCell('B3')->getValue());

        Sanctum::actingAs(User::factory()->rol(Rol::Admin)->create());
        $this->getJson('/api/v1/admin/alumnos?nivel=secundaria')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/alumnos?sin_apoderado=1&estado=activos')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/alumnos?sin_apoderado=1')->assertOk()->assertJsonCount(3, 'data', 'Sin estado, la API incluye a los de baja.');
        // Como antes: sin filtro de estado lista a todos, y "activo" sigue funcionando.
        $this->getJson('/api/v1/admin/alumnos')->assertOk()->assertJsonCount(8, 'data');
        $this->getJson('/api/v1/admin/alumnos?activo=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.apellidos', 'Retirado');
    }

    public function test_la_app_del_administrador_recibe_el_resumen_por_grados(): void
    {
        Sanctum::actingAs(User::factory()->rol(Rol::Admin)->create());

        $this->getJson('/api/v1/admin/resumen')->assertOk()
            ->assertJsonPath('data.total', 7)
            ->assertJsonPath('data.sin_apoderado', 2)
            ->assertJsonPath('data.sin_aula', 1)
            ->assertJsonPath('data.de_baja', 1)
            ->assertJsonPath('data.niveles.0.nivel', 'primaria')
            ->assertJsonPath('data.niveles.0.etiqueta', 'Primaria')
            ->assertJsonPath('data.niveles.0.grados.0.nombre', '1ro Primaria')
            ->assertJsonPath('data.niveles.0.grados.0.secciones.0.aula', '1ro Primaria A')
            ->assertJsonPath('data.niveles.0.grados.0.secciones.0.total', 3)
            ->assertJsonPath('data.niveles.0.grados.0.secciones.0.sin_apoderado', 1)
            ->assertJsonPath('data.niveles.1.nivel', 'secundaria');

        Sanctum::actingAs(User::factory()->rol(Rol::Guardia)->create());
        $this->getJson('/api/v1/admin/resumen')->assertForbidden();
    }
}
