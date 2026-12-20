<?php

namespace Tests\Feature\Api;

use App\Models\Desguace;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

/**
 * Un administrador de desguace (sede A) no puede ver ni modificar cuentas de otra sede
 * ni cuentas sin sede. Las pruebas comprueban la base de datos tras cada intento rechazado.
 */
class AccesoUsuariosApiTest extends TestCase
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
        $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);
    }

    public function test_el_administrador_de_sede_a_no_ve_ni_modifica_un_gerente_de_sede_b(): void
    {
        $gerenteB = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeB);

        $this->getJson("/api/usuarios/{$gerenteB->id}")->assertNotFound();
        $this->putJson("/api/usuarios/{$gerenteB->id}", ['name' => 'Hackeado'])->assertNotFound();
        $this->putJson("/api/usuarios/{$gerenteB->id}/rol", ['rol' => RoleSeeder::OPERARIO])->assertNotFound();
        $this->deleteJson("/api/usuarios/{$gerenteB->id}/roles/".RoleSeeder::GERENTE)->assertNotFound();
        $this->deleteJson("/api/usuarios/{$gerenteB->id}")->assertNotFound();

        $gerenteB->refresh();
        $this->assertNotSame('Hackeado', $gerenteB->name);
        $this->assertTrue($gerenteB->hasRole(RoleSeeder::GERENTE));
        $this->assertFalse($gerenteB->hasRole(RoleSeeder::OPERARIO));
        $this->assertNull($gerenteB->deleted_at);
        $this->assertSame($this->sedeB->id_desguace, $gerenteB->id_desguace);
    }

    public function test_el_administrador_de_sede_a_no_ve_ni_modifica_una_cuenta_sin_sede(): void
    {
        $sinSede = User::factory()->create(['id_desguace' => null, 'name' => 'Sin Sede']);

        $this->getJson("/api/usuarios/{$sinSede->id}")->assertNotFound();
        $this->putJson("/api/usuarios/{$sinSede->id}", ['name' => 'Hackeado'])->assertNotFound();
        $this->putJson("/api/usuarios/{$sinSede->id}/rol", ['rol' => RoleSeeder::GERENTE])->assertNotFound();
        $this->deleteJson("/api/usuarios/{$sinSede->id}/roles/".RoleSeeder::GERENTE)->assertNotFound();
        $this->deleteJson("/api/usuarios/{$sinSede->id}")->assertNotFound();

        $sinSede->refresh();
        $this->assertSame('Sin Sede', $sinSede->name);
        $this->assertCount(0, $sinSede->getRoleNames());
        $this->assertNull($sinSede->deleted_at);
    }

    public function test_el_administrador_de_sede_a_consulta_una_cuenta_de_su_sede(): void
    {
        $operarioA = $this->usuarioConRol(RoleSeeder::OPERARIO, $this->sedeA);

        // Control positivo: el 404 de las pruebas anteriores no es un fallo general de la ruta.
        $this->getJson("/api/usuarios/{$operarioA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $operarioA->id)
            ->assertJsonPath('data.id_desguace', $this->sedeA->id_desguace);
    }
}
