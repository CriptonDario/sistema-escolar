<?php

namespace App\Http\Controllers\Api\V1\Apoderado;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\CobroEnLinea;
use App\Models\Pago;
use App\Services\Pagos\ConfirmadorDePagos;
use App\Services\Pagos\PensionesEnLinea;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pensiones en línea desde la app: el apoderado elige los meses, paga en la
 * pasarela y la app pregunta "¿ya llegó?" hasta que se confirma.
 */
class PensionController extends Controller
{
    /** Crea el cobro y devuelve la dirección de la pasarela; la app la abre en el navegador. */
    public function pagar(Request $request, Alumno $alumno, PensionesEnLinea $pensiones): JsonResponse
    {
        $apoderado = $this->apoderado($request);
        abort_unless($apoderado->esResponsableDe($alumno->id), 403, 'No tienes acceso a ese alumno.');

        $datos = $request->validate([
            'meses' => ['required', 'array', 'min:1', 'max:12'],
            'meses.*' => ['integer', 'between:1,12'],
        ], ['meses.required' => 'Elige al menos un mes.']);

        // Siempre las pensiones del año en curso, igual que en el portal web.
        ['cobro' => $cobro, 'url' => $url] = $pensiones->iniciar($apoderado, $alumno, now()->year, $datos['meses']);

        return response()->json(['url' => $url] + $this->estado($cobro), 201);
    }

    /**
     * ¿Ya se confirmó? Si sigue pendiente, se le pregunta a la pasarela en ese
     * momento: el apoderado ve el pago confirmado segundos después de pagar.
     */
    public function consultar(Request $request, string $referencia, ConfirmadorDePagos $confirmador): JsonResponse
    {
        $cobro = CobroEnLinea::query()->where('referencia', $referencia)->first();
        abort_if($cobro === null || ! $this->apoderado($request)->esResponsableDe($cobro->alumno_id), 404, 'No se encontró ese pago.');

        if ($cobro->pendiente()) {
            $confirmador->verificar($cobro->referencia);
            $cobro->refresh();
        }

        return response()->json($this->estado($cobro));
    }

    /** @return array<string, mixed> */
    private function estado(CobroEnLinea $cobro): array
    {
        $recibos = $cobro->pendiente() ? [] : Pago::query()
            ->where(['alumno_id' => $cobro->alumno_id, 'numero_operacion' => $cobro->pago_externo_id])
            ->orderBy('mes')->get()->map(fn (Pago $pago) => $pago->numeroRecibo())->all();

        return [
            'referencia' => $cobro->referencia,
            'estado' => $cobro->estado,
            'pagado' => ! $cobro->pendiente(),
            'monto' => $cobro->monto,
            'meses' => $cobro->meses,
            'detalle' => 'Pensión de '.$cobro->detalleDeMeses(),
            'recibos' => $recibos,
        ];
    }

    private function apoderado(Request $request): Apoderado
    {
        return $request->user()->apoderado ?? abort(403, 'Tu cuenta no está vinculada a un apoderado.');
    }
}
