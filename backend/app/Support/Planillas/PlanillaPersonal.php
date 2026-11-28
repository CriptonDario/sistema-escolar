<?php

namespace App\Support\Planillas;

use App\Actions\GuardarPersonal;
use App\Enums\TipoPersonal;
use App\Http\Requests\GuardarPersonalRequest;
use App\Models\Personal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Docentes y trabajadores en Excel: plantilla, exportación e importación.
 *
 * @extends Planilla<Personal>
 */
class PlanillaPersonal extends Planilla
{
    public function __construct(private readonly GuardarPersonal $guardarPersonal) {}

    protected function titulo(): string
    {
        return 'Personal';
    }

    protected function columnas(): array
    {
        return [
            ['clave' => 'codigo', 'titulo' => 'Código', 'ancho' => 14, 'requerida' => true, 'texto' => true,
                'ayuda' => 'Lo que lleva el QR del carné. Solo letras, números y guiones. Si ya hay un trabajador con ese código, se actualizan sus datos.'],
            ['clave' => 'apellidos', 'titulo' => 'Apellidos', 'ancho' => 26, 'requerida' => true, 'ayuda' => 'Apellido paterno y materno.'],
            ['clave' => 'nombres', 'titulo' => 'Nombres', 'ancho' => 26, 'requerida' => true, 'ayuda' => 'Nombres del trabajador.'],
            ['clave' => 'dni', 'titulo' => 'DNI', 'ancho' => 12, 'requerida' => false, 'texto' => true, 'ayuda' => 'Con sus ceros a la izquierda.'],
            ['clave' => 'tipo', 'titulo' => 'Tipo', 'ancho' => 18, 'requerida' => true,
                'lista' => array_map(fn (TipoPersonal $tipo) => $tipo->etiqueta(), TipoPersonal::cases()),
                'ayuda' => 'Docente, Administrativo o Apoyo. Elige de la lista.'],
            ['clave' => 'cargo', 'titulo' => 'Cargo', 'ancho' => 26, 'requerida' => false, 'ayuda' => 'Por ejemplo: Profesor de Matemática, Secretaria, Auxiliar.'],
            ['clave' => 'correo', 'titulo' => 'Correo', 'ancho' => 30, 'requerida' => false,
                'ayuda' => 'Opcional. Con correo, tiene cuenta en la app (usuario = el correo, con la contraseña inicial). Los docentes lo necesitan para registrar notas y tareas.'],
        ];
    }

    protected function instrucciones(): array
    {
        return [
            'Escribe un docente o trabajador por fila, desde la fila 2. No cambies los títulos de la fila 1.',
            'Las columnas con * son obligatorias. Pasa el mouse sobre cada título para ver una ayuda.',
            'Si el código ya existe en el sistema, esa persona se actualiza; si no, se registra como nueva.',
            'Las celdas vacías no borran lo que ya está guardado.',
            'Antes de guardar se revisa todo el archivo: si alguna fila tiene un error, no se importa nada y se indica qué corregir en cada fila.',
            'Las aulas y cursos de cada docente se asignan después en el panel, en Asignaciones.',
        ];
    }

    /** @param  array{q?: string|null}  $filtros */
    public function exportar(array $filtros = []): Spreadsheet
    {
        $personal = Personal::query()
            ->with('user')
            ->when($filtros['q'] ?? null, fn (Builder $q, $texto) => $q->buscar($texto))
            ->orderByDesc('activo')->orderBy('apellidos')->orderBy('nombres')->orderBy('id')
            ->lazy()
            ->map(fn (Personal $persona) => [
                'codigo' => $persona->codigo,
                'apellidos' => $persona->apellidos,
                'nombres' => $persona->nombres,
                'dni' => $persona->dni,
                'tipo' => $persona->tipo->etiqueta(),
                'cargo' => $persona->cargo,
                'correo' => $persona->user?->usuario,
                'Estado' => $persona->activo ? 'Activo' : 'De baja',
            ]);

        return $this->libro($personal, ['Estado']);
    }

    protected function existentes(array $codigos): array
    {
        return Personal::query()->with('user')
            ->whereIn(DB::raw('LOWER(codigo)'), array_map(fn (string $codigo) => Str::lower($codigo), $codigos))->get()
            ->keyBy(fn (Personal $persona) => Str::lower($persona->codigo))->all();
    }

    protected function preparar(array $fila, $existente): array
    {
        $problemas = [];
        $datos = array_filter([
            'codigo' => $fila['codigo'],
            'apellidos' => $fila['apellidos'],
            'nombres' => $fila['nombres'],
            'dni' => $fila['dni'],
            'cargo' => $fila['cargo'],
            'correo' => $fila['correo'] === null ? null : Str::lower($fila['correo']),
        ], fn ($valor) => $valor !== null);

        if ($fila['tipo'] !== null) {
            $tipo = $this->tipo($fila['tipo']);

            if ($tipo === null) {
                $problemas[] = "El tipo «{$fila['tipo']}» no es válido: usa Docente, Administrativo o Apoyo.";
            } else {
                $datos['tipo'] = $tipo->value;
            }
        } elseif ($existente !== null) {
            // Al actualizar, sin tipo se conserva el que tenía.
            $datos['tipo'] = $existente->tipo->value;
        }

        return [$datos, $problemas];
    }

    protected function reglas($existente): array
    {
        return GuardarPersonalRequest::reglasDeDatos($existente);
    }

    protected function mensajes(): array
    {
        return GuardarPersonalRequest::mensajesDeDatos() + ['tipo.required' => 'Falta el tipo (Docente, Administrativo o Apoyo).'];
    }

    protected function guardar(array $datos, $existente): void
    {
        $this->guardarPersonal->ejecutar($datos, $existente);
    }

    /** Acepta la etiqueta ("Docente") o el valor ("docente"), sin importar mayúsculas ni tildes. */
    private function tipo(string $texto): ?TipoPersonal
    {
        $buscado = Planilla::normalizar($texto);

        foreach (TipoPersonal::cases() as $tipo) {
            if ($buscado === Planilla::normalizar($tipo->etiqueta()) || $buscado === $tipo->value) {
                return $tipo;
            }
        }

        return null;
    }
}
