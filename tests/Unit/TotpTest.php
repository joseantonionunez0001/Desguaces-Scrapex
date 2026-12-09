<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // Secreto "12345678901234567890" en base32, el de los vectores de prueba del RFC 6238.
    private const SECRETO_RFC = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_coincide_con_los_vectores_del_rfc_6238(): void
    {
        // Instante => código de 6 dígitos (las 6 últimas cifras de los 8 del RFC).
        $vectores = [
            59 => '287082',
            1111111109 => '081804',
            1111111111 => '050471',
            1234567890 => '005924',
            2000000000 => '279037',
            20000000000 => '353130',
        ];

        foreach ($vectores as $instante => $esperado) {
            $this->assertSame($esperado, Totp::codigo(self::SECRETO_RFC, Totp::pasoActual($instante)), "instante {$instante}");
        }
    }

    public function test_acepta_un_codigo_valido_y_devuelve_su_intervalo(): void
    {
        $this->assertSame(1, Totp::verificar(self::SECRETO_RFC, '287082', null, 59));
    }

    public function test_rechaza_un_intervalo_ya_usado(): void
    {
        $this->assertNull(Totp::verificar(self::SECRETO_RFC, '287082', 1, 59));
        $this->assertNull(Totp::verificar(self::SECRETO_RFC, '287082', 2, 59));
    }

    public function test_acepta_el_intervalo_anterior_y_posterior_por_desfase_de_reloj(): void
    {
        $codigoAnterior = Totp::codigo(self::SECRETO_RFC, 0);
        $codigoSiguiente = Totp::codigo(self::SECRETO_RFC, 2);

        $this->assertSame(0, Totp::verificar(self::SECRETO_RFC, $codigoAnterior, null, 30));
        $this->assertSame(2, Totp::verificar(self::SECRETO_RFC, $codigoSiguiente, null, 30));
    }

    public function test_rechaza_codigos_fuera_de_la_ventana_o_mal_formados(): void
    {
        $lejano = Totp::codigo(self::SECRETO_RFC, 10);

        $this->assertNull(Totp::verificar(self::SECRETO_RFC, $lejano, null, 59));
        $this->assertNull(Totp::verificar(self::SECRETO_RFC, '28708', null, 59));
        $this->assertNull(Totp::verificar(self::SECRETO_RFC, 'abcdef', null, 59));
    }

    public function test_el_secreto_generado_es_base32_de_32_caracteres(): void
    {
        $secreto = Totp::generarSecreto();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secreto);
        $this->assertNotSame($secreto, Totp::generarSecreto());
    }

    public function test_agrupar_separa_la_clave_en_bloques_de_cuatro(): void
    {
        $this->assertSame('GEZD GNBV GY3T QOJQ', Totp::agrupar('GEZDGNBVGY3TQOJQ'));
    }
}
