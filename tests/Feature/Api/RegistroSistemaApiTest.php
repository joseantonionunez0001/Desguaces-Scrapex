<?php

namespace Tests\Feature\Api;

use App\Models\Desguace;
use App\Models\RegistroSistema;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

class RegistroSistemaApiTest extends TestCase
{
    use PreparaAutorizacion, RefreshDatabase;

    private Desguace $sede;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararRoles();

        $this->sede = $this->crearSede();
    }

    public function test_el_registro_se_crea_con_la_sede_y_el_autor_del_token(): void
    {
        $administrador = $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sede);

        $this->postJson('/api/registro-sistema', ['fecha_hora' => now()->toDateTimeString()])
            ->assertStatus(201)
            ->assertJsonPath('success', 1)
            ->assertJsonPath('data.id_usuario', $administrador->id)
            ->assertJsonPath('data.id_desguace', $this->sede->id_desguace);

        $this->assertDatabaseHas('registro_sistema', [
            'id_usuario' => $administrador->id,
            'id_desguace' => $this->sede->id_desguace,
        ]);
    }

    public function test_la_fecha_del_registro_la_fija_el_servidor(): void
    {
        $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sede);
        $fechaFalsa = now()->subYear()->toDateTimeString();

        $respuesta = $this->postJson('/api/registro-sistema', ['fecha_hora' => $fechaFalsa])
            ->assertStatus(201);

        $registro = RegistroSistema::findOrFail($respuesta->json('data.id_registro'));

        $this->assertTrue(
            $registro->fecha_hora->diffInSeconds(now()) < 60,
            "La fecha guardada ({$registro->fecha_hora}) no coincide con la hora del servidor."
        );
    }

    public function test_un_operario_no_puede_crear_registros(): void
    {
        $this->actuarComo(RoleSeeder::OPERARIO, $this->sede);

        $this->postJson('/api/registro-sistema', ['fecha_hora' => now()->toDateTimeString()])
            ->assertForbidden();

        $this->assertDatabaseCount('registro_sistema', 0);
    }
}
