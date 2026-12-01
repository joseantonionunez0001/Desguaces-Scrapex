<?php

namespace Tests\Feature\Web;

use App\Models\Desguace;
use App\Models\User;
use App\Support\Acceso;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

/**
 * Sede activa por usuario en la web: elegir, cambiar, rechazar sedes ajenas y cruce entre sedes.
 * Sedes: A y B asignadas al usuario de prueba; C pertenece a otro equipo.
 */
class SeleccionDeSedeTest extends TestCase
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

        $this->sedeA = Desguace::factory()->create(['nombre' => 'Sede Alfa']);
        $this->sedeB = Desguace::factory()->create(['nombre' => 'Sede Beta']);
        $this->sedeC = Desguace::factory()->create(['nombre' => 'Sede Gamma']);
        $this->invA = $this->inventarioDe($this->sedeA);
        $this->invB = $this->inventarioDe($this->sedeB);
        $this->invC = $this->inventarioDe($this->sedeC);
    }

    private function conDosSedes(string $rol = RoleSeeder::ADMIN_DESGUACE): User
    {
        $usuario = $this->usuarioConRol($rol, $this->sedeA);
        $usuario->sedesAsignadas()->attach($this->sedeB->id_desguace);

        return $usuario;
    }

    public function test_con_una_sola_sede_se_elige_sola(): void
    {
        $usuario = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);

        $this->actingAs($usuario)->get(route('vehiculos.index'))
            ->assertOk()
            ->assertSee($this->invA['vehiculo']->matricula)
            ->assertDontSee($this->invB['vehiculo']->matricula);
    }

    public function test_sin_sede_activa_se_redirige_a_elegir_desguace_y_no_se_ve_nada(): void
    {
        $usuario = $this->conDosSedes();

        foreach (['dashboard', 'vehiculos.index', 'piezas.index', 'categorias.index', 'almacen.interior.index', 'movimientos.index'] as $ruta) {
            $this->actingAs($usuario)->get(route($ruta))->assertRedirect(route('sede.elegir'));
        }
    }

    public function test_la_pantalla_de_elegir_muestra_solo_las_sedes_del_usuario(): void
    {
        $usuario = $this->conDosSedes();

        $this->actingAs($usuario)->get(route('sede.elegir'))
            ->assertOk()
            ->assertSee('Elige desguace')
            ->assertSee('Sede Alfa')
            ->assertSee('Sede Beta')
            ->assertDontSee('Sede Gamma');
    }

    public function test_elegir_una_sede_asignada_la_activa_y_filtra_los_datos(): void
    {
        $usuario = $this->conDosSedes();

        $this->actingAs($usuario)->post(route('sede.seleccionar'), ['id_desguace' => $this->sedeB->id_desguace])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas(Acceso::SESION_SEDE, $this->sedeB->id_desguace);

        $this->get(route('vehiculos.index'))
            ->assertOk()
            ->assertSee($this->invB['vehiculo']->matricula)
            ->assertDontSee($this->invA['vehiculo']->matricula);

        // Cambiar de sede desde el selector.
        $this->post(route('sede.seleccionar'), ['id_desguace' => $this->sedeA->id_desguace])->assertRedirect(route('dashboard'));
        $this->get(route('vehiculos.index'))
            ->assertSee($this->invA['vehiculo']->matricula)
            ->assertDontSee($this->invB['vehiculo']->matricula);
    }

    public function test_una_sede_no_asignada_se_rechaza_en_el_servidor(): void
    {
        $usuario = $this->conDosSedes();

        $this->actingAs($usuario)->post(route('sede.seleccionar'), ['id_desguace' => $this->sedeC->id_desguace])
            ->assertForbidden();
        $this->post(route('sede.seleccionar'), ['id_desguace' => 99999])->assertForbidden();

        $this->assertNull(session(Acceso::SESION_SEDE));
    }

    public function test_una_sede_ajena_forzada_en_la_sesion_no_da_acceso(): void
    {
        $usuario = $this->conDosSedes();

        $this->actingAs($usuario)->withSession([Acceso::SESION_SEDE => $this->sedeC->id_desguace])
            ->get(route('vehiculos.index'))
            ->assertRedirect(route('sede.elegir'));

        $this->withSession([Acceso::SESION_SEDE => $this->sedeC->id_desguace])
            ->get(route('vehiculos.show', $this->invC['vehiculo']))
            ->assertRedirect(route('sede.elegir'));
    }

    public function test_una_sede_eliminada_deja_de_ser_valida(): void
    {
        $usuario = $this->conDosSedes();
        $this->sedeB->delete();

        // Solo queda A: se elige sola y B ya no se ofrece ni se acepta.
        $this->actingAs($usuario)->post(route('sede.seleccionar'), ['id_desguace' => $this->sedeB->id_desguace])->assertForbidden();
        $this->get(route('vehiculos.index'))->assertOk()->assertSee($this->invA['vehiculo']->matricula);
    }

    public function test_cruce_de_sedes_el_usuario_de_a_no_ve_ni_modifica_b(): void
    {
        $usuario = $this->usuarioConRol(RoleSeeder::ADMIN_DESGUACE, $this->sedeA);

        $this->actingAs($usuario);
        $this->get(route('vehiculos.show', $this->invB['vehiculo']))->assertNotFound();
        $this->put(route('vehiculos.update', $this->invB['vehiculo']), ['matricula' => 'HACK'])->assertNotFound();
        $this->delete(route('vehiculos.destroy', $this->invB['vehiculo']))->assertNotFound();
        $this->get(route('piezas.show', $this->invB['pieza']))->assertNotFound();

        $this->assertNotNull($this->invB['vehiculo']->fresh());
    }

    public function test_el_administrador_de_desguace_no_crea_ni_edita_sedes(): void
    {
        $admin = $this->conDosSedes();
        $this->actingAs($admin)->withSession([Acceso::SESION_SEDE => $this->sedeA->id_desguace]);

        $datos = ['nombre' => 'Nueva', 'direccion' => 'Calle 1', 'numero_telefono' => '912345678', 'ubicación' => 'Polígono'];

        $this->post(route('desguaces.store'), $datos)->assertForbidden();
        $this->put(route('desguaces.update', $this->sedeA), $datos)->assertForbidden();
        $this->delete(route('desguaces.destroy', $this->sedeA))->assertForbidden();

        $this->assertSame(3, Desguace::withoutGlobalScopes()->count());
        $this->assertSame('Sede Alfa', Desguace::withoutGlobalScopes()->find($this->sedeA->id_desguace)->nombre);
    }

    public function test_la_plataforma_si_crea_edita_y_borra_sedes(): void
    {
        $plataforma = $this->usuarioConRol(RoleSeeder::PLATAFORMA);
        $this->actingAs($plataforma);

        $datos = ['nombre' => 'Sede Nueva', 'direccion' => 'Calle 1', 'numero_telefono' => '912345678', 'ubicación' => 'Polígono'];

        $this->post(route('desguaces.store'), $datos)->assertRedirect(route('desguaces.index'));
        $nueva = Desguace::query()->where('nombre', 'Sede Nueva')->firstOrFail();

        $this->put(route('desguaces.update', $nueva), [...$datos, 'nombre' => 'Sede Renombrada'])->assertRedirect();
        $this->assertSame('Sede Renombrada', $nueva->fresh()->nombre);

        $this->delete(route('desguaces.destroy', $nueva))->assertRedirect();
        $this->assertSoftDeleted('desguaces', ['id_desguace' => $nueva->id_desguace]);
    }

    public function test_el_administrador_de_desguace_asigna_usuarios_solo_a_sus_sedes(): void
    {
        $admin = $this->conDosSedes();
        $gerente = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);

        $this->actingAs($admin)->withSession([Acceso::SESION_SEDE => $this->sedeA->id_desguace]);

        // Sede ajena: rechazada y sin cambios.
        $this->put(route('admin.usuarios.sedes.update', $gerente), ['sedes' => [$this->sedeA->id_desguace, $this->sedeC->id_desguace]])
            ->assertSessionHasErrors('sedes.1');
        $this->assertFalse($gerente->perteneceASede($this->sedeC->id_desguace));

        // Sedes propias: aceptadas.
        $this->put(route('admin.usuarios.sedes.update', $gerente), ['sedes' => [$this->sedeA->id_desguace, $this->sedeB->id_desguace]])
            ->assertRedirect(route('admin.usuarios.show', $gerente));
        $this->assertTrue($gerente->perteneceASede($this->sedeB->id_desguace));
    }

    public function test_el_administrador_de_desguace_no_da_roles_de_plataforma(): void
    {
        $admin = $this->conDosSedes();
        $gerente = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);

        $this->actingAs($admin)->withSession([Acceso::SESION_SEDE => $this->sedeA->id_desguace]);

        foreach ([RoleSeeder::PLATAFORMA, RoleSeeder::ADMIN_DESGUACE] as $rol) {
            $this->put(route('admin.usuarios.rol.update', $gerente), ['rol' => $rol])->assertSessionHasErrors('rol');
        }

        $this->assertTrue($gerente->fresh()->hasRole(RoleSeeder::GERENTE));
    }

    public function test_el_administrador_de_desguace_no_gestiona_cuentas_con_sedes_ajenas(): void
    {
        $admin = $this->conDosSedes();
        $compartido = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);
        $compartido->sedesAsignadas()->attach($this->sedeC->id_desguace);

        $this->actingAs($admin)->withSession([Acceso::SESION_SEDE => $this->sedeA->id_desguace]);

        $this->delete(route('admin.usuarios.destroy', $compartido))->assertForbidden();
        $this->assertNull($compartido->fresh()->deleted_at);
    }

    public function test_la_plataforma_asigna_cualquier_sede_y_cualquier_rol(): void
    {
        $plataforma = $this->usuarioConRol(RoleSeeder::PLATAFORMA);
        $gerente = $this->usuarioConRol(RoleSeeder::GERENTE, $this->sedeA);

        $this->actingAs($plataforma);

        $this->put(route('admin.usuarios.sedes.update', $gerente), ['sedes' => [$this->sedeB->id_desguace, $this->sedeC->id_desguace]])
            ->assertRedirect(route('admin.usuarios.show', $gerente));

        $this->assertEqualsCanonicalizing(
            [$this->sedeB->id_desguace, $this->sedeC->id_desguace],
            $gerente->sedesAsignadas()->pluck('desguaces.id_desguace')->all()
        );
        // La sede por defecto sigue dentro de las asignadas.
        $this->assertTrue($gerente->fresh()->perteneceASede((int) $gerente->fresh()->id_desguace));

        $this->put(route('admin.usuarios.rol.update', $gerente), ['rol' => RoleSeeder::ADMIN_DESGUACE])->assertRedirect();
        $this->assertTrue($gerente->fresh()->hasRole(RoleSeeder::ADMIN_DESGUACE));
    }

    public function test_el_login_no_arrastra_la_sede_de_una_sesion_anterior(): void
    {
        $usuario = $this->conDosSedes();
        $usuario->forceFill(['password' => 'Clave-Segura-1'])->save();

        $this->withSession([Acceso::SESION_SEDE => $this->sedeB->id_desguace])
            ->post('/login', ['email' => $usuario->email, 'password' => 'Clave-Segura-1'])
            ->assertRedirect(route('dashboard'));

        $this->assertNull(session(Acceso::SESION_SEDE));
        $this->get(route('dashboard'))->assertRedirect(route('sede.elegir'));
    }
}
