<?php

namespace App\Models;

use App\Enums\Parentesco;
use App\Models\Concerns\RegistraAsistencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Alumno extends Model
{
    use HasFactory, RegistraAsistencia;

    protected $table = 'alumnos';

    protected $fillable = [
        'user_id', 'seccion_id', 'codigo', 'nombres', 'apellidos', 'dni', 'fecha_nacimiento', 'foto', 'activo',
    ];

    /** Valores con los que nace el registro (los mismos que los de la tabla). */
    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Seccion, $this> */
    public function seccion(): BelongsTo
    {
        return $this->belongsTo(Seccion::class);
    }

    /** @return BelongsToMany<Apoderado, $this> */
    public function apoderados(): BelongsToMany
    {
        return $this->belongsToMany(Apoderado::class, 'alumno_apoderado')->withPivot('parentesco');
    }

    /** @return HasMany<Permiso, $this> */
    public function permisos(): HasMany
    {
        return $this->hasMany(Permiso::class);
    }

    /** @return HasMany<Matricula, $this> */
    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class);
    }

    /**
     * Los filtros de las listas de alumnos (pantalla, Excel y API):
     *   q              código, nombres o apellidos
     *   nivel          inicial | primaria | secundaria
     *   seccion_id     id del aula, o "ninguna" para los que no tienen un aula activa
     *   estado         activos (por defecto) | baja | todos
     *   sin_apoderado  solo los que no tienen padre, madre ni apoderado
     *
     * @param  Builder<Alumno>  $query
     * @param  array<string, mixed>  $filtros
     * @return Builder<Alumno>
     */
    public function scopeFiltrar(Builder $query, array $filtros): Builder
    {
        $seccion = $filtros['seccion_id'] ?? null;
        $estado = $filtros['estado'] ?? 'activos';

        return $query
            ->when($filtros['q'] ?? null, fn (Builder $q, string $texto) => $q->buscar($texto))
            // "Sin aula" incluye a los que quedaron en un aula o grado desactivado.
            ->when($seccion === 'ninguna', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('seccion_id')
                ->orWhereNotIn('seccion_id', Seccion::query()->select('secciones.id')
                    ->join('grados', 'grados.id', '=', 'secciones.grado_id')
                    ->where('secciones.activo', true)->where('grados.activo', true))))
            ->when(is_numeric($seccion), fn (Builder $q) => $q->where('seccion_id', (int) $seccion))
            ->when($filtros['nivel'] ?? null, fn (Builder $q, string $nivel) => $q->whereIn('seccion_id', Seccion::query()
                ->select('secciones.id')
                ->join('grados', 'grados.id', '=', 'secciones.grado_id')
                ->where('grados.nivel', $nivel)))
            ->when($estado !== 'todos', fn (Builder $q) => $q->where('activo', $estado !== 'baja'))
            // Basta la tabla de vínculos (sin unir con apoderados): usa su clave primaria.
            ->when((bool) ($filtros['sin_apoderado'] ?? false), fn (Builder $q) => $q->whereNotExists(fn ($vinculo) => $vinculo
                ->selectRaw('1')->from('alumno_apoderado')->whereColumn('alumno_apoderado.alumno_id', 'alumnos.id')));
    }

    /**
     * Orden de las listas: por apellidos y nombres. Solo cuando se ven activos y
     * de baja juntos van primero los activos (así el índice ordena por sí solo).
     *
     * @param  Builder<Alumno>  $query
     * @param  array<string, mixed>  $filtros
     * @return Builder<Alumno>
     */
    public function scopeOrdenLista(Builder $query, array $filtros): Builder
    {
        return $query
            ->when(($filtros['estado'] ?? 'activos') === 'todos', fn (Builder $q) => $q->orderByDesc('activo'))
            ->orderBy('apellidos')->orderBy('nombres');
    }

    /**
     * Sus padres o apoderados, como los muestran la app y el carné: primero la
     * madre y el padre, luego los demás apoderados. Usa la relación ya cargada.
     *
     * @return list<array{id: int, nombres: string, telefono: string, parentesco: string, parentesco_etiqueta: string}>
     */
    public function apoderadosParaMostrar(): array
    {
        return $this->apoderados
            ->sortBy(fn (Apoderado $apoderado) => [match ($apoderado->parentesco()) {
                Parentesco::Madre => 0,
                Parentesco::Padre => 1,
                default => 2,
            }, $apoderado->nombres])
            ->map(fn (Apoderado $apoderado) => [
                'id' => $apoderado->id,
                'nombres' => $apoderado->nombres,
                'telefono' => $apoderado->telefono,
                'parentesco' => ($apoderado->parentesco() ?? Parentesco::Apoderado)->value,
                'parentesco_etiqueta' => $apoderado->parentescoConElAlumno(),
            ])
            ->values()
            ->all();
    }

    /** Para el reverso del carné: "Carmen Condori (madre) - Dario Moya (padre)". */
    public function apoderadosEnTexto(): string
    {
        return collect($this->apoderadosParaMostrar())
            ->map(fn (array $apoderado) => "{$apoderado['nombres']} ({$apoderado['parentesco']})")
            ->join(' - ');
    }

    public function nombreCompleto(): string
    {
        return trim($this->nombres.' '.$this->apellidos);
    }

    /** Aula del alumno ("2do Secundaria B"), o null si aún no tiene. */
    public function aula(): ?string
    {
        return $this->seccion?->nombreCompleto();
    }
}
