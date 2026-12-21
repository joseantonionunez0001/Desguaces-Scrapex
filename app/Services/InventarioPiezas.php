<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\ExistenciaPieza;
use App\Models\Movimiento;
use App\Models\Pieza;
use App\Models\RegistroSistema;
use App\Models\User;
use App\Support\Acceso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Único punto que cambia las existencias de las piezas.
 *
 * Cada operación guarda en la misma transacción el movimiento, las existencias por hueco y el saldo total
 * de la pieza (piezas.stock), bloqueando las filas afectadas para que dos operaciones simultáneas no
 * descuenten las mismas unidades.
 *
 * Cada envío lleva una clave única (clave_envio): si llega dos veces (doble clic, reenvío del formulario,
 * reintento de la API), la segunda no hace nada y devuelve lo que se registró la primera vez. Solo si es la
 * misma operación del mismo usuario: una clave ya usada en otra operación se rechaza.
 *
 * Los huecos se identifican por la etiqueta del almacén interior. Sin etiqueta (null) es el stock
 * «Pendiente de ubicar»: puede ser origen de una venta, una baja o un traslado, pero nunca destino.
 */
class InventarioPiezas
{
    /**
     * Da de alta una pieza y registra su Entrada inicial en el hueco indicado.
     *
     * Un reenvío con la misma clave devuelve la pieza ya registrada solo si la clave es de la Entrada inicial
     * de un alta del mismo usuario en su sede actual (ver reenvioDeLaMismaOperacion).
     *
     * @param  array<string, mixed>  $datos  Campos de la pieza (nombre, precio, estado, stock_minimo, id_tipo_pieza, id_modelo_vehiculo).
     *
     * @throws ValidationException
     * @throws UniqueConstraintViolationException Si la violación de unicidad no viene de la clave de envío.
     */
    public function darDeAlta(array $datos, int $cantidad, int $idEtiqueta, User $usuario, string $clave): Pieza
    {
        if ($repetido = $this->reenvioDeLaMismaOperacion($clave, $usuario, Movimiento::ENTRADA)) {
            return Pieza::query()->withoutGlobalScopes()->findOrFail($repetido->id_pieza);
        }

        $this->exigirCantidad($cantidad);

        try {
            return DB::transaction(function () use ($datos, $cantidad, $idEtiqueta, $usuario, $clave): Pieza {
                $pieza = new Pieza;
                $pieza->fill($datos);
                $pieza->id_usuario = $usuario->getKey();
                $pieza->stock = 0;
                $pieza->save();

                $this->aplicar($pieza, Movimiento::ENTRADA, $cantidad, null, $idEtiqueta, null, $usuario, $clave);

                return $pieza;
            });
        } catch (UniqueConstraintViolationException $error) {
            // Otro envío con la misma clave se ha registrado a la vez: se devuelve ese. Si la clave no está
            // registrada, la violación viene de otro índice y se propaga.
            $repetido = $this->reenvioDeLaMismaOperacion($clave, $usuario, Movimiento::ENTRADA);

            if ($repetido === null) {
                throw $error;
            }

            return Pieza::query()->withoutGlobalScopes()->findOrFail($repetido->id_pieza);
        }
    }

