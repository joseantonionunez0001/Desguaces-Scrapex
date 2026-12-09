# Requirements Document

## Introduction

Movimientos y existencias de piezas. Cada cambio de stock deja un movimiento y un registro de auditoría, las existencias nunca quedan negativas y la API exige clave de envío para evitar duplicados. Referencia: `app/Services/InventarioPiezas.php` y los modelos `Movimiento`, `ExistenciaPieza` y `RegistroSistema`.

## Glossary

- **Movimiento**: registro de un cambio de stock (entrada, venta, traslado, baja, etc.) con usuario, fecha y saldos.
- **Existencia**: cantidad de una pieza en un hueco concreto.
- **Hueco**: etiqueta de almacén donde se ubica una pieza.
- **Clave de envío**: identificador único que permite reenviar una operación sin duplicarla.
- **Registro de sistema**: registro de auditoría con usuario, fecha, hora y sede.

## Requirements

### Requirement 1: Cada cambio de stock queda auditado

User story: Como responsable de inventario, quiero que cada cambio de stock deje un movimiento y un registro de auditoría, para poder saber quién cambió qué y cuándo.

#### Acceptance Criteria

1. WHEN se cambia el stock de una pieza, THE SYSTEM SHALL crear un `Movimiento` con usuario, fecha, saldo anterior y saldo posterior.
2. WHEN se cambia el stock de una pieza, THE SYSTEM SHALL crear también un `RegistroSistema` con usuario, fecha y hora, y la sede de la categoría de la pieza.
3. WHEN un movimiento se rechaza (sin existencias o cantidad inválida), THE SYSTEM SHALL no crear ni movimiento ni registro, y no cambiar el stock.
4. WHEN se reenvía una operación con la misma `clave_envio`, THE SYSTEM SHALL no duplicar ni el movimiento ni el registro.

### Requirement 2: Las existencias nunca quedan negativas

User story: Como responsable de inventario, quiero que el stock nunca quede en negativo, para que el inventario mostrado coincida con lo que hay en el almacén.

#### Acceptance Criteria

1. WHEN una salida supera las existencias del hueco, THE SYSTEM SHALL rechazarla.
2. THE SYSTEM SHALL guardar `existencias_pieza.cantidad` y `piezas.stock` como enteros sin signo en base de datos.
3. WHEN se modifican existencias, THE SYSTEM SHALL bloquear la pieza y la fila de existencias (`lockForUpdate`).

### Requirement 3: La API exige clave de envío

User story: Como cliente de la API, quiero que un reintento de red no duplique un movimiento, para poder reenviar peticiones con seguridad.

#### Acceptance Criteria

1. WHEN un cliente crea un movimiento por la API, THE SYSTEM SHALL exigir `clave_envio`, igual que la web. (Pendiente.)
2. WHEN un cliente reenvía un movimiento con la misma clave, THE SYSTEM SHALL devolver el resultado anterior.

### Requirement 4: Los datos del historial no se alteran

User story: Como auditor, quiero que los movimientos no se puedan editar ni borrar, para confiar en el historial.

#### Acceptance Criteria

1. THE SYSTEM SHALL no permitir editar ni borrar movimientos.
2. THE SYSTEM SHALL no permitir valores negativos en `Movimiento.cantidad`, ni en el servicio ni en base de datos. (Pendiente en base de datos.)
