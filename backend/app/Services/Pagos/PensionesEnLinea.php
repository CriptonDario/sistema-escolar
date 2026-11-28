<?php

namespace App\Services\Pagos;

use App\Enums\MetodoPago;
use App\Enums\TipoConcepto;
use App\Enums\TipoMensaje;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\CobroEnLinea;
use App\Models\ConceptoPago;
use App\Models\Pago;
use App\Services\Mensajeria\Mensajero;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pensiones en línea: el apoderado elige uno o varios meses pendientes, paga en
 * la pasarela y, en cuanto esta confirma, queda un pago (con su recibo) por cada
 * mes y se avisa a la familia. Un mes ya pagado nunca se cobra dos veces.
 */
class PensionesEnLinea
{
    /** Mientras otro apoderado paga esos meses, no se deja empezar otro cobro por ellos. */
    private const MINUTOS_PAGO_EN_CURSO = 15;

    /** Hasta cuántas horas atrás se revisa si un cobro pendiente ya se pagó. */
    private const HORAS_PARA_REVISAR = 6;

    public function __construct(
        private readonly MercadoPago $pasarela,
        private readonly EstadoDeCuenta $estadoDeCuenta,
        private readonly Mensajero $mensajero,
    ) {}

    /** El concepto de pensión que se cobra en línea: el primero activo. */
    public function concepto(): ?ConceptoPago
    {
        return ConceptoPago::query()->where('tipo', TipoConcepto::Pension)->where('activo', true)->orderBy('id')->first();
    }

    /** Se puede pagar en línea si la pasarela está activa y hay una pensión con monto. */
    public function disponible(): bool
    {
        return $this->pasarela->disponible() && ($this->concepto()->monto ?? 0) > 0;
    }

    /**
     * Crea el cobro de esos meses y devuelve adónde enviar al apoderado.
     *
     * @param  list<int>  $meses
     * @return array{cobro: CobroEnLinea, url: string}
     */
    public function iniciar(Apoderado $apoderado, Alumno $alumno, int $anio, array $meses): array
    {
        $concepto = $this->concepto();

        if (! $this->disponible() || $concepto === null) {
            $this->rechazar('El pago en línea de pensiones no está disponible. Puedes pagar en secretaría.');
        }

        if ($anio !== (int) now()->year) {
            $this->rechazar('En línea solo se pagan las pensiones de este año.');
        }

        $meses = array_values(array_unique(array_map('intval', $meses)));
        sort($meses);

        // Si ya pagó esos meses en otro intento (y el aviso aún no llega), se
        // confirma ahora: así no se cobra dos veces.
        $enCurso = $this->cobrosEnCurso($alumno, $anio, $meses);
        foreach ($enCurso as $otro) {
            $this->confirmarSiYaSePago($otro);
        }

        $porPagar = $this->mesesPorPagar($alumno, $anio);

        if ($meses === [] || array_diff($meses, $porPagar) !== []) {
            $this->rechazar('Elige meses de pensión que estén pendientes.');
        }

        // Otro apoderado del alumno acaba de empezar a pagar esos meses.
        $deOtro = $enCurso->first(fn (CobroEnLinea $otro) => $otro->refresh()->pendiente()
            && $otro->apoderado_id !== $apoderado->id
            && $otro->created_at->gt(now()->subMinutes(self::MINUTOS_PAGO_EN_CURSO)));

        if ($deOtro !== null) {
            $this->rechazar("Otro apoderado está pagando la pensión de {$deOtro->detalleDeMeses()} en este momento. Revisa en unos minutos si ya quedó pagada.");
        }

        $cobro = CobroEnLinea::query()->create([
            'referencia' => CobroEnLinea::PREFIJO.Str::uuid(),
            'alumno_id' => $alumno->id,
            'apoderado_id' => $apoderado->id,
            'concepto_id' => $concepto->id,
            'anio' => $anio,
            'meses' => $meses,
            'monto' => round($concepto->monto * count($meses), 2),
        ]);

        $destino = $this->pasarela->crearCobro(
            $cobro->referencia,
            "Pensión {$cobro->detalleDeMeses()} — {$alumno->nombreCompleto()}",
            $cobro->monto,
        );

        if ($destino === null) {
            $cobro->delete();
            $this->rechazar('No se pudo conectar con la pasarela de pago. Inténtalo en unos minutos.');
        }

        $cobro->update(['pasarela_id' => $destino['id']]);

        return ['cobro' => $cobro, 'url' => $destino['url']];
    }