    /**
     * Registra una acción de inventario sobre una pieza existente.
     *
     * Un reenvío con la misma clave, del mismo usuario, sobre la misma pieza y con la misma acción devuelve
     * los movimientos registrados la primera vez.
     *
     * @param  array{cantidad?: int|null, origen?: int|null, destino?: int|null, motivo?: string|null, retirar_ficha?: bool}  $datos
     *                                                                                                                                origen/destino: id de etiqueta, o null para «Pendiente de ubicar».
     * @return Collection<int, Movimiento> Movimientos registrados (una baja de la ficha completa registra uno por hueco).
     *
     * @throws ValidationException
     * @throws UniqueConstraintViolationException Si la violación de unicidad no viene de la clave de envío.
     */
    public function registrar(Pieza $pieza, string $accion, array $datos, User $usuario, string $clave): Collection
    {
        if (! array_key_exists($accion, Movimiento::ACCIONES)) {
            throw ValidationException::withMessages(['accion' => 'La acción elegida no es válida.']);
        }

        if ($this->reenvioDeLaMismaOperacion($clave, $usuario, $accion, $pieza)) {
            return $this->movimientosDeLaClave($clave);
        }

        try {
            return DB::transaction(function () use ($pieza, $accion, $datos, $usuario, $clave): Collection {
                $pieza = Pieza::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($pieza->getKey());

                if ($accion === Movimiento::BAJA && ($datos['retirar_ficha'] ?? false)) {
                    return $this->retirarFicha($pieza, (string) ($datos['motivo'] ?? ''), $usuario, $clave);
                }

                $cantidad = (int) ($datos['cantidad'] ?? 0);
                $this->exigirCantidad($cantidad);

                $movimiento = match ($accion) {
                    Movimiento::ENTRADA, Movimiento::COMPRA => $this->aplicar(
                        $pieza, $accion, $cantidad, null, $this->exigirHueco($datos['destino'] ?? null, 'destino'), null, $usuario, $clave,
                    ),
                    Movimiento::VENTA => $this->aplicar(
                        $pieza, $accion, $cantidad, $datos['origen'] ?? null, null, null, $usuario, $clave,
                    ),
                    Movimiento::BAJA => $this->aplicar(
                        $pieza, $accion, $cantidad, $datos['origen'] ?? null, null, $this->exigirMotivo($datos['motivo'] ?? null), $usuario, $clave,
                    ),
                    Movimiento::TRASLADO => $this->aplicar(
                        $pieza, $accion, $cantidad, $datos['origen'] ?? null, $this->exigirHueco($datos['destino'] ?? null, 'destino'), null, $usuario, $clave,
                    ),
                };

                return new Collection([$movimiento]);
            });
        } catch (UniqueConstraintViolationException $error) {
            // Otro envío con la misma clave se ha registrado a la vez: se devuelve ese. Si la clave no está
            // registrada, la violación viene de otro índice y se propaga.
            if (! $this->reenvioDeLaMismaOperacion($clave, $usuario, $accion, $pieza)) {
                throw $error;
            }

            return $this->movimientosDeLaClave($clave);
        }
    }

    /**
     * Baja de la ficha completa: descuenta todas las unidades (un movimiento por hueco) y archiva la pieza
     * con su historial (borrado lógico).
     *
     * @return Collection<int, Movimiento>
     */
    private function retirarFicha(Pieza $pieza, string $motivo, User $usuario, string $clave): Collection
    {
        $motivo = $this->exigirMotivo($motivo);
        $movimientos = new Collection;

        $existencias = ExistenciaPieza::query()
            ->withoutGlobalScopes()
            ->where('id_pieza', $pieza->getKey())
            ->where('cantidad', '>', 0)
            ->orderByRaw('id_etiqueta is null desc')
            ->orderBy('id_existencia')
            ->lockForUpdate()
            ->get();

        foreach ($existencias->values() as $indice => $existencia) {
            $movimientos->push($this->aplicar(
                $pieza, Movimiento::BAJA, $existencia->cantidad, $existencia->id_etiqueta, null, $motivo, $usuario,
                $indice === 0 ? $clave : $clave.'-'.($indice + 1),
            ));
            $pieza->refresh();
        }

        // Sin unidades también queda constancia de la retirada en el historial.
        if ($movimientos->isEmpty()) {
            $movimientos->push($this->crearMovimiento($pieza, Movimiento::BAJA, 0, null, null, 0, 0, $motivo, $usuario, $clave));
        }

        $pieza->delete();

        return $movimientos;
    }

    /**
     * Aplica la acción sobre las existencias y el saldo de la pieza y deja el movimiento registrado.
     */
    private function aplicar(
        Pieza $pieza,
        string $accion,
        int $cantidad,
        ?int $origen,
        ?int $destino,
        ?string $motivo,
        User $usuario,
        string $clave,
    ): Movimiento {
        // Un hueco archivado puede ser origen (las unidades siguen ahí), pero nunca destino.
        $this->exigirHuecoDeLaSede($pieza, $origen, 'origen', permitirArchivado: true);
        $this->exigirHuecoDeLaSede($pieza, $destino, 'destino', permitirArchivado: false);

        if ($accion === Movimiento::TRASLADO && $origen === $destino) {
            throw ValidationException::withMessages(['destino' => 'El hueco de destino debe ser distinto del de origen.']);
        }

        $saldoAnterior = (int) $pieza->stock;

        if (in_array($accion, [...Movimiento::DESCUENTAN, Movimiento::TRASLADO], true)) {
            $this->descontar($pieza, $origen, $cantidad);
        }

        if (in_array($accion, [...Movimiento::SUMAN, Movimiento::TRASLADO], true)) {
            $this->sumar($pieza, $destino, $cantidad);
        }

        $pieza->stock = (int) ExistenciaPieza::query()->withoutGlobalScopes()->where('id_pieza', $pieza->getKey())->sum('cantidad');
        $pieza->save();

        return $this->crearMovimiento($pieza, $accion, $cantidad, $origen, $destino, $saldoAnterior, $pieza->stock, $motivo, $usuario, $clave);
    }

