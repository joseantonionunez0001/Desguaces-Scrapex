# Diseño: movimientos y existencias

## Piezas existentes

- `App\Services\InventarioPiezas`: único punto de escritura de stock. `darDeAlta`, `registrar` y `retirarFicha` pasan por `aplicar()`, dentro de `DB::transaction`.
- `aplicar()`: valida huecos de la sede, descuenta y suma existencias, recalcula `piezas.stock` como suma de existencias y crea el movimiento.
- `crearMovimiento()`: guarda el `Movimiento` y, desde esta sesión, el `RegistroSistema`.
- `movimientoYaRegistrado()`: idempotencia por `clave_envio` (índice único).

## Cambios de esta sesión

### Auditoría en cada cambio de stock

`crearMovimiento()` crea el `RegistroSistema` justo después del movimiento, dentro de la misma transacción. Si el movimiento falla, no queda auditoría. La sede se toma de la categoría (`Categoria::withoutGlobalScopes()`), porque es la que determina el desguace del movimiento.

Así quedan cubiertas todas las rutas de escritura: alta, movimientos desde web y API, y retirada de ficha.

## Pendiente

- La API no exige `clave_envio` (solo la web). Un reintento sin clave duplica el movimiento.
- `registrar()` devuelve una colección vacía ante una violación de unicidad, en lugar de propagar el error.
- MySQL no trata como iguales dos `NULL` en índices únicos. El índice `(id_pieza, id_etiqueta)` no protege el stock pendiente de ubicar: lo protege solo el bloqueo de la pieza.
- No hay test de concurrencia real.
