# Scrapex: base de datos

Este Power ayuda a consultar y comprobar la base de datos de Desguaces Scrapex (MySQL o MariaDB, base `desguacetfg`; las pruebas usan SQLite en memoria). Por defecto todo es de solo lectura.

## Estructura del inventario

- `piezas`: ficha de cada pieza. `stock` es el total (suma de sus existencias). Usa borrado lógico (`deleted_at`). Claves foráneas hacia `tipo_piezas`, `modelos_vehiculo` y `users` (quien la registró).
- `existencias_pieza`: unidades de una pieza en un hueco. `id_etiqueta` nulo significa «Pendiente de ubicar». Índice único `(id_pieza, id_etiqueta)`.
- `movimientos`: historial de cada cambio de stock, con `cantidad`, `saldo_anterior`, `saldo_posterior`, usuario, huecos de origen y destino, y `clave_envio` (índice único, para que un reenvío no duplique). No se edita ni se borra.
- `registro_sistema`: auditoría de cada cambio, con la sede (`id_desguace`) en la que ocurrió.
- La sede de una pieza sale de su tipo y su categoría: `piezas.id_tipo_pieza` → `tipo_piezas.id_categoria` → `categorias.id_desguace`.
- Solo `App\Services\InventarioPiezas` escribe stock. No escribas en estas tablas por otra vía.

## Qué hacer en cada caso

- Comprobar inventario o verificar existencias: sigue la skill `comprobar-inventario`. Solo consultas `SELECT` con `database-query` de Laravel Boost.
- Migrar datos de SQLite a MySQL: sigue la skill `copiar-sqlite-a-mysql`. Escribe en la base, así que necesita autorización expresa.
- Reglas de protección de datos: lee `steering/proteccion-datos.md` antes de cualquier operación.

## Herramientas

Este Power no trae servidor MCP propio. Usa el servidor `laravel-boost` del proyecto (`.kiro/settings/mcp.json`): `database-schema` para la estructura y `database-query` (solo lectura) para los datos.
