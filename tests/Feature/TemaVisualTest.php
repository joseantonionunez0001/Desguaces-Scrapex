<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemaVisualTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_paginas_publicas_incluyen_el_selector_de_tema(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('data-tema-toggle', false)
            ->assertSee('scrapex-tema', false);
    }

    public function test_el_panel_incluye_el_selector_de_tema(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-tema-toggle', false)
            ->assertSee('scrapex-tema', false);
    }
}
