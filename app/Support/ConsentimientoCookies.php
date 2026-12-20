<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Elección del usuario sobre las cookies no esenciales.
 *
 * La propia cookie de consentimiento es técnica: sin ella no se podría recordar la elección.
 * Las cookies de sesión, CSRF y "recordarme" son necesarias y no dependen de esta elección.
 */
final class ConsentimientoCookies
{
    public const NOMBRE = 'consentimiento_cookies';

    public const ACEPTADAS = 'aceptadas';

    public const RECHAZADAS = 'rechazadas';

    // Seis meses, en minutos.
    public const DURACION_MINUTOS = 60 * 24 * 182;

    /**
     * Elección guardada, o null si el usuario todavía no ha decidido.
     */
    public static function estado(Request $request): ?string
    {
        $valor = $request->cookie(self::NOMBRE);

        return in_array($valor, [self::ACEPTADAS, self::RECHAZADAS], true) ? $valor : null;
    }

    /**
     * Indica si se pueden usar cookies no esenciales (analítica, preferencias, etc.).
     */
    public static function aceptadas(Request $request): bool
    {
        return self::estado($request) === self::ACEPTADAS;
    }
}