    private function descontar(Pieza $pieza, ?int $hueco, int $cantidad): void
    {
        $existencia = $this->existencia($pieza, $hueco);
        $disponibles = $existencia?->cantidad ?? 0;

        if ($cantidad > $disponibles) {
            throw ValidationException::withMessages([
                'cantidad' => $disponibles === 0
                    ? 'No hay unidades de esta pieza en el hueco de origen.'
                    : "Solo hay {$disponibles} ".($disponibles === 1 ? 'unidad' : 'unidades').' en el hueco de origen.',
            ]);
        }

        $existencia->cantidad = $disponibles - $cantidad;

        // Un hueco vacío deja de figurar en la ficha.
        $existencia->cantidad === 0 ? $existencia->delete() : $existencia->save();
    }

    private function sumar(Pieza $pieza, ?int $hueco, int $cantidad): void
    {
        $existencia = $this->existencia($pieza, $hueco) ?? new ExistenciaPieza([
            'id_pieza' => $pieza->getKey(),
            'id_etiqueta' => $hueco,
            'cantidad' => 0,
        ]);

        $existencia->cantidad += $cantidad;
        $existencia->save();
    }

    private function existencia(Pieza $pieza, ?int $hueco): ?ExistenciaPieza
    {
        return ExistenciaPieza::query()
            ->withoutGlobalScopes()
            ->where('id_pieza', $pieza->getKey())
            ->when($hueco === null, fn ($consulta) => $consulta->whereNull('id_etiqueta'), fn ($consulta) => $consulta->where('id_etiqueta', $hueco))
            ->lockForUpdate()
            ->first();
    }

    private function crearMovimiento(
        Pieza $pieza,
        string $accion,
        int $cantidad,
        ?int $origen,
        ?int $destino,
        int $saldoAnterior,
        int $saldoPosterior,
        ?string $motivo,
        User $usuario,
        string $clave,
    ): Movimiento {
        $movimiento = new Movimiento;
        $movimiento->tipo_movimiento = $accion;
        $movimiento->fecha = now()->toDateString();
        $movimiento->cantidad = $cantidad;
        $movimiento->id_pieza = $pieza->getKey();
        // La categoría de la pieza determina el desguace del movimiento.
        $movimiento->id_categoria = $pieza->tipoPieza()->withoutGlobalScopes()->value('id_categoria');
        $movimiento->id_usuario = $usuario->getKey();
        $movimiento->id_etiqueta_origen = $origen;
        $movimiento->id_etiqueta_destino = $destino;
        $movimiento->saldo_anterior = $saldoAnterior;
        $movimiento->saldo_posterior = $saldoPosterior;
        $movimiento->motivo = $motivo;
        $movimiento->clave_envio = $clave;
        $movimiento->save();

        // Todo cambio de stock deja también un registro de auditoría, en la sede de la categoría.
        RegistroSistema::create([
            'fecha_hora' => now(),
            'id_usuario' => $usuario->getKey(),
            'id_desguace' => Categoria::query()->withoutGlobalScopes()->whereKey($movimiento->id_categoria)->value('id_desguace'),
        ]);

        return $movimiento;
    }

    /**
     * El hueco debe pertenecer al mismo desguace que la pieza. Se comprueba aquí además de en el
     * formulario, para que ninguna vía (web, API, consola) pueda cruzar sedes.
     */
    private function exigirHuecoDeLaSede(Pieza $pieza, ?int $hueco, string $campo, bool $permitirArchivado): void
    {
        if ($hueco === null) {
            return;
        }

        $idDesguace = $pieza->tipoPieza()->withoutGlobalScopes()
            ->join('categorias', 'categorias.categoria_id', '=', 'tipo_piezas.id_categoria')
            ->value('categorias.id_desguace');

        $valido = $idDesguace !== null && Etiqueta::query()
            ->withoutGlobalScopes()
            ->when(! $permitirArchivado, fn ($consulta) => $consulta->whereNull('deleted_at'))
            ->delDesguace((int) $idDesguace)
            ->whereKey($hueco)
            ->exists();

        if (! $valido) {
            throw ValidationException::withMessages([$campo => 'El hueco elegido no existe o no pertenece al desguace de la pieza.']);
        }
    }

