<?php

namespace Tests\Feature\Api;

use App\Models\Categoria;
use App\Models\Desguace;
use App\Models\Etiqueta;
use App\Models\ExistenciaPieza;
use App\Models\Movimiento;
use App\Models\Pieza;
use App\Models\TipoPieza;
use App\Models\User;
use App\Services\InventarioPiezas;
use Closure;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Support\PreparaAutorizacion;
use Tests\TestCase;

/**
 * API de movimientos (POST /api/movimientos) y alta de piezas (POST /api/piezas), las dos vías de la API
 * que cambian el stock con InventarioPiezas: clave de envío obligatoria, reenvíos sin duplicados, claves
 * usadas en otra operación, violaciones de unicidad que no vienen de la clave, cantidades no negativas y
 * permisos del historial (spec movimientos-existencias, tareas 2 a 5).
 *
 * El 403 del operario y el 404 de un movimiento de otra sede ya están en AutorizacionApiTest y
 * AccesoPorDesguaceTest.
 */
class MovimientoApiTest extends TestCase
{
    use PreparaAutorizacion, RefreshDatabase;

    private const CLAVE_YA_USADA = 'Esta clave de envío ya se usó en otra operación. Vuelve a abrir el formulario o genera una clave nueva.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararRoles();
    }

    /**
     * Tipo de pieza de una categoría de la sede. Sin módulo, para que la factory no cree otra sede.
     */
    private function tipoDePiezaDe(Desguace $sede): TipoPieza
    {
        $categoria = Categoria::factory()->create(['id_desguace' => $sede->id_desguace, 'id_modulo' => null]);

        return TipoPieza::factory()->create(['id_categoria' => $categoria->categoria_id]);
    }

    /**
     * Pieza con 5 unidades «Pendiente de ubicar» (así deja la factory el stock inicial) y ninguna en un hueco.
     */
    private function piezaConCincoPendientes(TipoPieza $tipo): Pieza
    {
        return Pieza::factory()->create(['id_tipo_pieza' => $tipo->id_pieza, 'stock' => 5]);
    }

    /**
     * Cuerpo de POST /api/movimientos: compra de 3 unidades al hueco indicado.
     *
     * @return array{id_pieza: int, accion: string, cantidad: int, destino: int, clave_envio: string}
     */
    private function compra(Pieza $pieza, Etiqueta $hueco, string $clave): array
    {
        return [
            'id_pieza' => $pieza->id_pieza,
            'accion' => 'compra',
            'cantidad' => 3,
            'destino' => $hueco->id_etiqueta,
            'clave_envio' => $clave,
        ];
    }

    /**
     * Cuerpo de POST /api/piezas: alta con 3 unidades en el hueco indicado.
     *
     * @return array<string, mixed>
     */
    private function datosDeAlta(TipoPieza $tipo, Etiqueta $hueco, string $clave): array
    {
        return [
            'nombre' => 'Alternador 90A',
            'precio' => 85.5,
            'estado' => 'Buen estado',
            'stock_minimo' => 1,
            'id_tipo_pieza' => $tipo->id_pieza,
            'cantidad' => 3,
            'id_etiqueta' => $hueco->id_etiqueta,
            'clave_envio' => $clave,
        ];
    }

    /**
     * Movimiento ya guardado con la clave, que es lo que encuentra la comprobación previa del servicio.
     */
    private function movimientoRegistrado(string $clave, Pieza $pieza, User $autor, string $accion = Movimiento::COMPRA): Movimiento
    {
        return Movimiento::factory()->create([
            'tipo_movimiento' => $accion,
            'cantidad' => 2,
            'id_categoria' => TipoPieza::query()->withoutGlobalScopes()->whereKey($pieza->id_tipo_pieza)->value('id_categoria'),
            'id_pieza' => $pieza->id_pieza,
            'id_usuario' => $autor->id,
            'clave_envio' => $clave,
        ]);
    }

    /**
     * 422 de clave ya usada y nada más en el cuerpo: ni id_movimiento, ni id_pieza, ni otros datos del
     * movimiento que tiene la clave.
     */
    private function assertClaveYaUsada(TestResponse $respuesta): void
    {
        $respuesta->assertUnprocessable()->assertExactJson([
            'message' => self::CLAVE_YA_USADA,
            'errors' => ['clave_envio' => [self::CLAVE_YA_USADA]],
        ]);
    }

    /**
     * La pieza conserva sus 5 unidades «Pendiente de ubicar», sigue activa y no tiene unidades en el hueco.
     */
    private function assertStockSinCambios(Pieza $pieza, Etiqueta $hueco): void
    {
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 5, 'deleted_at' => null]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => null, 'cantidad' => 5]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => $hueco->id_etiqueta]);
    }

    /**
     * Simula el intercalado de dos envíos con la misma clave (ver las pruebas de la tarea 5).
     *
     * La primera vez que termina la comprobación previa de la clave, cuando la consulta ya ha devuelto que
     * no existe, ejecuta la operación «ganadora» completa. El contador ejecucionesDelGanador impide que se
     * repita, también en la comprobación previa que hace la propia operación ganadora. Además cuenta los
     * intentos de insertar un movimiento con la clave, incluido el que rechaza el índice único.
     *
     * @param  Closure(): mixed  $operacionGanadora
     * @return object{ejecucionesDelGanador: int, resultadoDelGanador: mixed, insercionesConLaClave: int}
     */
    private function intercalarOperacionGanadora(string $clave, Closure $operacionGanadora): object
    {
        $carrera = (object) ['ejecucionesDelGanador' => 0, 'resultadoDelGanador' => null, 'insercionesConLaClave' => 0];

        DB::beforeExecuting(function (string $sql, array $bindings) use ($carrera, $clave): void {
            if (str_starts_with($sql, 'insert into "movimientos"') && in_array($clave, $bindings, true)) {
                $carrera->insercionesConLaClave++;
            }
        });

        DB::listen(function (QueryExecuted $consulta) use ($carrera, $clave, $operacionGanadora): void {
            $esLaComprobacionPrevia = str_starts_with($consulta->sql, 'select')
                && str_contains($consulta->sql, 'from "movimientos"')
                && $consulta->bindings === [$clave];

            if (! $esLaComprobacionPrevia || $carrera->ejecucionesDelGanador > 0) {
                return;
            }

            $carrera->ejecucionesDelGanador++;
            $carrera->resultadoDelGanador = $operacionGanadora();
        });

        return $carrera;
    }

    /**
     * Antes de crear cada existencia inserta otra fila con la misma pieza y el mismo hueco, para que la
     * creación choque con el índice único (id_pieza, id_etiqueta), que no tiene que ver con clave_envio.
     */
    private function duplicarCadaExistenciaAntesDeCrearla(): void
    {
        ExistenciaPieza::creating(function (ExistenciaPieza $existencia): void {
            ExistenciaPieza::query()->withoutGlobalScopes()->insert([
                'id_pieza' => $existencia->id_pieza,
                'id_etiqueta' => $existencia->id_etiqueta,
                'cantidad' => 0,
            ]);
        });
    }

    /**
     * La plataforma cambia de sede al usuario con su procedimiento real (PUT /api/usuarios/{id}/desguace),
     * que revoca sus tokens. Después el usuario vuelve a autenticarse: las peticiones siguientes son suyas,
     * ya con la sede nueva.
     */
    private function cambiarDeSedeYVolverAAutenticarse(User $usuario, Desguace $sedeNueva): User
    {
        $this->actuarComo(RoleSeeder::PLATAFORMA);
        $this->putJson("/api/usuarios/{$usuario->id}/desguace", ['id_desguace' => $sedeNueva->id_desguace])
            ->assertOk()
            ->assertJsonPath('data.id_desguace', $sedeNueva->id_desguace);

        return Sanctum::actingAs($usuario->fresh(), ['*']);
    }

    // ---------- Registro de un movimiento ----------

    public function test_una_compra_valida_responde_201_y_guarda_movimiento_saldos_existencias_y_auditoria(): void
    {
        $this->travelTo('2026-12-21 10:30:00');
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $pieza = $this->piezaConCincoPendientes($tipo);
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $movimiento = Movimiento::query()->withoutGlobalScopes()->sole();
        $respuesta->assertCreated()
            ->assertJsonPath('success', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_movimiento', $movimiento->id_movimiento)
            ->assertJsonPath('data.0.saldo_anterior', 5)
            ->assertJsonPath('data.0.saldo_posterior', 8);
        $this->assertDatabaseHas('movimientos', [
            'id_movimiento' => $movimiento->id_movimiento,
            'tipo_movimiento' => 'compra',
            'cantidad' => 3,
            'id_pieza' => $pieza->id_pieza,
            'id_categoria' => $tipo->id_categoria,
            'id_usuario' => $gerente->id,
            'id_etiqueta_origen' => null,
            'id_etiqueta_destino' => $hueco->id_etiqueta,
            'saldo_anterior' => 5,
            'saldo_posterior' => 8,
            'clave_envio' => $clave,
        ]);
        $this->assertSame('2026-12-21', $movimiento->fecha->toDateString());
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 8]);
        $this->assertDatabaseHas('existencias_pieza', [
            ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => null, 'cantidad' => 5],
            ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 3],
        ]);
        $this->assertDatabaseCount('registro_sistema', 1);
        $this->assertDatabaseHas('registro_sistema', [
            'id_usuario' => $gerente->id,
            'id_desguace' => $sede->id_desguace,
            'fecha_hora' => '2026-12-21 10:30:00',
        ]);
    }

    // ---------- Clave de envío obligatoria (tarea 2) ----------

    public function test_crear_un_movimiento_sin_una_clave_de_envio_uuid_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $compra = $this->compra($pieza, $hueco, (string) Str::uuid());

        $this->postJson('/api/movimientos', Arr::except($compra, 'clave_envio'))
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('clave_envio');
        foreach (['abc', 12345, ['abc'], $compra['clave_envio'].'-2'] as $claveNoValida) {
            $this->postJson('/api/movimientos', [...$compra, 'clave_envio' => $claveNoValida])
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors('clave_envio');
        }

        $this->assertDatabaseCount(['piezas' => 1, 'movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_dar_de_alta_una_pieza_sin_una_clave_de_envio_uuid_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $alta = $this->datosDeAlta($tipo, $hueco, (string) Str::uuid());

        $this->postJson('/api/piezas', Arr::except($alta, 'clave_envio'))
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors('clave_envio');
        foreach (['abc', 12345, ['abc'], $alta['clave_envio'].'-2'] as $claveNoValida) {
            $this->postJson('/api/piezas', [...$alta, 'clave_envio' => $claveNoValida])
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors('clave_envio');
        }

        $this->assertDatabaseCount(['piezas' => 0, 'existencias_pieza' => 0, 'movimientos' => 0, 'registro_sistema' => 0]);
    }

    // ---------- Reenvío de la misma operación ----------

    public function test_reenviar_un_movimiento_con_la_misma_clave_responde_201_con_el_ya_registrado_sin_duplicarlo(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $compra = $this->compra($pieza, $hueco, (string) Str::uuid());
        $idMovimiento = $this->postJson('/api/movimientos', $compra)->assertCreated()->json('data.0.id_movimiento');

        $respuesta = $this->postJson('/api/movimientos', $compra);

        $respuesta->assertCreated()
            ->assertJsonPath('success', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_movimiento', $idMovimiento);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 8]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 3]);
    }

    public function test_reenviar_un_alta_con_la_misma_clave_responde_201_con_la_pieza_ya_registrada_sin_duplicarla(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $alta = $this->datosDeAlta($tipo, $hueco, (string) Str::uuid());
        $idPieza = $this->postJson('/api/piezas', $alta)->assertCreated()->json('data.id_pieza');

        $respuesta = $this->postJson('/api/piezas', $alta);

        $respuesta->assertCreated()
            ->assertJsonPath('success', 1)
            ->assertJsonPath('data.id_pieza', $idPieza)
            ->assertJsonPath('data.stock', 3);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('movimientos', ['id_pieza' => $idPieza, 'tipo_movimiento' => 'entrada', 'cantidad' => 3]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $idPieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 3]);
    }

    // ---------- Reenvío intercalado con el índice único de clave_envio (tarea 5) ----------

    /**
     * Tarea 5: el reenvío llega mientras se registra el primer envío con la misma clave.
     *
     * Es una simulación determinista de un intercalado, no una prueba de concurrencia real. Las pruebas usan
     * SQLite en memoria con una sola conexión, y las peticiones se ejecutan una detrás de otra en el mismo
     * proceso, así que dos envíos no pueden coincidir en el tiempo. Además, lockForUpdate no tiene efecto en
     * SQLite, que no tiene SELECT ... FOR UPDATE. Para reproducir el orden de la carrera, la operación
     * «ganadora» se ejecuta justo después de la comprobación previa de la petición «perdedora», que ya ha
     * visto que la clave no existe. La perdedora choca después con el índice único de clave_envio y entra en
     * el catch de UniqueConstraintViolationException.
     */
    public function test_un_reenvio_intercalado_del_mismo_usuario_responde_201_con_el_movimiento_del_ganador(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $carrera = $this->intercalarOperacionGanadora($clave, fn () => app(InventarioPiezas::class)->registrar(
            $pieza, Movimiento::COMPRA, ['cantidad' => 3, 'destino' => $hueco->id_etiqueta], $gerente, $clave,
        )->sole());

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertSame(1, $carrera->ejecucionesDelGanador);
        $this->assertSame(2, $carrera->insercionesConLaClave, 'La petición perdedora debe intentar la inserción y chocar con el índice único.');
        $respuesta->assertCreated()
            ->assertJsonPath('success', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_movimiento', $carrera->resultadoDelGanador->id_movimiento);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('movimientos', ['clave_envio' => $clave, 'id_usuario' => $gerente->id, 'cantidad' => 3, 'saldo_posterior' => 8]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 8]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 3]);
    }

    /**
     * Tarea 5 con un ganador de otro usuario: al chocar con el índice único, la perdedora comprueba que la
     * clave es de otra operación y responde 422 sin datos del ganador. Es la misma simulación determinista
     * del intercalado que la prueba anterior, no una prueba de concurrencia real.
     */
    public function test_un_envio_intercalado_de_otro_usuario_con_la_misma_clave_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $ganador = $this->usuarioConRol(RoleSeeder::GERENTE, $sede);
        $perdedor = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $carrera = $this->intercalarOperacionGanadora($clave, fn () => app(InventarioPiezas::class)->registrar(
            $pieza, Movimiento::COMPRA, ['cantidad' => 3, 'destino' => $hueco->id_etiqueta], $ganador, $clave,
        )->sole());

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertSame(1, $carrera->ejecucionesDelGanador);
        $this->assertSame(2, $carrera->insercionesConLaClave, 'La petición perdedora debe intentar la inserción y chocar con el índice único.');
        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('movimientos', ['clave_envio' => $clave, 'id_usuario' => $ganador->id]);
        $this->assertDatabaseMissing('registro_sistema', ['id_usuario' => $perdedor->id]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 8]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $pieza->id_pieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 3]);
    }

    /**
     * Tarea 5 en el alta (darDeAlta): el reenvío del mismo usuario choca con el índice único de clave_envio
     * después de que otra petición haya dado de alta la pieza. Simulación determinista del intercalado, no
     * concurrencia real (ver la primera prueba de la tarea 5).
     */
    public function test_un_alta_reenviada_de_forma_intercalada_responde_201_con_la_pieza_del_ganador(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $alta = $this->datosDeAlta($tipo, $hueco, $clave);
        $carrera = $this->intercalarOperacionGanadora($clave, fn () => app(InventarioPiezas::class)->darDeAlta(
            Arr::only($alta, ['nombre', 'precio', 'estado', 'stock_minimo', 'id_tipo_pieza']), 3, $hueco->id_etiqueta, $gerente, $clave,
        ));

        $respuesta = $this->postJson('/api/piezas', $alta);

        $this->assertSame(1, $carrera->ejecucionesDelGanador);
        $this->assertSame(2, $carrera->insercionesConLaClave, 'La petición perdedora debe intentar la inserción y chocar con el índice único.');
        $respuesta->assertCreated()
            ->assertJsonPath('success', 1)
            ->assertJsonPath('data.id_pieza', $carrera->resultadoDelGanador->id_pieza)
            ->assertJsonPath('data.stock', 3);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('movimientos', ['clave_envio' => $clave, 'tipo_movimiento' => 'entrada', 'id_usuario' => $gerente->id]);
        $this->assertDatabaseHas('existencias_pieza', [
            'id_pieza' => $carrera->resultadoDelGanador->id_pieza,
            'id_etiqueta' => $hueco->id_etiqueta,
            'cantidad' => 3,
        ]);
    }

    /**
     * Tarea 5 en el alta con un ganador de otro usuario: 422 sin datos de la pieza ajena y sin pieza de la
     * perdedora. Simulación determinista del intercalado, no concurrencia real.
     */
    public function test_un_alta_intercalada_de_otro_usuario_con_la_misma_clave_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $ganador = $this->usuarioConRol(RoleSeeder::GERENTE, $sede);
        $perdedor = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $alta = $this->datosDeAlta($tipo, $hueco, $clave);
        $carrera = $this->intercalarOperacionGanadora($clave, fn () => app(InventarioPiezas::class)->darDeAlta(
            Arr::only($alta, ['nombre', 'precio', 'estado', 'stock_minimo', 'id_tipo_pieza']), 3, $hueco->id_etiqueta, $ganador, $clave,
        ));

        $respuesta = $this->postJson('/api/piezas', $alta);

        $this->assertSame(1, $carrera->ejecucionesDelGanador);
        $this->assertSame(2, $carrera->insercionesConLaClave, 'La petición perdedora debe intentar la inserción y chocar con el índice único.');
        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $carrera->resultadoDelGanador->id_pieza, 'id_usuario' => $ganador->id]);
        $this->assertDatabaseMissing('piezas', ['id_usuario' => $perdedor->id]);
        $this->assertDatabaseMissing('registro_sistema', ['id_usuario' => $perdedor->id]);
    }

    // ---------- Claves ya usadas en otra operación ----------

    public function test_una_clave_usada_por_otro_usuario_de_la_sede_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado($clave, $pieza, $this->usuarioConRol(RoleSeeder::GERENTE, $sede));
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_una_clave_usada_en_otra_sede_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $otraSede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado(
            $clave,
            $this->piezaConCincoPendientes($this->tipoDePiezaDe($otraSede)),
            $this->usuarioConRol(RoleSeeder::GERENTE, $otraSede),
        );
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_una_clave_usada_en_otra_pieza_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $pieza = $this->piezaConCincoPendientes($tipo);
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado($clave, $this->piezaConCincoPendientes($tipo), $gerente);

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_una_clave_usada_con_otra_accion_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado($clave, $pieza, $gerente, Movimiento::VENTA);

        $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_el_alta_con_la_clave_de_otro_usuario_de_la_sede_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado(
            $clave,
            $this->piezaConCincoPendientes($tipo),
            $this->usuarioConRol(RoleSeeder::GERENTE, $sede),
            Movimiento::ENTRADA,
        );
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_etiqueta' => $hueco->id_etiqueta]);
    }

    public function test_el_alta_con_la_clave_de_otra_sede_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $otraSede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado(
            $clave,
            $this->piezaConCincoPendientes($this->tipoDePiezaDe($otraSede)),
            $this->usuarioConRol(RoleSeeder::GERENTE, $otraSede),
            Movimiento::ENTRADA,
        );
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_etiqueta' => $hueco->id_etiqueta]);
    }

    public function test_el_alta_con_la_clave_de_un_movimiento_que_no_es_una_entrada_responde_422_sin_revelar_ni_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado($clave, $this->piezaConCincoPendientes($tipo), $gerente, Movimiento::COMPRA);

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_etiqueta' => $hueco->id_etiqueta]);
    }

    // ---------- Reenvío de un alta: solo la Entrada inicial de un alta del usuario en su sede actual ----------

    /**
     * La plataforma cambia de sede al gerente después de su alta. La clave es de la Entrada inicial de una
     * pieza que registró él, pero en la sede anterior: el reenvío con datos de la sede nueva responde 422
     * en la comprobación previa, sin la ficha de la pieza y sin dar de alta nada en la sede nueva.
     */
    public function test_reenviar_la_clave_de_un_alta_hecha_en_la_sede_anterior_responde_422_sin_revelar_la_pieza_ni_registrar_nada(): void
    {
        $sedeA = $this->crearSede();
        $sedeB = $this->crearSede();
        $tipoA = $this->tipoDePiezaDe($sedeA);
        $huecoA = $this->hueco('A-01', $sedeA);
        $tipoB = $this->tipoDePiezaDe($sedeB);
        $huecoB = $this->hueco('B-01', $sedeB);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sedeA);
        $clave = (string) Str::uuid();
        $idPieza = $this->postJson('/api/piezas', $this->datosDeAlta($tipoA, $huecoA, $clave))->assertCreated()->json('data.id_pieza');
        $this->cambiarDeSedeYVolverAAutenticarse($gerente, $sedeB);

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipoB, $huecoB, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $idPieza, 'id_tipo_pieza' => $tipoA->id_pieza, 'stock' => 3]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_etiqueta' => $huecoB->id_etiqueta]);
    }

    /**
     * Lo mismo cuando los dos envíos se intercalan: la ganadora es el alta del gerente cuando aún estaba en la
     * sede A (el modelo cargado antes del cambio) y la perdedora la envía él mismo ya en la sede B. Al chocar
     * con el índice único, el catch responde 422 sin datos de la pieza de A. Simulación determinista del
     * intercalado, no concurrencia real (ver la primera prueba de la tarea 5).
     */
    public function test_un_alta_intercalada_del_mismo_usuario_en_su_sede_anterior_responde_422_sin_revelar_la_pieza_ni_registrar_nada(): void
    {
        $sedeA = $this->crearSede();
        $sedeB = $this->crearSede();
        $tipoA = $this->tipoDePiezaDe($sedeA);
        $huecoA = $this->hueco('A-01', $sedeA);
        $tipoB = $this->tipoDePiezaDe($sedeB);
        $huecoB = $this->hueco('B-01', $sedeB);
        $gerenteEnLaSedeA = $this->usuarioConRol(RoleSeeder::GERENTE, $sedeA);
        $this->cambiarDeSedeYVolverAAutenticarse($gerenteEnLaSedeA, $sedeB);
        $clave = (string) Str::uuid();
        $altaEnLaSedeA = Arr::only($this->datosDeAlta($tipoA, $huecoA, $clave), ['nombre', 'precio', 'estado', 'stock_minimo', 'id_tipo_pieza']);
        $carrera = $this->intercalarOperacionGanadora($clave, fn () => app(InventarioPiezas::class)->darDeAlta(
            $altaEnLaSedeA, 3, $huecoA->id_etiqueta, $gerenteEnLaSedeA, $clave,
        ));

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipoB, $huecoB, $clave));

        $this->assertSame(1, $carrera->ejecucionesDelGanador);
        $this->assertSame(2, $carrera->insercionesConLaClave, 'La petición perdedora debe intentar la inserción y chocar con el índice único.');
        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $carrera->resultadoDelGanador->id_pieza, 'id_tipo_pieza' => $tipoA->id_pieza]);
        $this->assertDatabaseMissing('existencias_pieza', ['id_etiqueta' => $huecoB->id_etiqueta]);
        $this->assertDatabaseMissing('registro_sistema', ['id_desguace' => $sedeB->id_desguace]);
    }

    /**
     * Una Entrada registrada con POST /api/movimientos sobre una pieza que ya existía no es la Entrada inicial
     * de su alta, aunque el gerente registrara esa pieza: el alta con esa clave responde 422 y no devuelve la
     * pieza existente.
     */
    public function test_el_alta_con_la_clave_de_una_entrada_posterior_sobre_una_pieza_existente_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $idPieza = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, (string) Str::uuid()))->assertCreated()->json('data.id_pieza');
        $claveDeLaEntrada = (string) Str::uuid();
        $this->postJson('/api/movimientos', [
            'id_pieza' => $idPieza,
            'accion' => 'entrada',
            'cantidad' => 2,
            'destino' => $hueco->id_etiqueta,
            'clave_envio' => $claveDeLaEntrada,
        ])->assertCreated();

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, $claveDeLaEntrada));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'existencias_pieza' => 1, 'movimientos' => 2, 'registro_sistema' => 2]);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $idPieza, 'stock' => 5]);
        $this->assertDatabaseHas('existencias_pieza', ['id_pieza' => $idPieza, 'id_etiqueta' => $hueco->id_etiqueta, 'cantidad' => 5]);
    }

    /**
     * La clave es de la primera Entrada de la pieza, la registró el gerente y en su sede, pero la pieza la
     * registró otro usuario: no es la Entrada de un alta del gerente y el alta con esa clave responde 422.
     */
    public function test_el_alta_con_la_clave_de_la_primera_entrada_de_una_pieza_registrada_por_otro_usuario_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $pieza = Pieza::factory()
            ->for($this->usuarioConRol(RoleSeeder::GERENTE, $sede), 'usuario')
            ->create(['id_tipo_pieza' => $tipo->id_pieza, 'stock' => 5]);
        $gerente = $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $clave = (string) Str::uuid();
        $this->movimientoRegistrado($clave, $pieza, $gerente, Movimiento::ENTRADA);

        $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, $clave));

        $this->assertClaveYaUsada($respuesta);
        $this->assertDatabaseCount(['piezas' => 1, 'movimientos' => 1, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    // ---------- Violación de unicidad que no viene de la clave (tarea 3) ----------

    /**
     * Tarea 3: una violación de unicidad de otro índice no se toma por un reenvío.
     *
     * Un listener de ExistenciaPieza::creating inserta antes una fila con la misma pieza y el mismo hueco,
     * así que sumar() provoca una violación real del índice único (id_pieza, id_etiqueta). Como ningún
     * movimiento tiene la clave, darDeAlta() relanza la excepción original: 500 sin detalles de SQL (con
     * app.debug desactivado) y la transacción deshace la pieza, la existencia, el movimiento y la auditoría.
     */
    public function test_un_alta_que_choca_con_el_indice_unico_de_existencias_responde_500_sin_sql_ni_registros(): void
    {
        config(['app.debug' => false]);
        Exceptions::fake([UniqueConstraintViolationException::class]);
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $this->duplicarCadaExistenciaAntesDeCrearla();

        try {
            $respuesta = $this->postJson('/api/piezas', $this->datosDeAlta($tipo, $hueco, (string) Str::uuid()));
        } finally {
            ExistenciaPieza::flushEventListeners();
        }

        $respuesta->assertInternalServerError()
            ->assertDontSee(['insert into', 'existencias_pieza', 'SQLSTATE', 'UNIQUE'], false);
        Exceptions::assertReported(fn (UniqueConstraintViolationException $error): bool => $error->columns === ['id_pieza', 'id_etiqueta']);
        $this->assertDatabaseCount(['piezas' => 0, 'existencias_pieza' => 0, 'movimientos' => 0, 'registro_sistema' => 0]);
    }

    /**
     * Tarea 3 en registrar(): una compra a un hueco sin existencias choca con el índice único de
     * existencias_pieza (mismo listener que la prueba anterior). Antes, el catch devolvía los movimientos
     * de la clave, una colección vacía, y la API respondía 201. Ahora relanza la excepción: 500 sin SQL y
     * sin movimiento, auditoría ni cambio de stock.
     */
    public function test_una_compra_que_choca_con_el_indice_unico_de_existencias_responde_500_sin_sql_ni_registros(): void
    {
        config(['app.debug' => false]);
        Exceptions::fake([UniqueConstraintViolationException::class]);
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);
        $this->duplicarCadaExistenciaAntesDeCrearla();

        try {
            $respuesta = $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, (string) Str::uuid()));
        } finally {
            ExistenciaPieza::flushEventListeners();
        }

        $respuesta->assertInternalServerError()
            ->assertDontSee(['insert into', 'existencias_pieza', 'SQLSTATE', 'UNIQUE'], false);
        Exceptions::assertReported(fn (UniqueConstraintViolationException $error): bool => $error->columns === ['id_pieza', 'id_etiqueta']);
        $this->assertDatabaseCount(['existencias_pieza' => 1, 'movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    // ---------- Cantidades no negativas (tarea 4) ----------

    public function test_un_movimiento_con_cantidad_cero_o_negativa_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        foreach ([-1, 0] as $cantidad) {
            $this->postJson('/api/movimientos', [...$this->compra($pieza, $hueco, (string) Str::uuid()), 'cantidad' => $cantidad])
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors('cantidad');
        }

        $this->assertDatabaseCount(['movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_un_alta_con_cantidad_cero_o_negativa_responde_422_sin_registrar_nada(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        foreach ([-1, 0] as $cantidad) {
            $this->postJson('/api/piezas', [...$this->datosDeAlta($tipo, $hueco, (string) Str::uuid()), 'cantidad' => $cantidad])
                ->assertUnprocessable()
                ->assertOnlyJsonValidationErrors('cantidad');
        }

        $this->assertDatabaseCount(['piezas' => 0, 'existencias_pieza' => 0, 'movimientos' => 0, 'registro_sistema' => 0]);
    }

    /**
     * Tarea 4: la base de datos rechaza por sí misma una cantidad negativa en movimientos, aunque la
     * escritura no pase por la API ni por InventarioPiezas. Admite 0, que es la baja que registra
     * retirarFicha() en una pieza sin unidades.
     *
     * En esta suite actúan los triggers que la migración crea para SQLite (BEFORE INSERT y BEFORE UPDATE OF
     * cantidad). El CHECK movimientos_cantidad_no_negativa que la misma migración crea en MySQL, MariaDB y
     * PostgreSQL no se ejecuta aquí, porque las pruebas usan SQLite en memoria.
     */
    public function test_la_base_de_datos_rechaza_insertar_un_movimiento_con_cantidad_negativa_y_admite_cero(): void
    {
        $categoria = Categoria::factory()->create(['id_modulo' => null]);
        $fila = ['tipo_movimiento' => Movimiento::BAJA, 'fecha' => '2026-12-21', 'id_categoria' => $categoria->categoria_id];

        $this->assertThrows(
            fn () => DB::table('movimientos')->insert([...$fila, 'cantidad' => -1]),
            QueryException::class,
            'movimientos_cantidad_no_negativa',
        );
        DB::table('movimientos')->insert([...$fila, 'cantidad' => 0]);

        $this->assertDatabaseCount('movimientos', 1);
        $this->assertDatabaseHas('movimientos', [...$fila, 'cantidad' => 0]);
    }

    /**
     * Tarea 4 al modificar un movimiento ya guardado: -1 se rechaza y la fila conserva su cantidad; 0 se
     * admite. Actúa el trigger BEFORE UPDATE OF cantidad de SQLite; el CHECK de MySQL y MariaDB no se
     * ejecuta en esta suite.
     */
    public function test_la_base_de_datos_rechaza_cambiar_la_cantidad_de_un_movimiento_a_negativa_y_admite_cero(): void
    {
        $movimiento = Movimiento::factory()->create(['cantidad' => 2]);

        $this->assertThrows(
            fn () => DB::table('movimientos')->where('id_movimiento', $movimiento->id_movimiento)->update(['cantidad' => -1]),
            QueryException::class,
            'movimientos_cantidad_no_negativa',
        );
        $this->assertDatabaseHas('movimientos', ['id_movimiento' => $movimiento->id_movimiento, 'cantidad' => 2]);
        DB::table('movimientos')->where('id_movimiento', $movimiento->id_movimiento)->update(['cantidad' => 0]);

        $this->assertDatabaseHas('movimientos', ['id_movimiento' => $movimiento->id_movimiento, 'cantidad' => 0]);
    }

    /**
     * La restricción de cantidad no negativa admite la baja de 0 unidades que registra retirarFicha() en una
     * pieza sin existencias. En esta suite la aplican los triggers de SQLite, no el CHECK de MySQL o MariaDB.
     */
    public function test_retirar_la_ficha_de_una_pieza_sin_existencias_registra_una_baja_de_cero_y_la_archiva(): void
    {
        $sede = $this->crearSede();
        $tipo = $this->tipoDePiezaDe($sede);
        $pieza = Pieza::factory()->create(['id_tipo_pieza' => $tipo->id_pieza, 'stock' => 0]);
        $administrador = $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $sede);

        $respuesta = $this->deleteJson("/api/piezas/{$pieza->id_pieza}", ['motivo' => 'Retirada del catálogo']);

        $respuesta->assertOk()->assertExactJson(['data' => 'Pieza retirada y archivada con su historial', 'success' => 1]);
        $this->assertSoftDeleted($pieza);
        $this->assertDatabaseCount(['movimientos' => 1, 'registro_sistema' => 1]);
        $this->assertDatabaseHas('movimientos', [
            'id_pieza' => $pieza->id_pieza,
            'tipo_movimiento' => 'baja',
            'cantidad' => 0,
            'saldo_anterior' => 0,
            'saldo_posterior' => 0,
            'motivo' => 'Retirada del catálogo',
            'id_usuario' => $administrador->id,
        ]);
    }

    // ---------- Autenticación, permisos y sede ----------

    public function test_sin_token_la_api_de_movimientos_responde_401(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);

        $this->getJson('/api/movimientos')->assertUnauthorized();
        $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, (string) Str::uuid()))->assertUnauthorized();

        $this->assertDatabaseCount(['movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_la_plataforma_recibe_403_al_consultar_o_registrar_movimientos(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        $this->actuarComo(RoleSeeder::PLATAFORMA);

        $this->getJson('/api/movimientos')->assertForbidden();
        $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, (string) Str::uuid()))->assertForbidden();

        $this->assertDatabaseCount(['movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_una_cuenta_de_sede_sin_desguace_recibe_403_con_el_aviso_en_movimientos(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $hueco = $this->hueco('A-01', $sede);
        Sanctum::actingAs($this->usuarioSinSede(RoleSeeder::GERENTE), ['*']);
        $aviso = ['data' => 'Tu cuenta no tiene un desguace asignado. Contacta con administración.', 'success' => 0];

        $this->getJson('/api/movimientos')->assertForbidden()->assertExactJson($aviso);
        $this->postJson('/api/movimientos', $this->compra($pieza, $hueco, (string) Str::uuid()))
            ->assertForbidden()
            ->assertExactJson($aviso);

        $this->assertDatabaseCount(['movimientos' => 0, 'registro_sistema' => 0]);
        $this->assertStockSinCambios($pieza, $hueco);
    }

    public function test_un_gerente_sin_permiso_de_eliminar_piezas_recibe_403_al_retirar_la_ficha(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $this->actuarComo(RoleSeeder::GERENTE, $sede);

        $respuesta = $this->postJson('/api/movimientos', [
            'id_pieza' => $pieza->id_pieza,
            'accion' => 'baja',
            'motivo' => 'Retirada del catálogo',
            'retirar_ficha' => true,
            'clave_envio' => (string) Str::uuid(),
        ]);

        $respuesta->assertForbidden()
            ->assertExactJson(['data' => 'No tienes permiso para retirar la ficha de una pieza.', 'success' => 0]);
        $this->assertNotSoftDeleted($pieza);
        $this->assertDatabaseHas('piezas', ['id_pieza' => $pieza->id_pieza, 'stock' => 5]);
        $this->assertDatabaseCount(['movimientos' => 0, 'registro_sistema' => 0]);
    }

    public function test_el_historial_responde_405_a_put_y_delete_aunque_haya_permiso_y_no_cambia(): void
    {
        $sede = $this->crearSede();
        $pieza = $this->piezaConCincoPendientes($this->tipoDePiezaDe($sede));
        $administrador = $this->actuarComo(RoleSeeder::ADMIN_DESGUACE, $sede);
        $movimiento = $this->movimientoRegistrado((string) Str::uuid(), $pieza, $administrador);
        $soloLectura = ['data' => 'El historial de movimientos no se modifica ni se borra. Registra un movimiento nuevo.', 'success' => 0];

        $this->putJson("/api/movimientos/{$movimiento->id_movimiento}", ['cantidad' => 99, 'tipo_movimiento' => 'venta'])
            ->assertMethodNotAllowed()
            ->assertExactJson($soloLectura);
        $this->deleteJson("/api/movimientos/{$movimiento->id_movimiento}")
            ->assertMethodNotAllowed()
            ->assertExactJson($soloLectura);

        $this->assertNotSoftDeleted($movimiento);
        $this->assertDatabaseHas('movimientos', ['id_movimiento' => $movimiento->id_movimiento, 'cantidad' => 2, 'tipo_movimiento' => 'compra']);
    }
}
