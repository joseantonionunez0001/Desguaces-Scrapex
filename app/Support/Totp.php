<?php

namespace App\Support;

/**
 * Códigos TOTP (RFC 6238) compatibles con Google Authenticator: SHA-1, 6 dígitos, intervalos de 30 s.
 * No usa dependencias externas.
 */
final class Totp
{
    private const ALFABETO_BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const INTERVALO = 30;

    private const DIGITOS = 6;

    // Intervalos aceptados alrededor del actual, para tolerar pequeños desfases de reloj.
    private const VENTANA = 1;

    /**
     * Secreto nuevo de 160 bits, en base32 (formato que acepta Google Authenticator).
     */
    public static function generarSecreto(): string
    {
        return self::base32Codificar(random_bytes(20));
    }

    /**
     * Código de 6 dígitos para un intervalo concreto.
     */
    public static function codigo(string $secretoBase32, int $paso): string
    {
        $clave = self::base32Decodificar($secretoBase32);
        $hash = hash_hmac('sha1', pack('J', $paso), $clave, true);

        $desplazamiento = ord($hash[19]) & 0x0F;
        $binario = ((ord($hash[$desplazamiento]) & 0x7F) << 24)
            | (ord($hash[$desplazamiento + 1]) << 16)
            | (ord($hash[$desplazamiento + 2]) << 8)
            | ord($hash[$desplazamiento + 3]);

        return str_pad((string) ($binario % (10 ** self::DIGITOS)), self::DIGITOS, '0', STR_PAD_LEFT);
    }

    /**
     * Intervalo actual de 30 segundos.
     */
    public static function pasoActual(?int $instante = null): int
    {
        return intdiv($instante ?? time(), self::INTERVALO);
    }

    /**
     * Comprueba el código y devuelve el intervalo que lo validó, o null si no es válido.
     * Rechaza intervalos ya usados (menores o iguales a $ultimoPaso) para que un código no sirva dos veces.
     */
    public static function verificar(string $secretoBase32, string $codigo, ?int $ultimoPaso = null, ?int $instante = null): ?int
    {
        if (! preg_match('/^\d{'.self::DIGITOS.'}$/', $codigo)) {
            return null;
        }

        $actual = self::pasoActual($instante);

        for ($paso = $actual - self::VENTANA; $paso <= $actual + self::VENTANA; $paso++) {
            if ($ultimoPaso !== null && $paso <= $ultimoPaso) {
                continue;
            }

            if (hash_equals(self::codigo($secretoBase32, $paso), $codigo)) {
                return $paso;
            }
        }

        return null;
    }

    /**
     * Agrupa la clave en bloques de 4 caracteres para que sea fácil de copiar a mano.
     */
    public static function agrupar(string $secretoBase32): string
    {
        return implode(' ', str_split($secretoBase32, 4));
    }

    private static function base32Codificar(string $bytes): string
    {
        $bits = '';

        foreach (str_split($bytes) as $caracter) {
            $bits .= str_pad(decbin(ord($caracter)), 8, '0', STR_PAD_LEFT);
        }

        $resultado = '';

        foreach (str_split($bits, 5) as $grupo) {
            $resultado .= self::ALFABETO_BASE32[bindec(str_pad($grupo, 5, '0'))];
        }

        return $resultado;
    }

    private static function base32Decodificar(string $texto): string
    {
        $bits = '';

        foreach (str_split(strtoupper(str_replace([' ', '-'], '', $texto))) as $caracter) {
            $valor = strpos(self::ALFABETO_BASE32, $caracter);

            if ($valor === false) {
                continue;
            }

            $bits .= str_pad(decbin($valor), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}
