<?php

namespace App\Models;

use App\Enums\Parentesco;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Padre, madre o apoderado. Entra a la app con su teléfono y ve a sus hijos.
 */
class Apoderado extends Model
{
    use HasFactory;

    protected $table = 'apoderados';

    protected $fillable = ['user_id', 'nombres', 'telefono', 'correo', 'dni'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Alumno, $this> */
    public function hijos(): BelongsToMany
    {
        return $this->belongsToMany(Alumno::class, 'alumno_apoderado')->withPivot('parentesco');
    }

    /** @return HasMany<Mensaje, $this> */
    public function mensajes(): HasMany
    {
        return $this->hasMany(Mensaje::class);
    }

    /**
     * Teléfonos en los que tiene la app instalada y recibe push.
     *
     * @return HasManyThrough<Dispositivo, User, $this>
     */
    public function dispositivos(): HasManyThrough
    {
        return $this->hasManyThrough(Dispositivo::class, User::class, 'id', 'user_id', 'user_id', 'id');
    }

    /** Busca por nombre o por teléfono. */
    public function scopeBuscar(Builder $query, string $texto): Builder
    {
        $patron = '%'.addcslashes(trim($texto), '\\%_').'%';

        return $query->where(fn (Builder $q) => $q->where('nombres', 'like', $patron)->orWhere('telefono', 'like', $patron));
    }

    public function esResponsableDe(int $alumnoId): bool
    {
        return $this->hijos()->whereKey($alumnoId)->exists();
    }

    /**
     * "Madre", "Padre" o "Apoderado" respecto del alumno con el que se cargó
     * (desde $alumno->apoderados, que trae el parentesco en la tabla intermedia).
     */
    public function parentescoConElAlumno(): string
    {
        return ($this->parentesco() ?? Parentesco::Apoderado)->etiqueta();
    }

    /** El parentesco con el alumno con el que se cargó; null si no se cargó desde un alumno. */
    public function parentesco(): ?Parentesco
    {
        $vinculo = $this->relationLoaded('pivot') ? $this->getRelation('pivot') : null;

        return $vinculo instanceof Pivot ? Parentesco::tryFrom((string) $vinculo->getAttribute('parentesco')) : null;
    }

    /** Ya entró a la app y creó su propia contraseña. */
    public function usaLaApp(): bool
    {
        return $this->user !== null && ! $this->user->debe_cambiar_clave;
    }

    /**
     * ¿Se puede usar este celular para un apoderado? Sí, si está libre o si ya
     * es de un apoderado (los hermanos comparten padres). No, si es el usuario
     * de otra cuenta que no es de apoderado (un docente, el administrador).
     */
    public static function celularDisponible(string $telefono): bool
    {
        return self::query()->where('telefono', $telefono)->exists()
            || ! User::query()->where('usuario', $telefono)->exists();
    }

    /** El apoderado con ese celular, si ya está registrado. */
    public static function conCelular(string $telefono): ?self
    {
        return self::query()->where('telefono', self::normalizarTelefono($telefono))->first();
    }

    /** "+51 987-654-321" → "987654321". Quita el prefijo 51 de Perú si viene. */
    public static function normalizarTelefono(string $telefono): string
    {
        $digitos = preg_replace('/\D+/', '', $telefono);

        if (strlen($digitos) === 11 && str_starts_with($digitos, '51')) {
            $digitos = substr($digitos, 2);
        }

        return $digitos;
    }
}
