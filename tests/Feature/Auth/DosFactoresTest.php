<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DosFactoresTest extends TestCase
{
    use RefreshDatabase;

    private const CONTRASENA = 'Contrasena-Segura-1';

    public function test_el_login_no_autentica_y_pasa_al_segundo_factor(): void
    {
        $usuario = User::factory()->create(['password' => self::CONTRASENA]);

        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA])
            ->assertRedirect(route('dos-factores.create'));

        $this->assertGuest();
    }

    public function test_el_primer_acceso_muestra_la_clave_y_se_confirma_con_un_codigo(): void
    {
        $usuario = User::factory()->create(['password' => self::CONTRASENA]);
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);

        $this->get(route('dos-factores.create'))
            ->assertOk()
            ->assertSee('Configura Google Authenticator');

        $secreto = $usuario->refresh()->dos_factores_secreto;
        $this->assertNotNull($secreto);

        $this->post(route('dos-factores.store'), ['codigo' => Totp::codigo($secreto, Totp::pasoActual())])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($usuario);
        $this->assertNotNull($usuario->refresh()->dos_factores_activo_en);
    }

    public function test_el_secreto_se_guarda_cifrado(): void
    {
        $usuario = User::factory()->create(['password' => self::CONTRASENA]);
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);
        $this->get(route('dos-factores.create'));

        $secreto = $usuario->refresh()->dos_factores_secreto;
        $enBaseDeDatos = DB::table('users')->where('id', $usuario->id)->value('dos_factores_secreto');

        $this->assertNotSame($secreto, $enBaseDeDatos);
    }

    public function test_con_el_doble_factor_activo_solo_pide_el_codigo(): void
    {
        $usuario = $this->usuarioConDosFactores();
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);

        $this->get(route('dos-factores.create'))
            ->assertOk()
            ->assertSee('Introduce tu código')
            ->assertDontSee('Configura Google Authenticator');
    }

    public function test_un_codigo_correcto_abre_la_sesion(): void
    {
        $usuario = $this->usuarioConDosFactores();
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);

        $this->post(route('dos-factores.store'), ['codigo' => $this->codigoActual($usuario)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($usuario);
    }

    public function test_un_codigo_incorrecto_no_autentica(): void
    {
        $usuario = $this->usuarioConDosFactores();
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);

        $correcto = $this->codigoActual($usuario);
        $incorrecto = $correcto === '000000' ? '111111' : '000000';

        $this->post(route('dos-factores.store'), ['codigo' => $incorrecto])
            ->assertSessionHasErrors('codigo');

        $this->assertGuest();
    }

    public function test_un_codigo_ya_usado_no_sirve_para_entrar_otra_vez(): void
    {
        $usuario = $this->usuarioConDosFactores();
        $codigo = $this->codigoActual($usuario);

        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);
        $this->post(route('dos-factores.store'), ['codigo' => $codigo])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->assertGuest();

        $this->post('/login', ['email' => $usuario->email, 'password' => self::CONTRASENA]);
        $this->post(route('dos-factores.store'), ['codigo' => $codigo])
            ->assertSessionHasErrors('codigo');

        $this->assertGuest();
    }

    public function test_sin_login_previo_las_rutas_del_segundo_factor_redirigen_al_login(): void
    {
        $this->get(route('dos-factores.create'))->assertRedirect(route('login'));
        $this->post(route('dos-factores.store'), ['codigo' => '123456'])->assertRedirect(route('login'));
    }

    private function usuarioConDosFactores(): User
    {
        $usuario = User::factory()->create(['password' => self::CONTRASENA]);
        $usuario->forceFill([
            'dos_factores_secreto' => Totp::generarSecreto(),
            'dos_factores_activo_en' => now(),
        ])->save();

        return $usuario;
    }

    private function codigoActual(User $usuario): string
    {
        return Totp::codigo($usuario->refresh()->dos_factores_secreto, Totp::pasoActual());
    }
}
