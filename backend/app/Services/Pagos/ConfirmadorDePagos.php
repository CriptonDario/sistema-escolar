<?php

namespace App\Services\Pagos;

use App\Models\Apoderado;
use App\Models\CobroEnLinea;
use App\Models\SolicitudMatricula;
use App\Services\Matriculas\MatriculaEnLinea;
use Illuminate\Support\Facades\Cache;

/**
 * Confirma los pagos en línea, lleguen por donde lleguen:
 *
 *   - el aviso automático de la pasarela (webhook);
 *   - el apoderado que vuelve de pagar (página de retorno);
 *   - la app o el portal preguntando "¿ya llegó?" mientras el apoderado espera:
 *     se busca el pago en la pasarela por su referencia, así se confirma al
 *     instante aunque el aviso automático se demore o no llegue.
 *
 * El pago siempre se consulta a la pasarela; nunca se cree lo que trae la
 * petición. Cada referencia sabe si es de pensiones o de matrícula.
 */
class ConfirmadorDePagos
{
    /** Segundos mínimos entre dos consultas a la pasarela por la misma referencia. */
    private const PAUSA_ENTRE_CONSULTAS = 4;

    /** Al abrir pagos o matrícula: cuántos cobros recientes, de cuántas horas atrás y cada cuántos segundos. */
    private const MAXIMO_AL_ABRIR = 3;

    private const HORAS_AL_ABRIR = 6;

    private const PAUSA_AL_ABRIR = 60;

    public function __construct(
        private readonly MercadoPago $pasarela,
        private readonly MatriculaEnLinea $matricula,
        private readonly PensionesEnLinea $pensiones,
    ) {}

    /** Un número de pago de la pasarela: se consulta una vez y se aplica a lo que corresponda. */
    public function procesar(string $idPago): void
    {
        $externo = $this->pasarela->consultarPago($idPago);

        if ($externo === null || ! $externo['aprobado'] || $externo['referencia'] === '') {
            return;
        }

        if (str_starts_with($externo['referencia'], CobroEnLinea::PREFIJO)) {
            $this->pensiones->aplicarPagoExterno($idPago, $externo);
        } else {
            $this->matricula->aplicarPagoExterno($idPago, $externo);
        }
    }

    /**
     * Revisa los últimos pagos en línea que este apoderado dejó pendientes
     * (matrículas y pensiones de sus hijos). Se llama cuando abre su matrícula
     * o sus pagos: así, al volver de la pasarela, ya lo ve confirmado sin
     * esperar el aviso automático.
     *
     * Para no demorar la pantalla se revisan solo los más recientes, y cada uno
     * como mucho una vez por minuto; los demás los confirma el aviso automático.
     */
    public function verificarPendientesDe(Apoderado $apoderado): void
    {
        $hijos = $apoderado->hijos()->pluck('alumnos.id');
        $desde = now()->subHours(self::HORAS_AL_ABRIR);

        $matriculas = SolicitudMatricula::query()
            ->whereIn('alumno_id', $hijos)->where('estado', SolicitudMatricula::PENDIENTE)
            ->whereNotNull('pasarela_id')->where('updated_at', '>=', $desde)
            ->latest('updated_at')->limit(self::MAXIMO_AL_ABRIR)
            ->get(['referencia', 'updated_at as fecha']);
        $pensiones = CobroEnLinea::query()
            ->whereIn('alumno_id', $hijos)->where('estado', CobroEnLinea::PENDIENTE)
            ->whereNotNull('pasarela_id')->where('created_at', '>=', $desde)
            ->latest('created_at')->limit(self::MAXIMO_AL_ABRIR)
            ->get(['referencia', 'created_at as fecha']);

        $referencias = $matriculas->concat($pensiones)
            ->sortByDesc('fecha')
            ->pluck('referencia')->filter()->unique()
            ->take(self::MAXIMO_AL_ABRIR);

        foreach ($referencias as $referencia) {
            $this->verificar((string) $referencia, self::PAUSA_AL_ABRIR);
        }
    }

    /**
     * ¿Ya se pagó lo de esta referencia? Busca el pago en la pasarela, como
     * mucho una vez cada pocos segundos por referencia (la app pregunta seguido).
     */
    public function verificar(string $referencia, int $pausa = self::PAUSA_ENTRE_CONSULTAS): void
    {
        // Cada ritmo lleva su propia marca: la revisión al abrir (una por minuto)
        // no frena a la app que pregunta cada pocos segundos mientras espera.
        if (! Cache::add("verificar-pago:{$pausa}:{$referencia}", true, $pausa)) {
            return;
        }

        $idPago = $this->pasarela->buscarPagoAprobado($referencia);

        if ($idPago !== null) {
            $this->procesar($idPago);
        }
    }
}
