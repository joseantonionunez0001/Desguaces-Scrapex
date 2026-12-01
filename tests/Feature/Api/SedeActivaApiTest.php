<?php

namespace Tests\Feature\Api;

use App\Models\Desguace;
use App\Support\Acceso;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

/**
 * Sede activa en la API (cabecera X-Sede) y cruce entre sedes. A y B asignadas; C ajena.
 */
class SedeActivaApiTest extends TestCase
{
    use PreparaAutorizacion, RefreshDatabase;

    private Desguace $sedeA;

    private Desguace $sedeB;

    private Desguace $sedeC;

    /** @var array<string, mixed> */
    private array $invA;

    /** @var array<string, mixed> */
    private array $invB;

    /** @var array<string, mixed> */
    private array $invC;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararRoles();

        $this->sedeA = Desguace::factory()->create();
        $this->sedeB = Desguace::factory()->create();
        $this->sedeC = Desguace::factory()->create();
        $this->invA = $this->inventarioDe($this->sedeA);
        $this->invB = $this->inventarioDe($this->sedeB);
        $this->invC = $this->inventarioDe($this->sedeC);
    }

    private function usuarioConDosSedes(): void
    {
        $usuario = $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);
        $usuario->sedesAsignadas()->attach($this->sedeB->id_desguace);
    }

    public function test_sin_cabecera_se_usa_la_sede_por_defecto(): void
    {
        $this->usuarioConDosSedes();

        $this->getJson('/api/vehiculos')->assertOk()
            ->assertJsonFragment(['matricula' => $this->invA['vehiculo']->matricula])
            ->assertJsonMissing(['matricula' => $this->invB['vehiculo']->matricula]);
    }

    public function test_la_cabecera_cambia_la_sede_activa_entre_las_asignadas(): void
    {
        $this->usuarioConDosSedes();

        $this->getJson('/api/vehiculos', [Acceso::CABECERA_SEDE => (string) $this->sedeB->id_desguace])->assertOk()
            ->assertJsonFragment(['matricula' => $this->invB['vehiculo']->matricula])
            ->assertJsonMissing(['matricula' => $this->invA['vehiculo']->matricula]);
    }

    public function test_una_sede_no_asignada_en_la_cabecera_se_rechaza(): void
    {
        $this->usuarioConDosSedes();

        foreach ([(string) $this->sedeC->id_desguace, '99999', 'abc'] as $valor) {
            $this->getJson('/api/vehiculos', [Acceso::CABECERA_SEDE => $valor])
                ->assertForbidden()
                ->assertJsonPath('success', 0)
                ->assertJsonMissing(['matricula' => $this->invC['vehiculo']->matricula]);
        }
    }

    public function test_cruce_de_sedes_en_la_api_el_usuario_de_a_no_ve_ni_modifica_b(): void
    {
        $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);
        $idB = $this->invB['vehiculo']->getKey();

        $this->getJson("/api/vehiculos/{$idB}")->assertNotFound();
        $this->putJson("/api/vehiculos/{$idB}", ['matricula' => 'HACK'])->assertNotFound();
        $this->deleteJson("/api/vehiculos/{$idB}")->assertNotFound();
        $this->getJson('/api/piezas/'.$this->invB['pieza']->getKey())->assertNotFound();

        // Pedir la sede B por cabecera sin tenerla asignada tampoco sirve.
        $this->getJson("/api/vehiculos/{$idB}", [Acceso::CABECERA_SEDE => (string) $this->sedeB->id_desguace])->assertForbidden();
    }

    public function test_el_administrador_de_desguace_no_crea_sedes_por_api_y_la_plataforma_si(): void
    {
        $datos = ['nombre' => 'Nueva', 'direccion' => 'Calle 1', 'numero_telefono' => '912345678', 'ubicación' => 'Polígono'];

        $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);
        $this->postJson('/api/desguaces', $datos)->assertForbidden();

        $this->actuarComo(RoleSeeder::PLATAFORMA);
        $this->postJson('/api/desguaces', $datos)->assertCreated();
    }

    public function test_asignacion_de_sedes_por_api_solo_dentro_de_las_propias(): void
    {
        $this->usuarioConDosSedes();
        $gerente = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);

        $this->putJson("/api/usuarios/{$gerente->id}/sedes", ['sedes' => [$this->sedeA->id_desguace, $this->sedeC->id_desguace]])
            ->assertStatus(422);
        $this->assertFalse($gerente->perteneceASede($this->sedeC->id_desguace));

        $this->putJson("/api/usuarios/{$gerente->id}/sedes", ['sedes' => [$this->sedeA->id_desguace, $this->sedeB->id_desguace]])
            ->assertOk();
        $this->assertTrue($gerente->perteneceASede($this->sedeB->id_desguace));
    }
}