    /**
     * Meses de pensión del año que todavía no están pagados.
     *
     * @return list<int>
     */
    public function mesesPorPagar(Alumno $alumno, int $anio): array
    {
        return array_values(array_map(
            fn (array $pension) => $pension['mes'],
            array_filter($this->estadoDeCuenta->de($alumno, $anio)['pensiones'], fn (array $pension) => $pension['estado'] !== 'pagada'),
        ));
    }

    /**
     * La pasarela confirmó un pago aprobado de este cobro: se registra un pago
     * por mes y se avisa. Llamarlo varias veces con el mismo pago no duplica nada.
     *
     * @param  array{aprobado: bool, referencia: string, monto: float}  $externo
     */
    public function aplicarPagoExterno(string $idPago, array $externo): ?CobroEnLinea
    {
        return DB::transaction(function () use ($idPago, $externo) {
            $cobro = CobroEnLinea::query()->where('referencia', $externo['referencia'])->lockForUpdate()->first();

            if ($cobro === null || ! $cobro->pendiente()) {
                return $cobro;
            }

            if (! $externo['aprobado'] || $cobro->monto > $externo['monto'] + 0.001) {
                Log::warning('Pensión en línea: pago que no se puede aplicar', ['pago' => $idPago, 'cobro' => $cobro->id]);

                return $cobro;
            }

            $cobro->load(['alumno', 'concepto']);
            $porMes = round($cobro->monto / count($cobro->meses), 2);
            $recibos = [];

            foreach ($cobro->meses as $mes) {
                // Si secretaría ya lo cobró mientras tanto, no se registra dos veces.
                $yaPagado = Pago::query()->vigentes()
                    ->where(['alumno_id' => $cobro->alumno_id, 'anio' => $cobro->anio, 'mes' => $mes])
                    ->whereHas('concepto', fn ($q) => $q->where('tipo', TipoConcepto::Pension))
                    ->exists();

                if ($yaPagado) {
                    Log::warning('Pensión en línea: el mes ya estaba pagado; revisar devolución', ['cobro' => $cobro->id, 'mes' => $mes]);

                    continue;
                }

                $pago = Pago::query()->create([
                    'alumno_id' => $cobro->alumno_id,
                    'concepto_id' => $cobro->concepto_id,
                    'anio' => $cobro->anio,
                    'mes' => $mes,
                    'monto' => $porMes,
                    'fecha' => today()->toDateString(),
                    'metodo' => MetodoPago::EnLinea,
                    'numero_operacion' => $idPago,
                    'observacion' => 'Pago en línea (Mercado Pago)',
                ]);
                $recibos[] = $pago->numeroRecibo();
            }

            $cobro->update(['estado' => CobroEnLinea::PAGADO, 'pago_externo_id' => $idPago, 'pagado_en' => now()]);

            $this->mensajero->avisarApoderadosDe(
                $cobro->alumno,
                TipoMensaje::Pago,
                'Pago recibido',
                sprintf('Recibimos el pago en línea de la pensión de %s de %s por S/ %s.%s',
                    $cobro->detalleDeMeses(), $cobro->alumno->nombreCompleto(), number_format($cobro->monto, 2),
                    $recibos === [] ? '' : ' Recibo N.° '.implode(', ', $recibos).'.'),
            );

            return $cobro->refresh();
        });
    }

    /**
     * Cobros de las últimas horas que siguen pendientes y tocan alguno de esos meses.
     *
     * @param  list<int>  $meses
     * @return Collection<int, CobroEnLinea>
     */
    private function cobrosEnCurso(Alumno $alumno, int $anio, array $meses): Collection
    {
        return CobroEnLinea::query()
            ->where(['alumno_id' => $alumno->id, 'anio' => $anio, 'estado' => CobroEnLinea::PENDIENTE])
            ->whereNotNull('pasarela_id')
            ->where('created_at', '>=', now()->subHours(self::HORAS_PARA_REVISAR))
            ->latest('id')->limit(5)->get()
            ->filter(fn (CobroEnLinea $cobro) => array_intersect($cobro->meses, $meses) !== [])
            ->values();
    }

    /** Pregunta a la pasarela si ese cobro ya se pagó y, si es así, lo registra. */
    private function confirmarSiYaSePago(CobroEnLinea $cobro): void
    {
        $idPago = $this->pasarela->buscarPagoAprobado($cobro->referencia);
        $externo = $idPago === null ? null : $this->pasarela->consultarPago($idPago);

        if ($externo !== null && $externo['aprobado'] && $externo['referencia'] === $cobro->referencia) {
            $this->aplicarPagoExterno((string) $idPago, $externo);
        }
    }

    private function rechazar(string $motivo): never
    {
        throw ValidationException::withMessages(['meses' => $motivo]);
    }
}
