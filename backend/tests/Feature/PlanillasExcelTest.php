<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Enums\TipoPersonal;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\Grado;
use App\Models\Personal;
use App\Models\Seccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PlanillasExcelTest extends TestCase
{
    use RefreshDatabase;

    private Seccion $primeroA;

    private Seccion $segundoB;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $primero = Grado::factory()->create(['nivel' => 'primaria', 'nombre' => '1ro Primaria', 'orden' => 1]);
        $segundo = Grado::factory()->create(['nivel' => 'primaria', 'nombre' => '2do Primaria', 'orden' => 2]);
        $this->primeroA = Seccion::factory()->for($primero)->create(['nombre' => 'A']);
        $this->segundoB = Seccion::factory()->for($segundo)->create(['nombre' => 'B']);

        $this->actingAs(User::factory()->rol(Rol::Admin)->create());
    }

    /**
     * Un .xlsx como el que llenaría el colegio.
     *
     * @param  list<list<mixed>>  $filas  la primera son los títulos
     */
    private function archivo(array $filas, string $extension = 'xlsx'): UploadedFile
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();

        foreach ($filas as $f => $fila) {
            foreach ($fila as $c => $valor) {
                if (is_string($valor)) {
                    $hoja->setCellValueExplicit([$c + 1, $f + 1], $valor, DataType::TYPE_STRING);
                } else {
                    $hoja->setCellValue([$c + 1, $f + 1], $valor);
                }
            }
        }

        $ruta = tempnam(sys_get_temp_dir(), 'planilla');
        IOFactory::createWriter($libro, $extension === 'csv' ? 'Csv' : 'Xlsx')->save($ruta);

        return new UploadedFile($ruta, "datos.{$extension}", null, null, true);
    }

    private function libroDescargado(string $url): Spreadsheet
    {
        $respuesta = $this->get($url)->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $respuesta->headers->get('Content-Type'));

        $ruta = tempnam(sys_get_temp_dir(), 'descarga');
        file_put_contents($ruta, $respuesta->streamedContent());

        return IOFactory::load($ruta);
    }

    private const TITULOS_ALUMNOS = ['Código *', 'Apellidos *', 'Nombres *', 'DNI', 'Fecha de nacimiento', 'Aula', 'Correo'];

    private const TITULOS_APODERADO = ['Padre, madre o apoderado', 'Celular del apoderado', 'Parentesco'];

    // ── Plantilla ────────────────────────────────────────────────────────────

    public function test_la_plantilla_de_alumnos_trae_titulos_instrucciones_y_la_lista_de_aulas(): void
    {
        $libro = $this->libroDescargado('/alumnos/excel/plantilla');

        $hoja = $libro->getSheetByName('Alumnos');
        $this->assertNotNull($hoja);
        $this->assertSame([...self::TITULOS_ALUMNOS, ...self::TITULOS_APODERADO], $hoja->rangeToArray('A1:J1')[0]);
        $this->assertSame(['Padre', 'Madre', 'Apoderado'], array_column($libro->getSheetByName('Listas')->rangeToArray('B1:B3'), 0));
        $this->assertNull($hoja->getCell('A2')->getValue(), 'La plantilla viene vacía, sin filas de ejemplo.');
        $this->assertNotNull($libro->getSheetByName('Instrucciones'));
        $this->assertSame(['1ro Primaria A', '2do Primaria B'], array_column($libro->getSheetByName('Listas')->rangeToArray('A1:A2'), 0));
        $this->assertSame('list', $hoja->getCell('F2')->getDataValidation()->getType(), 'El aula se elige de un desplegable.');
    }

    public function test_la_plantilla_de_personal_trae_el_desplegable_de_tipos(): void
    {
        $libro = $this->libroDescargado('/personal/excel/plantilla');

        $this->assertSame(['Código *', 'Apellidos *', 'Nombres *', 'DNI', 'Tipo *', 'Cargo', 'Correo'], $libro->getSheetByName('Personal')->rangeToArray('A1:G1')[0]);
        $this->assertSame(['Docente', 'Administrativo', 'Apoyo'], array_column($libro->getSheetByName('Listas')->rangeToArray('A1:A3'), 0));
    }

    // ── Importar alumnos ─────────────────────────────────────────────────────

    public function test_importa_alumnos_nuevos_con_su_aula_dni_fecha_y_cuenta(): void
    {
        $archivo = $this->archivo([
            self::TITULOS_ALUMNOS,
            ['ALU-001', 'Quispe Mamani', 'Rosa', '02536551', '15/03/2018', '1ro primaria a', 'Rosa.Quispe@Colegio.pe'],
            ['ALU-002', 'Torres', 'Miguel', 71115662, 43000, '2do Primaria B', null],
            [null, null, null, null, null, null, null],
            ['ALU-003', 'Lopez', 'Andrea', null, '2017-07-11', null, null],
        ]);

        $this->post('/alumnos/excel/importar', ['archivo' => $archivo])
            ->assertRedirect('/alumnos')
            ->assertSessionHas('ok', 'Importación lista: 3 alumnos nuevos y 0 actualizados.');

        $rosa = Alumno::query()->where('codigo', 'ALU-001')->sole();
        $this->assertSame('02536551', $rosa->dni, 'Se conservan los ceros a la izquierda.');
        $this->assertSame('2018-03-15', $rosa->fecha_nacimiento->toDateString());
        $this->assertSame($this->primeroA->id, $rosa->seccion_id);
        $this->assertSame('rosa.quispe@colegio.pe', $rosa->user->usuario);

        $miguel = Alumno::query()->where('codigo', 'ALU-002')->sole();
        $this->assertSame('71115662', $miguel->dni, 'Un DNI escrito como número también entra.');
        $this->assertSame('2017-09-22', $miguel->fecha_nacimiento->toDateString(), 'Una fecha de Excel (número de serie) se entiende.');
        $this->assertSame($this->segundoB->id, $miguel->seccion_id);
        $this->assertNull($miguel->user);

        $this->assertSame('2017-07-11', Alumno::query()->where('codigo', 'ALU-003')->sole()->fecha_nacimiento->toDateString());
    }

    public function test_un_codigo_existente_se_actualiza_y_las_celdas_vacias_no_borran(): void
    {
        $ana = Alumno::factory()->for($this->primeroA)->create(['codigo' => 'ALU-9', 'nombres' => 'Ana', 'apellidos' => 'Perez', 'dni' => '12345678']);

        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            self::TITULOS_ALUMNOS,
            ['alu-9', 'Pérez Ramos', 'Ana María', null, null, '2do Primaria B', null],
        ])])->assertSessionHas('ok', 'Importación lista: 0 alumnos nuevos y 1 actualizados.');

        $ana->refresh();
        $this->assertSame('Ana María', $ana->nombres);
        $this->assertSame('Pérez Ramos', $ana->apellidos);
        $this->assertSame('12345678', $ana->dni, 'El DNI vacío en el archivo no borra el guardado.');
        $this->assertSame($this->segundoB->id, $ana->seccion_id);
        $this->assertSame('ALU-9', $ana->codigo, 'El código del carné no cambia.');
        $this->assertSame(1, Alumno::query()->count());
    }

    public function test_para_cambiar_de_aula_basta_el_codigo_y_el_aula(): void
    {
        $ana = Alumno::factory()->for($this->primeroA)->create(['codigo' => 'ALU-1', 'nombres' => 'Ana', 'apellidos' => 'Perez']);
        $luis = Alumno::factory()->for($this->primeroA)->create(['codigo' => 'ALU-2', 'nombres' => 'Luis', 'apellidos' => 'Quispe']);

        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            self::TITULOS_ALUMNOS,
            ['ALU-1', null, null, null, null, '2do Primaria B', null],
            ['ALU-2', null, null, null, null, '2do Primaria B', null],
        ])])->assertSessionHas('ok', 'Importación lista: 0 alumnos nuevos y 2 actualizados.');

        $this->assertSame([$this->segundoB->id, 'Ana', 'Perez'], [$ana->refresh()->seccion_id, $ana->nombres, $ana->apellidos]);
        $this->assertSame([$this->segundoB->id, 'Luis', 'Quispe'], [$luis->refresh()->seccion_id, $luis->nombres, $luis->apellidos]);

        // Un alumno nuevo sí necesita sus nombres y apellidos.
        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            self::TITULOS_ALUMNOS,
            ['ALU-3', null, null, null, null, '2do Primaria B', null],
        ])])->assertSessionHasErrors();
        $this->assertSame(2, Alumno::query()->count());
    }

    public function test_si_una_fila_tiene_errores_no_se_importa_nada_y_se_dice_que_corregir(): void
    {
        Alumno::factory()->create(['codigo' => 'YA-EXISTE']);
        User::factory()->create(['usuario' => 'ocupado@colegio.pe']);

        $respuesta = $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            self::TITULOS_ALUMNOS,
            ['ALU-1', 'Bien', 'Escrito', null, null, '1ro Primaria A', null],
            ['ALU-2', 'Sin', 'Aula', null, null, '9no Primaria Z', null],
            ['ALU-1', 'Codigo', 'Repetido', null, null, null, null],
            ['ALU 4', null, 'SinApellido', null, '31/02/2015', null, 'ocupado@colegio.pe'],
        ])]);

        $respuesta->assertSessionHasErrors('archivo');
        $errores = session('errors')->get('archivo');
        $this->assertStringContainsString('No se importó nada: corrige 3 filas', $errores[0]);
        $this->assertStringContainsString('Fila 3: El aula «9no Primaria Z» no existe', $errores[1]);
        $this->assertStringContainsString('Fila 4: El código ALU-1 ya está en la fila 2.', $errores[2]);
        $this->assertStringStartsWith('Fila 5:', $errores[3]);
        $this->assertStringContainsString('letras, números y guiones', $errores[3]);
        $this->assertStringContainsString('Ese correo ya lo usa otra cuenta.', $errores[3]);

        $this->assertSame(1, Alumno::query()->count(), 'Ni siquiera la fila correcta se guardó.');
    }

    public function test_rechaza_un_archivo_sin_las_columnas_de_la_plantilla_o_que_no_es_excel(): void
    {
        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([['Nombre', 'Edad'], ['Ana', 7]])])
            ->assertSessionHasErrors(['archivo' => 'Al archivo le falta la columna: Código, Apellidos, Nombres. Usa la plantilla que se descarga aquí mismo.']);

        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([self::TITULOS_ALUMNOS])])
            ->assertSessionHasErrors(['archivo' => 'El archivo no tiene filas con datos.']);

        $this->post('/alumnos/excel/importar', ['archivo' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('archivo');

        $this->post('/alumnos/excel/importar', ['archivo' => UploadedFile::fake()->createWithContent('roto.xlsx', 'esto no es un excel')])
            ->assertSessionHasErrors(['archivo' => 'No se pudo leer el archivo. Guárdalo como Excel (.xlsx) y vuelve a subirlo.']);

        $this->assertSame(0, Alumno::query()->count());
    }

    public function test_tambien_acepta_csv_y_columnas_en_otro_orden(): void
    {
        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            ['Nombres', 'Apellidos', 'Código', 'Columna que no es del sistema'],
            ['Luis', 'Ramos', 'ALU-50', 'se ignora'],
        ], 'csv')])->assertSessionHas('ok');

        $this->assertDatabaseHas('alumnos', ['codigo' => 'ALU-50', 'nombres' => 'Luis', 'apellidos' => 'Ramos']);
    }

    public function test_importa_al_apoderado_con_su_celular_y_junta_a_los_hermanos(): void
    {
        $titulos = [...self::TITULOS_ALUMNOS, ...self::TITULOS_APODERADO];

        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            $titulos,
            ['H-1', 'Moya', 'Pepe', null, null, null, null, 'Carmen Condori', '+51 987 654 321', 'Madre'],
            ['H-2', 'Moya', 'Lucía', null, null, null, null, 'Carmen Condori', '987654321', 'madre'],
            ['H-3', 'Rojas', 'Iván', null, null, null, null, 'Pedro Rojas', '912345678', null],
        ])])->assertSessionHas('ok', 'Importación lista: 3 alumnos nuevos y 0 actualizados.');

        $carmen = Apoderado::query()->where('telefono', '987654321')->sole();
        $this->assertSame(['H-1', 'H-2'], $carmen->hijos->pluck('codigo')->sort()->values()->all(), 'Los hermanos quedan en la misma cuenta.');
        $this->assertSame('madre', $carmen->hijos->first()->pivot->parentesco);
        $this->assertSame('987654321', $carmen->user->usuario);
        $this->assertSame('apoderado', Apoderado::query()->where('telefono', '912345678')->sole()->hijos->first()->pivot->parentesco);

        // Y se exporta con su apoderado, listo para volver a subir.
        $hoja = $this->libroDescargado('/alumnos/excel/exportar?q=Iván')->getSheetByName('Alumnos');
        $this->assertSame(['Pedro Rojas', '912345678', 'Apoderado'], $hoja->rangeToArray('H2:J2')[0]);
    }

    public function test_el_apoderado_del_excel_necesita_nombre_celular_y_parentesco_valido(): void
    {
        User::factory()->rol(Rol::Personal)->create(['usuario' => '955555555']);

        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([
            [...self::TITULOS_ALUMNOS, ...self::TITULOS_APODERADO],
            ['X-1', 'A', 'B', null, null, null, null, 'Sin Celular', null, null],
            ['X-2', 'A', 'B', null, null, null, null, null, '987000111', null],
            ['X-3', 'A', 'B', null, null, null, null, 'Tío Juan', '987000222', 'Tío'],
            ['X-4', 'A', 'B', null, null, null, null, 'Ocupado', '955555555', null],
        ])])->assertSessionHasErrors('archivo');

        $errores = session('errors')->get('archivo');
        $this->assertStringContainsString('Fila 2: Falta el celular del apoderado.', $errores[1]);
        $this->assertStringContainsString('Fila 3: Escribe el nombre del padre, madre o apoderado.', $errores[2]);
        $this->assertStringContainsString('Fila 4: El parentesco «Tío» no es válido', $errores[3]);
        $this->assertStringContainsString('Fila 5: El celular 955555555 ya es el usuario de otra cuenta', $errores[4]);
        $this->assertSame(0, Alumno::query()->count());
        $this->assertSame(0, Apoderado::query()->count());
    }

    // ── Exportar ─────────────────────────────────────────────────────────────

    public function test_exporta_los_alumnos_y_el_archivo_se_puede_volver_a_subir(): void
    {
        $ana = Alumno::factory()->for($this->primeroA)->create([
            'codigo' => 'A1', 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'dni' => '01234567', 'fecha_nacimiento' => '2016-05-04',
        ]);
        Alumno::factory()->for($this->segundoB)->create(['codigo' => 'B1', 'nombres' => '=1+1', 'apellidos' => 'Zeta']);

        $libro = $this->libroDescargado('/alumnos/excel/exportar');
        $hoja = $libro->getSheetByName('Alumnos');

        $this->assertSame([...self::TITULOS_ALUMNOS, ...self::TITULOS_APODERADO, 'Estado'], $hoja->rangeToArray('A1:K1')[0]);
        $this->assertSame(['A1', 'Pérez', 'Ana', '01234567', '04/05/2016', '1ro Primaria A', null, null, null, null, 'Activo'], $hoja->rangeToArray('A2:K2')[0]);
        $this->assertSame(DataType::TYPE_STRING, $hoja->getCell('C3')->getDataType(), 'Un nombre que empieza con "=" no se vuelve fórmula.');

        // Solo los de un aula, como en la pantalla filtrada.
        $filtrado = $this->libroDescargado('/alumnos/excel/exportar?seccion_id='.$this->segundoB->id)->getSheetByName('Alumnos');
        $this->assertSame('B1', $filtrado->getCell('A2')->getValue());
        $this->assertNull($filtrado->getCell('A3')->getValue());

        // Se corrige en Excel y se vuelve a subir.
        $hoja->setCellValueExplicit('C2', 'Ana Lucía', DataType::TYPE_STRING);
        $ruta = tempnam(sys_get_temp_dir(), 'vuelta');
        (new Xlsx($libro))->save($ruta);

        $this->post('/alumnos/excel/importar', ['archivo' => new UploadedFile($ruta, 'alumnos.xlsx', null, null, true)])
            ->assertSessionHas('ok', 'Importación lista: 0 alumnos nuevos y 2 actualizados.');
        $this->assertSame('Ana Lucía', $ana->refresh()->nombres);
        $this->assertSame('2016-05-04', $ana->fecha_nacimiento->toDateString());
    }

    // ── Personal ─────────────────────────────────────────────────────────────

    public function test_importa_y_exporta_docentes_y_trabajadores(): void
    {
        $titulos = ['Código *', 'Apellidos *', 'Nombres *', 'DNI', 'Tipo *', 'Cargo', 'Correo'];

        $this->post('/personal/excel/importar', ['archivo' => $this->archivo([
            $titulos,
            ['DOC-01', 'Ramos', 'Luis', '40123456', 'Docente', 'Profesor de Matemática', 'luis.ramos@colegio.pe'],
            ['ADM-01', 'Flores', 'Carmen', null, 'administrativo', 'Secretaria', null],
        ])])->assertRedirect('/personal')->assertSessionHas('ok', 'Importación lista: 2 trabajadores nuevos y 0 actualizados.');

        $luis = Personal::query()->where('codigo', 'DOC-01')->sole();
        $this->assertSame(TipoPersonal::Docente, $luis->tipo);
        $this->assertSame('luis.ramos@colegio.pe', $luis->user->usuario);
        $this->assertSame(TipoPersonal::Administrativo, Personal::query()->where('codigo', 'ADM-01')->sole()->tipo);

        // Sin tipo: al actualizar se conserva; al crear es obligatorio. Un tipo inventado no entra.
        $this->post('/personal/excel/importar', ['archivo' => $this->archivo([
            $titulos,
            ['DOC-01', 'Ramos', 'Luis Alberto', null, null, null, null],
            ['NUEVO-1', 'Sin', 'Tipo', null, null, null, null],
            ['NUEVO-2', 'Tipo', 'Raro', null, 'Director supremo', null, null],
        ])])->assertSessionHasErrors('archivo');
        $errores = session('errors')->get('archivo');
        $this->assertCount(3, $errores);
        $this->assertStringContainsString('Fila 3: Falta el tipo', $errores[1]);
        $this->assertStringContainsString('Fila 4: El tipo «Director supremo» no es válido', $errores[2]);

        $hoja = $this->libroDescargado('/personal/excel/exportar')->getSheetByName('Personal');
        $this->assertSame(['ADM-01', 'Flores', 'Carmen', null, 'Administrativo', 'Secretaria', null, 'Activo'], $hoja->rangeToArray('A2:H2')[0]);
    }

    // ── Permisos ─────────────────────────────────────────────────────────────

    public function test_solo_el_administrador_usa_el_excel(): void
    {
        $this->get('/alumnos')->assertOk()->assertSee('Descargar plantilla para llenar')->assertSee('Subir desde Excel');
        $this->get('/personal')->assertOk()->assertSee('Descargar plantilla para llenar');

        $this->actingAs(User::factory()->rol(Rol::Guardia)->create());

        $this->get('/alumnos/excel/plantilla')->assertForbidden();
        $this->get('/personal/excel/exportar')->assertForbidden();
        $this->post('/alumnos/excel/importar', ['archivo' => $this->archivo([self::TITULOS_ALUMNOS, ['X1', 'A', 'B']])])->assertForbidden();
        $this->assertSame(0, Alumno::query()->count());
    }
}
