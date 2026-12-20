# Implementation Plan: movimientos y existencias

## Overview

Plan de implementación de la spec de movimientos y existencias: auditoría de cada cambio de stock, exigencia de clave de envío en la API, propagación de errores de unicidad, restricciones de cantidad y tratamiento del stock pendiente de ubicar. Estado a fecha de 9 de diciembre de 2026.

## Tasks

- [x] 1. Crear un `RegistroSistema` en cada cambio de stock (`InventarioPiezas::crearMovimiento`).
  - Verificación: `InventarioPiezasWebTest` (11 pruebas) incluye `test_cada_cambio_de_stock_deja_un_registro_de_auditoria_en_la_sede_de_la_categoria`. `MovimientosWebTest` (15 pruebas) pasa.
- [ ] 2. Exigir `clave_envio` en la API de movimientos y de piezas (prioridad alta: evita duplicados por reintento).
- [ ] 3. Propagar el error de unicidad en `registrar()` en lugar de devolver colección vacía.
- [ ] 4. Restricción `CHECK` o tipo sin signo verificado en `movimientos.cantidad`.
- [ ] 5. Test de reintento concurrente con la misma clave.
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
