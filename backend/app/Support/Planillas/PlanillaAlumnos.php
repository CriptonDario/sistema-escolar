<?php

namespace App\Support\Planillas;

use App\Actions\GuardarAlumno;
use App\Enums\Parentesco;
use App\Http\Requests\GuardarAlumnoRequest;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\Seccion;
use App\Support\Aulas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Alumnos en Excel: plantilla, exportación e importación.
 *
 * @extends Planilla<Alumno>
 */
class PlanillaAlumnos extends Planilla
{
    /** @var array<string, int>|null aula normalizada => id de la sección */
    private ?array $aulas = null;

    public function __construct(private readonly GuardarAlumno $guardarAlumno) {}

    protected function titulo(): string
    {
        return 'Alumnos';
    }

    protected function columnas(): array
    {
        return [
            ['clave' => 'codigo', 'titulo' => 'Código', 'ancho' => 14, 'requerida' => true, 'texto' => true,
                'ayuda' => 'Lo que lleva el QR del carné. Solo letras, números y guiones. Si ya hay un alumno con ese código, se actualizan sus datos.'],
            ['clave' => 'apellidos', 'titulo' => 'Apellidos', 'ancho' => 26, 'requerida' => true, 'ayuda' => 'Apellido paterno y materno.'],
            ['clave' => 'nombres', 'titulo' => 'Nombres', 'ancho' => 26, 'requerida' => true, 'ayuda' => 'Nombres del alumno.'],
            ['clave' => 'dni', 'titulo' => 'DNI', 'ancho' => 12, 'requerida' => false, 'texto' => true, 'ayuda' => 'Con sus ceros a la izquierda.'],
            ['clave' => 'fecha_nacimiento', 'titulo' => 'Fecha de nacimiento', 'ancho' => 20, 'requerida' => false, 'fecha' => true,
                'ayuda' => 'Día/mes/año, por ejemplo 15/03/2012.'],
            ['clave' => 'aula', 'titulo' => 'Aula', 'ancho' => 22, 'requerida' => false, 'lista' => $this->nombresDeAulas(),
                'ayuda' => 'Elige de la lista (grado y sección). Las aulas se crean en el panel, en Grados y secciones.'],
            ['clave' => 'correo', 'titulo' => 'Correo', 'ancho' => 30, 'requerida' => false,
                'ayuda' => 'Opcional. Con correo, el alumno tiene cuenta en la app (usuario = el correo, con la contraseña inicial).'],
            ['clave' => 'apoderado', 'titulo' => 'Padre, madre o apoderado', 'ancho' => 30, 'requerida' => false,
                'ayuda' => 'Nombres y apellidos de quien verá al alumno en la app.'],
            ['clave' => 'celular', 'titulo' => 'Celular del apoderado', 'ancho' => 20, 'requerida' => false, 'texto' => true,
                'ayuda' => 'Su usuario para entrar a la app. Si ya está registrado (por un hermano), se le agrega este hijo a la misma cuenta.'],
            ['clave' => 'parentesco', 'titulo' => 'Parentesco', 'ancho' => 14, 'requerida' => false,
                'lista' => array_map(fn (Parentesco $parentesco) => $parentesco->etiqueta(), Parentesco::cases()),
                'ayuda' => 'Padre, Madre o Apoderado. Si se deja vacío: Apoderado.'],
        ];
    }

    protected function instrucciones(): array
    {
        return [
            'Escribe un alumno por fila, desde la fila 2. No cambies los títulos de la fila 1.',
            'Las columnas con * son obligatorias. Pasa el mouse sobre cada título para ver una ayuda.',
            'Si el código ya existe en el sistema, ese alumno se actualiza; si no, se registra como nuevo.',
            'Las celdas vacías no borran lo que ya está guardado.',
            'Antes de guardar se revisa todo el archivo: si alguna fila tiene un error, no se importa nada y se indica qué corregir en cada fila.',
            'La lista de aulas es la de este momento. Si creas un aula nueva, vuelve a descargar la plantilla.',
            'El padre, madre o apoderado entra a la app con su celular y solo ve a los hijos vinculados a ese celular. Para hermanos, repite el mismo celular en cada fila.',
            'Para un segundo apoderado (por ejemplo, el papá y la mamá), agrégalo desde la ficha del alumno en el panel.',
        ];
    }

