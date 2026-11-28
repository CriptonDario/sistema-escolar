<?php

namespace App\Enums;

enum Parentesco: string
{
    case Padre = 'padre';
    case Madre = 'madre';
    case Apoderado = 'apoderado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Padre => 'Padre',
            self::Madre => 'Madre',
            self::Apoderado => 'Apoderado',
        };
    }

    /** La etiqueta a partir del valor guardado en la tabla intermedia. */
    public static function etiquetaDe(?string $valor): string
    {
        return (self::tryFrom((string) $valor) ?? self::Apoderado)->etiqueta();
    }
}
