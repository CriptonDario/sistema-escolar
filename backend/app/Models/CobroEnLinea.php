<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cobro de pensiones en la pasarela: los meses que el apoderado eligió
 * pagar, por cuánto y si la pasarela ya lo confirmó.
 *
 * @property list<int> $meses
 */
class CobroEnLinea extends Model
{
    public const PENDIENTE = 'pendiente';

    public const PAGADO = 'pagado';

    /** Las referencias de pensiones llevan este prefijo; las de matrícula, no. */
    public const PREFIJO = 'PEN-';

    protected $table = 'cobros_en_linea';

    /** Valores con los que nace el registro (los mismos que los de la tabla). */
    protected $attributes = ['estado' => self::PENDIENTE];

    protected $fillable = [
        'referencia', 'alumno_id', 'apoderado_id', 'concepto_id', 'anio', 'meses', 'monto',
        'estado', 'pasarela_id', 'pago_externo_id', 'pagado_en',
    ];

    protected function casts(): array
    {
        return [
            'meses' => 'array',
            'monto' => 'float',
            'anio' => 'integer',
            'pagado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Alumno, $this> */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }

    /** @return BelongsTo<Apoderado, $this> */
    public function apoderado(): BelongsTo
    {
        return $this->belongsTo(Apoderado::class);
    }

    /** @return BelongsTo<ConceptoPago, $this> */
    public function concepto(): BelongsTo
    {
        return $this->belongsTo(ConceptoPago::class);
    }

    public function pendiente(): bool
    {
        return $this->estado === self::PENDIENTE;
    }

    /** "marzo, abril y mayo de 2026" */
    public function detalleDeMeses(): string
    {
        $nombres = array_map(fn (int $mes) => mb_strtolower(Pago::MESES[$mes]), $this->meses);
        $ultimo = array_pop($nombres);

        return ($nombres === [] ? $ultimo : implode(', ', $nombres).' y '.$ultimo).' de '.$this->anio;
    }
}
