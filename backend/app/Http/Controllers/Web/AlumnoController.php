<?php

namespace App\Http\Controllers\Web;

use App\Actions\GuardarAlumno;
use App\Enums\Parentesco;
use App\Http\Controllers\Controller;
use App\Http\Requests\FiltrarAlumnosRequest;
use App\Http\Requests\GuardarAlumnoRequest;
use App\Models\Alumno;
use App\Services\Cuentas\CreadorDeCuentas;
use App\Support\Aulas;
use App\Support\Planillas\PlanillaAlumnos;
use App\Support\ResumenDeAulas;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AlumnoController extends Controller
{
    /** Alumnos por página: un aula completa suele caber en una sola. */
    private const POR_PAGINA = 50;

    /**
     * La lista, organizada por nivel, grado y sección. La búsqueda en vivo
     * pide solo la tabla (cabecera X-Parcial) para no recargar la página.
     */
    public function index(FiltrarAlumnosRequest $request): Response
    {
        $filtros = $request->filtros();

        $alumnos = Alumno::query()
            ->filtrar($filtros)
            ->with(['seccion.grado', 'user:id,usuario', 'apoderados:id,nombres,telefono'])
            ->ordenLista($filtros)
            ->paginate(self::POR_PAGINA)->withQueryString();

        $datos = ['alumnos' => $alumnos, 'filtros' => $filtros];

        if ($request->hasHeader('X-Parcial')) {
            // La respuesta parcial va marcada: si al buscador le llega otra cosa
            // (por ejemplo, el inicio de sesión porque la sesión venció), abre
            // la página completa en vez de meterla dentro de la tabla.
            return response(view('alumnos.partials.resultados', $datos))
                ->header('Vary', 'X-Parcial')->header('X-Parcial', '1');
        }

        // La misma dirección responde la página o solo la tabla: que el navegador no las confunda.
        return response(view('alumnos.index', $datos + ['resumen' => ResumenDeAulas::calcular()]))->header('Vary', 'X-Parcial');
    }

    /** El carné del alumno, listo para imprimir a tamaño DNI. */
    public function carne(Alumno $alumno): View
    {
        return view('alumnos.carne', ['alumno' => $alumno->load(['seccion.grado', 'apoderados'])]);
    }

    public function create(): View
    {
        return $this->formulario(new Alumno);
    }

    public function store(GuardarAlumnoRequest $request, GuardarAlumno $guardar): RedirectResponse
    {
        $alumno = $guardar->ejecutar($request->validated());

        return redirect()->route('alumnos.index')->with('ok', "{$alumno->nombreCompleto()} registrado.");
    }

    public function edit(Alumno $alumno): View
    {
        return $this->formulario($alumno->load(['user', 'apoderados.user']));
    }

    public function update(GuardarAlumnoRequest $request, Alumno $alumno, GuardarAlumno $guardar): RedirectResponse
    {
        $guardar->ejecutar($request->validated() + ['activo' => $request->boolean('activo')], $alumno);

        return redirect()->route('alumnos.index')->with('ok', 'Datos actualizados.');
    }

    public function destroy(Alumno $alumno, CreadorDeCuentas $cuentas): RedirectResponse
    {
        $cuentas->darDeBaja($alumno);

        return back()->with('ok', "{$alumno->nombreCompleto()} fue dado de baja.");
    }

    /**
     * El formulario del alumno. Un alumno nuevo trae dos filas vacías para sus
     * padres (madre y padre); uno que ya tiene apoderados, una para agregar otro.
     */
    private function formulario(Alumno $alumno): View
    {
        $filas = $alumno->apoderados->isEmpty() ? [Parentesco::Madre, Parentesco::Padre] : [Parentesco::Apoderado];

        return view('alumnos.form', [
            'alumno' => $alumno,
            'aulas' => $this->aulas(),
            'parentescos' => Parentesco::cases(),
            'filasApoderado' => $filas,
        ]);
    }

    private function aulas(): Collection
    {
        return Aulas::activas();
    }

    // ── Excel ────────────────────────────────────────────────────────────────

    /** La plantilla vacía, lista para llenar y volver a subir. */
    public function plantilla(PlanillaAlumnos $planilla): StreamedResponse
    {
        return $planilla->descargar($planilla->plantilla(), 'plantilla-alumnos.xlsx');
    }

    /** La lista actual (con los filtros de la pantalla), con las columnas de la plantilla. */
    public function exportar(FiltrarAlumnosRequest $request, PlanillaAlumnos $planilla): StreamedResponse
    {
        return $planilla->descargar($planilla->exportar($request->filtros()), 'alumnos-'.now()->format('Y-m-d').'.xlsx');
    }

    public function importar(Request $request, PlanillaAlumnos $planilla): RedirectResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv']],
            ['archivo.required' => 'Elige el archivo de Excel.', 'archivo.extensions' => 'El archivo debe ser de Excel (.xlsx, .xls) o .csv.', 'archivo.max' => 'El archivo pesa más de 5 MB.'],
        );

        $resultado = $planilla->importar($request->file('archivo'));

        return redirect()->route('alumnos.index')->with('ok', sprintf(
            'Importación lista: %d %s nuevos y %d actualizados.',
            $resultado['creados'], $resultado['creados'] === 1 ? 'alumno' : 'alumnos', $resultado['actualizados'],
        ));
    }
}
