# Implementation Plan: movimientos y existencias

## Overview

Plan de implementación de la spec de movimientos y existencias: auditoría de cada cambio de stock, exigencia de clave de envío en la API, propagación de errores de unicidad, restricciones de cantidad y tratamiento del stock pendiente de ubicar. Estado a fecha de 21 de diciembre de 2026.

## Tasks

- [x] 1. Crear un `RegistroSistema` en cada cambio de stock (`InventarioPiezas::crearMovimiento`).
  - Verificación: `InventarioPiezasWebTest` (11 pruebas) incluye `test_cada_cambio_de_stock_deja_un_registro_de_auditoria_en_la_sede_de_la_categoria`. `MovimientosWebTest` (15 pruebas) pasa.
- [x] 2. Exigir `clave_envio` en la API de movimientos y de piezas (prioridad alta: evita duplicados por reintento).
  - Verificación (21-12-2026, SQLite en memoria): `MovimientoApiTest` 32/32, con `test_crear_un_movimiento_sin_una_clave_de_envio_uuid_responde_422_sin_registrar_nada` y `test_dar_de_alta_una_pieza_sin_una_clave_de_envio_uuid_responde_422_sin_registrar_nada`. `DOCUMENTACION_INVENTARIO.md` actualizado.
- [x] 3. Propagar el error de unicidad en `registrar()` en lugar de devolver colección vacía.
  - Un reenvío solo vale para la misma operación del mismo usuario y, en el alta, la entrada inicial en su sede actual (hallazgos M1, B1, I1).
  - Verificación (21-12-2026, SQLite en memoria): `MovimientoApiTest` 32/32, con `test_un_alta_que_choca_con_el_indice_unico_de_existencias_responde_500_sin_sql_ni_registros`, `test_una_compra_que_choca_con_el_indice_unico_de_existencias_responde_500_sin_sql_ni_registros`, las de claves usadas en otra operación (otro usuario, otra sede, otra pieza, otra acción, movimiento que no es entrada), las 2 de B1 y las 2 de I1. Pruebas de interfaz: `MovimientosWebTest` 18/18 y `PiezasWebTest` 26/26.
- [ ] 4. Restricción `CHECK` o tipo sin signo verificado en `movimientos.cantidad`.
  - [x] 4.1 Migración `2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table` (CHECK `cantidad >= 0` en MySQL/MariaDB/PostgreSQL; triggers en SQLite).
    - Verificación (21-12-2026, solo SQLite en memoria): `MovimientoApiTest` 32/32, con `test_la_base_de_datos_rechaza_insertar_un_movimiento_con_cantidad_negativa_y_admite_cero`, `test_la_base_de_datos_rechaza_cambiar_la_cantidad_de_un_movimiento_a_negativa_y_admite_cero` y `test_retirar_la_ficha_de_una_pieza_sin_existencias_registra_una_baja_de_cero_y_la_archiva`. No verificada en MySQL.
  - [ ] 4.2 Verificar el CHECK en MySQL/MariaDB y el `down()` (criterio 11): versión del motor, 0 filas negativas, `migrate --pretend`, aplicar con confirmación, `SHOW CREATE TABLE movimientos`. Pendiente: la migración no está aplicada en desguacetfg.
- [ ] 5. Test de reintento concurrente con la misma clave.
  - [x] 5.1 Simulación determinista del intercalado de dos envíos con la misma clave (no es concurrencia real).
    - Verificación (21-12-2026, SQLite en memoria): `MovimientoApiTest` 32/32, con `test_un_reenvio_intercalado_del_mismo_usuario_responde_201_con_el_movimiento_del_ganador`, `test_un_envio_intercalado_de_otro_usuario_con_la_misma_clave_responde_422_sin_registrar_nada`, `test_un_alta_reenviada_de_forma_intercalada_responde_201_con_la_pieza_del_ganador`, `test_un_alta_intercalada_de_otro_usuario_con_la_misma_clave_responde_422_sin_registrar_nada` y `test_un_alta_intercalada_del_mismo_usuario_en_su_sede_anterior_responde_422_sin_revelar_la_pieza_ni_registrar_nada`.
  - [ ] 5.2 Concurrencia real con dos conexiones en MySQL/MariaDB (bloqueos, `lockForUpdate`, deadlocks). Pendiente: SQLite no lo permite.
- [ ] 6. Tratar el stock pendiente de ubicar con un índice que no depende de `NULL` (decidir antes el modelo de datos).

## Task Dependency Graph

- 1 está hecha y no bloquea a nadie.
- 2 es independiente, pero conviene hacerla antes de 5.
- 3 es un prerrequisito de 5, porque el reintento concurrente necesita el error de unicidad propagado.
- 4 es independiente.
- 6 depende de una decisión sobre el modelo de datos y no debe empezar antes.

Olas de ejecución. Las tareas de una misma ola son independientes entre sí; cada ola espera a la anterior.

```json
{
  "waves": [
    { "wave": 1, "tasks": ["1", "2", "3", "4"] },
    { "wave": 2, "tasks": ["5"] },
    { "wave": 3, "tasks": ["6"] }
  ]
}
```

## Notes

- Prioridad: 2 es la de mayor impacto, porque un reintento de red sin clave duplica el movimiento.
- Las tareas 4 y 6 tocan el esquema de base de datos: necesitan migración nueva, no edición de las existentes, y confirmación antes de aplicarlas en producción.

### Pendiente tras el workflow tarea-de-spec (21-12-2026)

- Limitaciones (a) y (b) de `DOCUMENTACION_INVENTARIO.md`.
- N3: repetir una retirada de ficha da 422 en `id_pieza`. Decidir si se documenta como limitación (c) o se corrige.
- N4: ajustar la frase de `DOCUMENTACION_INVENTARIO.md:110` sobre la validación del cuerpo en un reenvío.
- I2: el reenvío no compara el cuerpo (opcional).
