<?php

namespace Tests\Feature;

use App\Support\ConsentimientoCookies;
use Tests\TestCase;

class CookiesConsentimientoTest extends TestCase
{
    public function test_el_banner_se_muestra_en_las_paginas_publicas_sin_elección(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Aceptar todas')
            ->assertSee('Rechazar todas');

        $this->get('/login')->assertSee('Aceptar todas');
    }

    public function test_aceptar_guarda_la_elección_en_una_cookie(): void
    {
        $this->from('/login')
            ->post(route('cookies.consentimiento'), ['eleccion' => ConsentimientoCookies::ACEPTADAS])
            ->assertRedirect('/login')
            ->assertCookie(ConsentimientoCookies::NOMBRE);
    }

    public function test_rechazar_guarda_la_elección_en_una_cookie(): void
    {
        $this->from('/login')
            ->post(route('cookies.consentimiento'), ['eleccion' => ConsentimientoCookies::RECHAZADAS])
            ->assertRedirect('/login')
            ->assertCookie(ConsentimientoCookies::NOMBRE);
    }

    public function test_con_una_elección_guardada_el_banner_desaparece(): void
    {
        $this->withCookie(ConsentimientoCookies::NOMBRE, ConsentimientoCookies::ACEPTADAS)
            ->get('/')
            ->assertOk()
            ->assertDontSee('Aceptar todas');

        $this->withCookie(ConsentimientoCookies::NOMBRE, ConsentimientoCookies::RECHAZADAS)
            ->get('/')
            ->assertDontSee('Rechazar todas');
    }

    public function test_un_valor_no_valido_no_guarda_nada(): void
    {
        $this->from('/')
            ->post(route('cookies.consentimiento'), ['eleccion' => 'quizas'])
            ->assertSessionHasErrors('eleccion')
            ->assertCookieMissing(ConsentimientoCookies::NOMBRE);
    }
}
