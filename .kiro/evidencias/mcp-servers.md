# Apartado 4: servidores MCP

- **Fecha:** 21 de diciembre de 2026.
- **Rama:** `Jose-Antonio`.

Cada resultado viene de una llamada real a una herramienta MCP. Ningún resultado de terminal se presenta como evidencia MCP. A los servicios externos no se ha enviado código, datos personales ni secretos.

| Servidor | Estado |
|---|---|
| Context7 | Demostrado |
| Playwright | Demostrado |
| Laravel Boost | Demostrado, después de reconectarlo en el panel MCP de Kiro |

## 1. Context7

**Finalidad:** consultar documentación oficial y actualizada de librerías, para que el agente no se invente APIs.

**Configuración:** está en los perfiles `.kiro/agents/backend.json` y `.kiro/agents/frontend.json`, en `mcpServers`. Es un servidor remoto, sin clave de API. No hay secretos.

```json
"context7": { "url": "https://mcp.context7.com/mcp" }
```

**Quién lo invocó:** el agente `frontend`, desde `invoke_sub_agent`.

**Herramientas invocadas:**
1. `resolve-library-id` con `{"libraryName": "laravel", "query": "Laravel database transactions DB::transaction attempts retry exception"}`. Devolvió `/laravel/docs`, la documentación oficial (13 513 fragmentos).
2. `query-docs` con `{"libraryId": "/laravel/docs", "language": "PHP", "query": "Database transactions with DB::transaction: attempts argument for retrying on deadlock, and what happens when an exception is thrown inside the closure"}`.

Solo se envió esa pregunta genérica, sin código del proyecto.

**Resultado real** (fuente: `laravel/docs`, rama 13.x, `database.md`):
- `DB::transaction(closure)` hace commit si el closure termina bien.
- Si salta una excepción dentro del closure, hace rollback automático y la relanza.
- El argumento `attempts` indica cuántas veces se reintenta la transacción si hay un deadlock. Por defecto es 1.

**Relación con el proyecto:** en `app/Http/Controllers/Web/UsuarioController.php`, `store` y `update` envuelven en `DB::transaction` el guardado de la cuenta, `syncRoles` y, en `update`, `revocarAccesos`.
- Si falla cualquier paso, no queda una cuenta a medias. Es la tarea 4 de roles-permisos, que verifican las 3 pruebas de rollback de `UsuariosAdminWebTest`.
- No pasan `attempts`, así que un deadlock no se reintenta.
- La autorización se comprueba fuera del closure, antes de escribir.

**Utilidad:** sirve para comprobar, con la documentación de la versión instalada (Laravel 13), que el diseño de las transacciones es correcto. También detectó una mejora posible: usar `attempts` cuando se ejecute sobre MySQL con concurrencia real.

## 2. Playwright

**Finalidad:** controlar un navegador real (Chrome) para revisar páginas y su accesibilidad.

**Configuración:** está en `.kiro/agents/frontend.json`, en `mcpServers`. Usa `@playwright/mcp` 0.0.88, en modo headless y aislado. No hay secretos.

```json
"playwright": {
  "command": "npx",
  "args": ["-y", "@playwright/mcp@0.0.88", "--browser", "chrome", "--headless", "--isolated", "--ignore-https-errors", "--output-dir", "storage/app/playwright"]
}
```

**Quién lo invocó:** el agente `frontend`.

**Herramientas invocadas:** `browser_navigate` con `{"url": "http://desguaces-scrapex.test/login"}`, después `browser_snapshot` y después `browser_close`. No se inició sesión.

**Resultado real:** la página tiene el título «Login · Desguaces Scrapex». Su árbol de accesibilidad es:
- `banner`
  - enlace «Desguaces Scrapex»
  - `navigation "Acceso"`, con `switch "Tema oscuro"` y los enlaces «Login» y «Register»
