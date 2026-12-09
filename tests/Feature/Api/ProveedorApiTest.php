<?php

namespace Tests\Feature\Api;

use App\Models\Desguace;
use App\Models\Proveedor;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

class ProveedorApiTest extends TestCase
{
    use PreparaAutorizacion, RefreshDatabase;

    private Desguace $sedeA;

    private Desguace $sedeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararRoles();

        $this->sedeA = $this->crearSede();
        $this->sedeB = $this->crearSede();
    }

    /**
     * @return array<string, mixed>
     */
    private function datosValidos(array $sobrescribir = []): array
    {
        return array_merge([
            'nombre' => 'Recambios Norte S.L.',
            'telefono' => '912345678',
            'email' => 'ventas@norte.example.test',
            'direccion' => 'Calle Mayor 1',
            'id_desguace' => $this->sedeA->id_desguace,
        ], $sobrescribir);
    }

    // ---------- Éxito ----------

    public function test_el_gerente_crea_un_proveedor_en_su_sede(): void
    {
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->postJson('/api/proveedores', $this->datosValidos())
            ->assertStatus(201)
            ->assertJsonPath('success', 1)
            ->assertJsonPath('data.nombre', 'Recambios Norte S.L.')
            ->assertJsonPath('data.id_desguace', $this->sedeA->id_desguace);

        $this->assertDatabaseHas('proveedores', ['nombre' => 'Recambios Norte S.L.', 'id_desguace' => $this->sedeA->id_desguace]);
    }

    public function test_el_listado_y_la_ficha_solo_muestran_la_sede_propia(): void
    {
        $propio = Proveedor::factory()->create(['id_desguace' => $this->sedeA->id_desguace, 'nombre' => 'Propio']);
        $ajeno = Proveedor::factory()->create(['id_desguace' => $this->sedeB->id_desguace, 'nombre' => 'Ajeno']);
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->getJson('/api/proveedores')
            ->assertOk()
            ->assertJsonPath('success', 1)
            ->assertJsonFragment(['nombre' => 'Propio'])
            ->assertJsonMissing(['nombre' => 'Ajeno']);

        $this->getJson("/api/proveedores/{$propio->id_proveedor}")->assertOk()->assertJsonPath('data.nombre', 'Propio');
        $this->getJson("/api/proveedores/{$ajeno->id_proveedor}")->assertNotFound();
    }

    public function test_el_gerente_edita_un_proveedor_de_su_sede(): void
    {
        $proveedor = Proveedor::factory()->create(['id_desguace' => $this->sedeA->id_desguace]);
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->putJson("/api/proveedores/{$proveedor->id_proveedor}", $this->datosValidos(['nombre' => 'Nuevo nombre']))
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Nuevo nombre');
    }

    public function test_el_administrador_de_desguace_da_de_baja_un_proveedor_con_borrado_logico(): void
    {
        $proveedor = Proveedor::factory()->create(['id_desguace' => $this->sedeA->id_desguace]);
        $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);

        $this->deleteJson("/api/proveedores/{$proveedor->id_proveedor}")
            ->assertOk()
            ->assertJsonPath('success', 1);

        $this->assertSoftDeleted('proveedores', ['id_proveedor' => $proveedor->id_proveedor]);
    }

    // ---------- Validación ----------

    public function test_rechaza_datos_invalidos_con_422(): void
    {
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->postJson('/api/proveedores', $this->datosValidos(['nombre' => '', 'email' => 'no-es-correo']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nombre', 'email']);

        $this->assertDatabaseCount('proveedores', 0);
    }

    public function test_rechaza_una_sede_de_otro_desguace_al_crear(): void
    {
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->postJson('/api/proveedores', $this->datosValidos(['id_desguace' => $this->sedeB->id_desguace]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_desguace']);
    }

    // ---------- Autenticación y permisos ----------

    public function test_sin_token_responde_401(): void
    {
        $this->getJson('/api/proveedores')->assertUnauthorized();
        $this->postJson('/api/proveedores', $this->datosValidos())->assertUnauthorized();
    }

    public function test_el_operario_no_ve_ni_escribe_proveedores(): void
    {
        $proveedor = Proveedor::factory()->create(['id_desguace' => $this->sedeA->id_desguace]);
        $this->actuarComo(RoleSeeder::OPERARIO, $this->sedeA);

        $this->getJson('/api/proveedores')->assertForbidden();
        $this->postJson('/api/proveedores', $this->datosValidos())->assertForbidden();
        $this->deleteJson("/api/proveedores/{$proveedor->id_proveedor}")->assertForbidden();
    }

    public function test_el_gerente_no_puede_eliminar_proveedores(): void
    {
        $proveedor = Proveedor::factory()->create(['id_desguace' => $this->sedeA->id_desguace]);
        $this->actuarComo(RoleSeeder::GERENTE, $this->sedeA);

        $this->deleteJson("/api/proveedores/{$proveedor->id_proveedor}")->assertForbidden();
        $this->assertDatabaseHas('proveedores', ['id_proveedor' => $proveedor->id_proveedor, 'deleted_at' => null]);
    }

    public function test_la_plataforma_no_accede_al_inventario_de_proveedores(): void
    {
        $this->actuarComo(RoleSeeder::PLATAFORMA);

        $this->getJson('/api/proveedores')->assertForbidden();
    }

    public function test_una_cuenta_con_rol_de_sede_sin_desguace_queda_bloqueada(): void
    {
        Sanctum::actingAs($this->usuarioSinSede(RoleSeeder::GERENTE), ['*']);

        $this->getJson('/api/proveedores')->assertForbidden();
    }
}
