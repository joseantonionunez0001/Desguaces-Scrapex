# Iteración 3: informe original del agente QA (corrección de N2)

Copia literal, sin cambios. Fuente: línea 2231 de messages.jsonl (2026-12-21T01:27:15.871Z UTC), resultado de invoke_sub_agent.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input. Con `load_resource` también se pueden cargar las herramientas de `laravel-boost` (browser-logs, database-connections, database-query, database-schema, get-absolute-url, last-error, read-log-entries, record-rule, search-docs). En esta tarea solo he cargado la skill `testing-best-practices`. No he usado ninguna herramienta de `laravel-boost` ni he leído `.env`.

## Cambio

Solo he tocado `tests/Feature/Web/PiezasWebTest.php`, en la prueba `test_el_alta_con_el_nombre_vacio_conserva_la_clave_y_no_muestra_el_aviso_de_clave`. Ahora ocupa las líneas 427-470. Su declaración ha pasado de la línea 431 a la 435 porque el PHPDoc tiene 4 líneas más.

- **431-433:** el PHPDoc describe los dos reenvíos.
- **437 y 441:** el gerente se guarda en `$gerente`, así que los tres envíos los hace el mismo usuario. Hace falta porque el reenvío de otro usuario se rechaza.
- **445-450:** las aserciones que ya tenía la prueba, sin cambios.
- **452-455:**
  - Se corrige el alta: `nombre` pasa a `'Alternador 90A'` y se mantiene la misma `$clave`.
  - Se hacen dos `POST` a `piezas.store` con `from(route('piezas.create'))` y sin seguir la redirección.
  - `$pieza = Pieza::firstOrFail()` se toma entre los dos envíos, así que es la pieza creada en el primero.
- **457-458:** `assertRedirect(route('piezas.show', $pieza))` en los dos envíos.
- **459-469:**
  - Queda una sola pieza (`assertDatabaseCount('piezas', 1)`) con `stock` 5.
  - Hay un solo movimiento (`assertDatabaseCount('movimientos', 1)`). Es la `entrada` de esa pieza con la clave K y saldo de 0 a 5, así que el stock cambió una vez.
  - Hay un solo registro en `registro_sistema`.

**Comprobación de que la prueba detecta un rechazo:** cambié temporalmente el segundo envío para que lo hiciera otro gerente. La prueba falló en la línea 458: esperaba `/piezas/1`, recibió `/piezas/crear` y mostró el error «Esta clave de envío ya se usó en otra operación…». Después revertí el cambio y comprobé que la línea 455 vuelve a usar `$gerente`.

**Límite de `InventarioPiezasWebTest.php:184-185` (sin modificar):** los dos envíos usan `assertRedirect()` sin URL y sin `from()`. Las aserciones siguientes (`:187-190`: 1 pieza, stock 5, 1 entrada) también se cumplen si el segundo envío se rechaza. Esa prueba demuestra que no hay duplicado, pero no que el reenvío se acepte. La venta de `:193-194` sigue el mismo patrón. Según el informe de seguridad, `MovimientosWebTest:320` cubre ese caso; no lo he comprobado.

## Comandos y resultados reales

`phpunit.xml:26-28` define `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y `DB_URL` vacío. No existe `.env.testing`, y en `bootstrap/cache` solo están `packages.php` y `services.php`, sin `config.php`.

| Comando | Resultado |
|---|---|
| `vendor/bin/pint --format agent tests/Feature/Web/PiezasWebTest.php` (después de editar y otra vez después de revertir) | `{"tool":"pint","result":"passed"}` las dos veces |
| `php artisan test --compact tests/Feature/Web/PiezasWebTest.php --filter=test_el_alta_con_el_nombre_vacio_conserva_la_clave_y_no_muestra_el_aviso_de_clave` | passed: 1/1, 15 aserciones, 568 ms (con el cambio temporal: 1 fallo en la línea 458) |
| `php artisan test --compact tests/Feature/Web/PiezasWebTest.php` | passed: 26/26, 175 aserciones, 4773 ms |
| `php artisan test --compact tests/Feature/Web/InventarioPiezasWebTest.php` | passed: 11/11, 131 aserciones, 2109 ms |

## Errores de la aplicación

Ninguno.

## Limitaciones

- Los dos envíos son seguidos, no simultáneos. La prueba recorre la comprobación previa de `darDeAlta()` (`app/Services/InventarioPiezas.php:47-48`) y no el `catch` de unicidad (`:65-75`). Según el informe, ese `catch` solo lo cubren las pruebas de la API. SQLite no demuestra concurrencia real.
- La prueba ya cubría que el alta conserva la clave cuando hay un error en otro campo, y ahora cubre también el reenvío. Es lo que pedía la tarea, y su PHPDoc presenta los dos comportamientos como un solo flujo.

RESULTADO: VERDE
