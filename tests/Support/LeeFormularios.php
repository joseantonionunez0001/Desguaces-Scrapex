<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Lectura del HTML de las pantallas web en las pruebas: el valor de un campo, la opción elegida de un
 * desplegable, el texto de los avisos (role="alert") y la clave de envío del campo oculto.
 */
trait LeeFormularios
{
    /**
     * Atributo value del primer <input> con ese name, o null si la página no tiene ese campo.
     */
    protected function valorDelCampo(TestResponse $respuesta, string $nombre): ?string
    {
        $campo = $this->consultarHtml($respuesta, "//input[@name='{$nombre}']")->item(0);

        return $campo instanceof DOMElement ? $campo->getAttribute('value') : null;
    }

    /**
     * Valor de la opción marcada con selected en el <select> con ese name, o null si no hay ninguna.
     */
    protected function opcionElegida(TestResponse $respuesta, string $nombre): ?string
    {
        $opcion = $this->consultarHtml($respuesta, "//select[@name='{$nombre}']/option[@selected]")->item(0);

        return $opcion instanceof DOMElement ? $opcion->getAttribute('value') : null;
    }

    /**
     * Texto de todos los elementos con role="alert", uno por línea y con los espacios normalizados.
     */
    protected function textoDeLosAvisos(TestResponse $respuesta): string
    {
        $avisos = [];

        foreach ($this->consultarHtml($respuesta, "//*[@role='alert']") as $aviso) {
            $avisos[] = trim((string) preg_replace('/\s+/u', ' ', $aviso->textContent));
        }

        return implode("\n", $avisos);
    }

    /**
     * El campo oculto clave_envio lleva un UUID distinto de la clave rechazada. Devuelve ese UUID.
     */
    protected function assertClaveDeEnvioNueva(TestResponse $respuesta, ?string $claveRechazada): string
    {
        $clave = $this->valorDelCampo($respuesta, 'clave_envio');

        $this->assertNotNull($clave, 'El formulario no tiene el campo oculto clave_envio.');
        $this->assertTrue(Str::isUuid($clave), "El campo oculto clave_envio no lleva un UUID: «{$clave}».");
        $this->assertNotSame($claveRechazada, $clave, 'El campo oculto clave_envio conserva la clave rechazada.');

        return $clave;
    }

    /**
     * Nodos del HTML de la respuesta que cumplen la expresión XPath.
     *
     * DOMDocument lee el HTML como ISO-8859-1, así que los caracteres no ASCII se pasan antes como entidades
     * numéricas. Los avisos del analizador por las etiquetas de HTML5 (svg, main...) se descartan.
     *
     * @return DOMNodeList<\DOMNode>
     */
    private function consultarHtml(TestResponse $respuesta, string $expresion): DOMNodeList
    {
        $documento = new DOMDocument;
        $documento->loadHTML(
            mb_encode_numericentity((string) $respuesta->getContent(), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'),
            LIBXML_NOERROR | LIBXML_NOWARNING,
        );

        return (new DOMXPath($documento))->query($expresion);
    }
}