    /** @param  array<string, mixed>  $filtros  los de la pantalla (ver Alumno::scopeFiltrar) */
    public function exportar(array $filtros = []): Spreadsheet
    {
        $alumnos = Alumno::query()
            ->filtrar($filtros)
            ->with(['seccion.grado', 'user', 'apoderados'])
            ->ordenLista($filtros)
            // Desempate: con nombres repetidos, cada bloque de lectura sigue el mismo orden.
            ->orderBy('id')
            ->lazy()
            ->map(fn (Alumno $alumno) => [
                'codigo' => $alumno->codigo,
                'apellidos' => $alumno->apellidos,
                'nombres' => $alumno->nombres,
                'dni' => $alumno->dni,
                'fecha_nacimiento' => $alumno->fecha_nacimiento?->format('d/m/Y'),
                'aula' => $alumno->seccion?->nombreCompleto(),
                'correo' => $alumno->user?->usuario,
                'apoderado' => $alumno->apoderados->first()?->nombres,
                'celular' => $alumno->apoderados->first()?->telefono,
                'parentesco' => $alumno->apoderados->first()?->parentescoConElAlumno(),
                'Estado' => $alumno->activo ? 'Activo' : 'De baja',
            ]);

        return $this->libro($alumnos, ['Estado']);
    }

    protected function existentes(array $codigos): array
    {
        return Alumno::query()->with('user')
            ->whereIn(DB::raw('LOWER(codigo)'), array_map(fn (string $codigo) => Str::lower($codigo), $codigos))->get()
            ->keyBy(fn (Alumno $alumno) => Str::lower($alumno->codigo))->all();
    }

    protected function preparar(array $fila, $existente): array
    {
        $problemas = [];
        $datos = array_filter([
            'codigo' => $fila['codigo'],
            'apellidos' => $fila['apellidos'],
            'nombres' => $fila['nombres'],
            'dni' => $fila['dni'],
            'fecha_nacimiento' => $fila['fecha_nacimiento'],
            'correo' => $fila['correo'] === null ? null : Str::lower($fila['correo']),
        ], fn ($valor) => $valor !== null);

        if ($fila['aula'] !== null) {
            $id = $this->aulas()[Planilla::normalizar($fila['aula'])] ?? null;

            if ($id === null) {
                $problemas[] = "El aula «{$fila['aula']}» no existe o está desactivada.";
            } else {
                $datos['seccion_id'] = $id;
            }
        }

        if ($fila['apoderado'] !== null || $fila['celular'] !== null) {
            $parentesco = $this->parentesco($fila['parentesco']);

            if ($parentesco === null) {
                $problemas[] = "El parentesco «{$fila['parentesco']}» no es válido: usa Padre, Madre o Apoderado.";
            }

            $datos['apoderados'] = [[
                'nombres' => $fila['apoderado'],
                // Sin celular no se puede crear la cuenta: la validación lo pide.
                'telefono' => $fila['celular'] === null ? null : Apoderado::normalizarTelefono($fila['celular']),
                'parentesco' => $parentesco?->value,
            ]];

            if ($fila['celular'] === null) {
                $problemas[] = 'Falta el celular del apoderado.';
            }
        }

        return [$datos, $problemas];
    }

    /** "Madre", "madre" o vacío (= Apoderado); null si no es ninguno. */
    private function parentesco(?string $texto): ?Parentesco
    {
        if ($texto === null) {
            return Parentesco::Apoderado;
        }

        foreach (Parentesco::cases() as $parentesco) {
            if (Planilla::normalizar($texto) === Planilla::normalizar($parentesco->etiqueta())) {
                return $parentesco;
            }
        }

        return null;
    }

    protected function reglas($existente): array
    {
        return GuardarAlumnoRequest::reglasDeDatos($existente);
    }

    protected function mensajes(): array
    {
        return GuardarAlumnoRequest::mensajesDeDatos();
    }

    protected function guardar(array $datos, $existente): void
    {
        $this->guardarAlumno->ejecutar($datos, $existente);
    }

    /** @return list<string> */
    private function nombresDeAulas(): array
    {
        return Aulas::activas()->map(fn (Seccion $seccion) => $seccion->nombreCompleto())->values()->all();
    }

    /** @return array<string, int> */
    private function aulas(): array
    {
        return $this->aulas ??= Aulas::activas()
            ->mapWithKeys(fn (Seccion $seccion) => [Planilla::normalizar($seccion->nombreCompleto()) => $seccion->id])
            ->all();
    }
}
