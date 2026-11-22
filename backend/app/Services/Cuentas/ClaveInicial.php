<?php

namespace App\Services\Cuentas;

/**
 * La contraseña con la que nace (o se restablece) una cuenta.
 *
 * Si COLEGIO_CLAVE_INICIAL está vacía, cada cuenta recibe una clave propia al
 * azar: así nadie puede entrar a la cuenta de otro solo con saber su usuario
 * (el teléfono del apoderado circula en los grupos del aula). Secretaría la ve
 * y la imprime mientras la persona no haya creado la suya.
 *
 * Si se configura un valor fijo, todas nacen con ese (modo antiguo; útil en
 * pruebas y demostraciones, no recomendado en producción).
 */
class ClaveInicial
{
    /** Sin letras ni números que se confunden al leerlos en papel (0/O, 1/I/L). */
    private const LETRAS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function fija(): ?string
    {
        $valor = config('colegio.clave_inicial');

        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    public static function generar(): string
    {
        return self::fija() ?? self::azar();
    }

    /** Ocho caracteres en dos grupos, por ejemplo K7M4-Q2PX. */
    public static function azar(): string
    {
        $texto = '';
        for ($i = 0; $i < 8; $i++) {
            $texto .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }

        return substr($texto, 0, 4).'-'.substr($texto, 4);
    }
}
