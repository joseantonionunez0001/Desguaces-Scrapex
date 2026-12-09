# Requisitos: movimientos y existencias

Referencia: `app/Services/InventarioPiezas.php`, modelos `Movimiento`, `ExistenciaPieza` y `RegistroSistema`.

## Historia 1. Cada cambio de stock queda auditado

Criterios de aceptación:

1. Cada cambio de stock crea un `Movimiento` con usuario, fecha, saldo anterior y saldo posterior.
2. Cada cambio de stock crea también un `RegistroSistema` con usuario, fecha y hora, y la sede de la categoría de la pieza.
3. Un movimiento rechazado (sin existencias, cantidad inválida) no crea ni movimiento ni registro, y no cambia el stock.
4. Un reenvío con la misma `clave_envio` no duplica ni el movimiento ni el registro.

## Historia 2. Las existencias nunca quedan negativas

Criterios de aceptación:

1. Una salida mayor que las existencias del hueco se rechaza.
2. `existencias_pieza.cantidad` y `piezas.stock` son sin signo en base de datos.
3. Las operaciones bloquean la pieza y la fila de existencias (`lockForUpdate`).

## Historia 3. El API exige clave de envío

Criterios de aceptación:

1. La API exige `clave_envio` en cada movimiento, igual que la web. (Pendiente.)
2. Un reintento de red con la misma clave devuelve el resultado anterior.

## Historia 4. Los datos del historial no se alteran

Criterios de aceptación:

1. Los movimientos no se editan ni se borran.
2. `Movimiento.cantidad` no admite valores negativos ni en servicio ni en base de datos. (Pendiente en base de datos.)