- `main`
  - `heading` de nivel 1 «Iniciar sesión»
  - `textbox "Correo electrónico"` (obligatorio, con el foco)
  - `textbox "Contraseña"` (obligatorio)
  - `checkbox "Recordarme en este equipo"`
  - `button "Entrar"`
  - enlace «Regístrate»
- `contentinfo`
- `region "Usamos cookies"`, con un `heading` de nivel 2 y los botones «Rechazar todas» y «Aceptar todas»

La instantánea se guardó en `storage/app/playwright/`, que git ignora.

**Utilidad:** confirma en el navegador lo que corrigió el agente frontend:
- el interruptor de tema expone `role="switch"` con nombre fijo;
- el banner de cookies es una región con nombre;
- todos los campos tienen etiqueta.

Hay dos detalles que mejorar: el estado `aria-checked` no aparece en la instantánea, y los enlaces «Login» y «Register» siguen en inglés.

## 3. Laravel Boost

**Finalidad:** dar acceso a la aplicación Laravel: esquema de la base de datos, consultas de solo lectura, logs, rutas y documentación por versión.

**Configuración:** está en `.kiro/settings/mcp.json`, y la misma configuración está en `.mcp.json`. La conexión la toma de `.env`, que no se reproduce aquí. No hay secretos.

```json
"laravel-boost": { "command": "php", "args": ["artisan", "boost:mcp"] }
```

**Quién lo invocó:** la sesión principal de Kiro, directamente.

**Herramienta invocada:** `database-schema`, que es de solo lectura. Se llamó dos veces:
1. `{"filter": "piezas", "include_column_details": true}`
2. `{"filter": "movimientos", "include_column_details": true}`

**Resultado real** (motor `mysql`, base `desguacetfg`):
- **`piezas`:** el filtro también devolvió `tipo_piezas`, porque busca por subcadena.
  - `stock` y `stock_minimo` son `int(10) unsigned`.
  - `precio` es `decimal(10,2)`.
  - Tiene `deleted_at`, es decir, borrado lógico.
  - Tiene 3 claves foráneas con `restrict`: hacia `tipo_piezas`, `modelos_vehiculo` y `users`.
  - `check_constraints` está vacío.
- **`movimientos`:**
  - `cantidad` es `int(11)` con signo.
  - `saldo_anterior` y `saldo_posterior` son `int(10) unsigned`.
  - `clave_envio` es `varchar(64)` y tiene un índice único, `movimientos_clave_envio_unique`.
  - Tiene 5 claves foráneas con `restrict`: hacia `categorias`, `piezas`, `users` y dos hacia `etiquetas` (origen y destino).
  - `check_constraints` y `triggers` están vacíos.

**Utilidad para el proyecto:** compara el esquema real de MySQL con lo que exigen las specs, sin escribir SQL y sin modificar datos.
- **Confirma una premisa del proyecto:** existe el índice único de `clave_envio`. Sobre él se apoya la idempotencia de las tareas 3 y 5 de movimientos-existencias.
- **Confirma con datos reales que la tarea 4.2 sigue pendiente:**
  - `movimientos.cantidad` es con signo;
  - todavía no hay ninguna restricción `CHECK`;
  - la migración `2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table` no está aplicada.

  Las pruebas de la restricción solo se han hecho en SQLite.
- **Uso después de aplicar esa migración** (necesita confirmación): repitiendo esta misma consulta, `movimientos_cantidad_no_negativa` debería aparecer en `check_constraints`.

**Incidencia durante la demostración:**
- **Fallo inicial:** las dos primeras llamadas de la sesión devolvieron `Not connected`.
- **Diagnóstico:**
  - el servidor respondía bien a un `initialize` de MCP lanzado a mano por stdio;
  - lo que estaba caído era la conexión que Kiro mantiene abierta.
- **Solución:** el usuario la reconectó desde el panel MCP Servers de Kiro. No se cambió ninguna configuración ni ningún dato de la aplicación.
