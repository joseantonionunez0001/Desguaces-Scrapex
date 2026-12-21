---
name: comprobar-inventario
description: Comprueba en solo lectura la integridad del inventario de Desguaces Scrapex (stock frente a existencias, saldos de movimientos, cantidades negativas y claves de envío). Usar al pedir comprobar inventario, verificar existencias o revisar la base de datos scrapex.
---

# Comprobar inventario

Todas las consultas se ejecutan con `database-query` de Laravel Boost, que solo permite lectura. No corrijas nada: informa de lo que encuentres y pregunta qué hacer.

## Pasos

1. Confirma la conexión con `database-connections` y la estructura con `database-schema` (filtros `piezas`, `existencias_pieza` y `movimientos`).
2. Ejecuta estas comprobaciones y da el recuento de cada una:

```sql
-- Volumen
SELECT (SELECT COUNT(*) FROM piezas WHERE deleted_at IS NULL) AS piezas_activas,
       (SELECT COUNT(*) FROM existencias_pieza) AS existencias,
       (SELECT COUNT(*) FROM movimientos) AS movimientos;

-- Stock distinto de la suma de existencias (debe dar 0 filas)
SELECT p.id_pieza, p.stock, COALESCE(SUM(e.cantidad), 0) AS suma_existencias
FROM piezas p LEFT JOIN existencias_pieza e ON e.id_pieza = p.id_pieza
GROUP BY p.id_pieza, p.stock
HAVING p.stock <> COALESCE(SUM(e.cantidad), 0);

-- Cantidades negativas (debe dar 0)
SELECT COUNT(*) AS negativas FROM movimientos WHERE cantidad < 0;

-- Existencias en cero que deberían haberse borrado (debe dar 0)
SELECT COUNT(*) AS existencias_vacias FROM existencias_pieza WHERE cantidad = 0;

-- Último saldo de cada pieza distinto de su stock (debe dar 0 filas)
SELECT m.id_pieza, m.saldo_posterior, p.stock
FROM movimientos m JOIN piezas p ON p.id_pieza = m.id_pieza
WHERE m.id_movimiento = (SELECT MAX(m2.id_movimiento) FROM movimientos m2 WHERE m2.id_pieza = m.id_pieza)
  AND m.saldo_posterior <> p.stock;
```

3. Informa en una tabla: comprobación, resultado esperado, resultado real y si cumple. No muestres datos personales; los identificadores numéricos bastan.

## Notas

- Las piezas antiguas pueden tener stock «Pendiente de ubicar» sin movimientos: no es un error.
- Con la base vacía, todas las comprobaciones dan 0 y se cumplen.
