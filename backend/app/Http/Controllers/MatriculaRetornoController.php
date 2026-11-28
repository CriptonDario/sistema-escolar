<?php

namespace App\Http\Controllers;

use App\Models\CobroEnLinea;
use App\Models\SolicitudMatricula;
use App\Services\Pagos\ConfirmadorDePagos;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Adonde la pasarela devuelve al apoderado después de pagar una matrícula o
 * pensiones. Es una página pública (también se llega desde el navegador del
 * celular, sin sesión web): por eso no muestra datos del alumno y no confía en
 * lo que trae la dirección, solo toma el número de pago y lo consulta a la pasarela.
 */
class MatriculaRetornoController extends Controller
{
    public function __invoke(Request $request, ConfirmadorDePagos $confirmador): View
    {
        $idPago = (string) ($request->query('payment_id') ?? $request->query('collection_id') ?? '');

        if ($idPago !== '') {
            $confirmador->procesar($idPago);
        }

        // Qué se confirmó con ese pago, según lo que quedó guardado (no según la dirección).
        $pension = $idPago !== '' && CobroEnLinea::query()->where(['pago_externo_id' => $idPago, 'estado' => CobroEnLinea::PAGADO])->exists();
        $matricula = $idPago !== '' && SolicitudMatricula::query()->where(['pago_externo_id' => $idPago, 'estado' => SolicitudMatricula::MATRICULADO])->exists();

        return view('matricula.retorno', [
            'confirmada' => $pension || $matricula,
            'esPension' => $pension,
        ]);
    }
}
