<?php

namespace App\Http\Resources;

use App\Models\Apoderado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Apoderado */
class ApoderadoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombres' => $this->nombres,
            'telefono' => $this->telefono,
            'correo' => $this->correo,
            'dni' => $this->dni,
            // Cuando se lista desde un alumno: qué es de ese alumno.
            'parentesco' => $this->whenPivotLoaded('alumno_apoderado', fn () => $this->parentesco()?->value),
            'parentesco_etiqueta' => $this->whenPivotLoaded('alumno_apoderado', fn () => $this->parentescoConElAlumno()),
            'usa_la_app' => $this->whenLoaded('user', fn () => $this->usaLaApp()),
            'activo' => $this->whenLoaded('user', fn () => (bool) $this->user?->activo),
            'debe_cambiar_clave' => $this->whenLoaded('user', fn () => (bool) $this->user?->debe_cambiar_clave),
            'hijos' => AlumnoResource::collection($this->whenLoaded('hijos')),
        ];
    }
}
