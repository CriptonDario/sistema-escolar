<?php

namespace App\Http\Controllers\Web;

use App\Actions\GuardarPersonal;
use App\Enums\TipoPersonal;
use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarPersonalRequest;
use App\Models\Personal;
use App\Services\Cuentas\CreadorDeCuentas;
use App\Support\Planillas\PlanillaPersonal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonalController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:60']]);

        $personal = Personal::query()
            ->with('user')
            ->when($filtros['q'] ?? null, fn ($q, $texto) => $q->buscar($texto))
            ->orderByDesc('activo')->orderBy('apellidos')->orderBy('nombres')
            ->paginate(25)->withQueryString();

        return view('personal.index', ['personal' => $personal, 'filtros' => $filtros]);
    }

    /** El carné del docente o trabajador, listo para imprimir a tamaño DNI. */
    public function carne(Personal $personal): View
    {
        return view('personal.carne', ['persona' => $personal]);
    }

    public function create(): View
    {
        return view('personal.form', ['persona' => new Personal, 'tipos' => TipoPersonal::cases()]);
    }

    public function store(GuardarPersonalRequest $request, GuardarPersonal $guardar): RedirectResponse
    {
        $persona = $guardar->ejecutar($request->validated());

        return redirect()->route('personal.index')->with('ok', "{$persona->nombreCompleto()} registrado.");
    }

    public function edit(Personal $personal): View
    {
        return view('personal.form', ['persona' => $personal->load('user'), 'tipos' => TipoPersonal::cases()]);
    }

    public function update(GuardarPersonalRequest $request, Personal $personal, GuardarPersonal $guardar): RedirectResponse
    {
        $guardar->ejecutar($request->validated() + ['activo' => $request->boolean('activo')], $personal);

        return redirect()->route('personal.index')->with('ok', 'Datos actualizados.');
    }

    public function destroy(Personal $personal, CreadorDeCuentas $cuentas): RedirectResponse
    {
        $cuentas->darDeBaja($personal);

        return back()->with('ok', "{$personal->nombreCompleto()} fue dado de baja.");
    }

    // ── Excel ────────────────────────────────────────────────────────────────

    /** La plantilla vacía, lista para llenar y volver a subir. */
    public function plantilla(PlanillaPersonal $planilla): StreamedResponse
    {
        return $planilla->descargar($planilla->plantilla(), 'plantilla-personal.xlsx');
    }

    /** La lista actual (con los filtros de la pantalla), con las columnas de la plantilla. */
    public function exportar(Request $request, PlanillaPersonal $planilla): StreamedResponse
    {
        $filtros = $request->validate(['q' => ['nullable', 'string', 'max:60']]);

        return $planilla->descargar($planilla->exportar($filtros), 'personal-'.now()->format('Y-m-d').'.xlsx');
    }

    public function importar(Request $request, PlanillaPersonal $planilla): RedirectResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv']],
            ['archivo.required' => 'Elige el archivo de Excel.', 'archivo.extensions' => 'El archivo debe ser de Excel (.xlsx, .xls) o .csv.', 'archivo.max' => 'El archivo pesa más de 5 MB.'],
        );

        $resultado = $planilla->importar($request->file('archivo'));

        return redirect()->route('personal.index')->with('ok', sprintf(
            'Importación lista: %d %s nuevos y %d actualizados.',
            $resultado['creados'], $resultado['creados'] === 1 ? 'trabajador' : 'trabajadores', $resultado['actualizados'],
        ));
    }
}
