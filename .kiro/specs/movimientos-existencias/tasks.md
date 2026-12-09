# Tareas: movimientos y existencias

Estado a fecha de 9 de diciembre de 2026.

- [x] 1. Crear un `RegistroSistema` en cada cambio de stock (`InventarioPiezas::crearMovimiento`).
  - Verificación: `InventarioPiezasWebTest` (11 pruebas) incluye `test_cada_cambio_de_stock_deja_un_registro_de_auditoria_en_la_sede_de_la_categoria`. `MovimientosWebTest` (15 pruebas) pasa.
- [ ] 2. Exigir `clave_envio` en la API de movimientos y de piezas (prioridad alta: evita duplicados por reintento).
- [ ] 3. Propagar el error de unicidad en `registrar()` en lugar de devolver colección vacía.
- [ ] 4. Restricción `CHECK` o tipo sin signo verificado en `movimientos.cantidad`.
- [ ] 5. Test de reintento concurrente con la misma clave.
- [ ] 6. Tratar el stock pendiente de ubicar con un índice que no depende de `NULL` (decidir antes el modelo de datos).