    private function exigirHueco(mixed $hueco, string $campo): int
    {
        if (! is_numeric($hueco) || (int) $hueco <= 0) {
            throw ValidationException::withMessages([$campo => 'Elige el hueco de destino.']);
        }

        return (int) $hueco;
    }

    private function exigirCantidad(int $cantidad): void
    {
        if ($cantidad < 1) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser un número entero mayor que cero.']);
        }
    }

    private function exigirMotivo(?string $motivo): string
    {
        $motivo = trim((string) $motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo de la baja.']);
        }

        return $motivo;
    }

    /**
     * Movimiento registrado antes con la clave, si el envío repite esa misma operación.
     *
     * Devuelve null si la clave no se ha usado. Es un reenvío válido solo si el movimiento guardado es del
     * mismo usuario y con la misma acción y, además:
     * - con pieza (movimiento sobre una pieza existente), es sobre esa misma pieza;
     * - sin pieza (alta, la pieza todavía no existe), es la Entrada inicial de un alta del usuario en su sede
     *   actual (esLaEntradaInicialDeSuAlta).
     * Si la clave se usó en otra operación, se rechaza con un mensaje que no da datos de ella.
     *
     * La comprobación previa y los dos catch de unicidad pasan por aquí, para que un reenvío no devuelva
     * nunca lo registrado por otro usuario, en otra pieza, con otra acción o en otra sede.
     *
     * @throws ValidationException
     */
    private function reenvioDeLaMismaOperacion(string $clave, User $usuario, string $accion, ?Pieza $pieza = null): ?Movimiento
    {
        $registrado = $this->movimientoYaRegistrado($clave);

        if ($registrado === null) {
            return null;
        }

        $esLaMismaOperacion = (int) $registrado->id_usuario === (int) $usuario->getKey()
            && $registrado->tipo_movimiento === $accion
            && ($pieza !== null
                ? (int) $registrado->id_pieza === (int) $pieza->getKey()
                : $this->esLaEntradaInicialDeSuAlta($registrado, $usuario));

        if (! $esLaMismaOperacion) {
            throw ValidationException::withMessages([
                'clave_envio' => 'Esta clave de envío ya se usó en otra operación. Vuelve a abrir el formulario o genera una clave nueva.',
            ]);
        }

        return $registrado;
    }

    /**
     * true si el movimiento es la Entrada inicial de un alta que el usuario hizo en la sede que tiene ahora:
     * es el primer movimiento de su pieza, la pieza la registró ese usuario (piezas.id_usuario) y la
     * categoría del movimiento es de su sede actual (Acceso::desguaceId).
     *
     * Así no se toma por un reenvío del alta una Entrada registrada después sobre una pieza ya existente, ni
     * un alta hecha en otra sede antes de que la plataforma cambiara al usuario de sede. Las consultas no
     * llevan el alcance global para poder decidir también sobre piezas y categorías archivadas.
     */
    private function esLaEntradaInicialDeSuAlta(Movimiento $registrado, User $usuario): bool
    {
        $idDesguace = Acceso::desguaceId($usuario);

        return $idDesguace !== null
            && Categoria::query()->withoutGlobalScopes()->delDesguace($idDesguace)->whereKey($registrado->id_categoria)->exists()
            && Pieza::query()->withoutGlobalScopes()->whereKey($registrado->id_pieza)->where('id_usuario', $usuario->getKey())->exists()
            && Movimiento::query()->withoutGlobalScopes()
                ->where('id_pieza', $registrado->id_pieza)
                ->where('id_movimiento', '<', $registrado->getKey())
                ->doesntExist();
    }

    /**
     * Movimientos registrados con la clave: el suyo y, en una retirada de ficha con varios huecos, los
     * siguientes (clave-2, clave-3...).
     *
     * @return Collection<int, Movimiento>
     */
    private function movimientosDeLaClave(string $clave): Collection
    {
        return Movimiento::query()
            ->withoutGlobalScopes()
            ->where(fn ($consulta) => $consulta->where('clave_envio', $clave)->orWhere('clave_envio', 'like', $clave.'-%'))
            ->orderBy('id_movimiento')
            ->get();
    }

    private function movimientoYaRegistrado(string $clave): ?Movimiento
    {
        return Movimiento::query()->withoutGlobalScopes()->where('clave_envio', $clave)->first();
    }
}
