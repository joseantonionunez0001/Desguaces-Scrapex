# Iteración 2: informe original del agente frontend (corrección de I3)

Copia literal, sin cambios. Fuente: línea 1944 de messages.jsonl (2026-12-21T00:31:50.690Z UTC), resultado de invoke_sub_agent.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input; se pueden cargar con load_resource: tool::context7::query-docs, tool::context7::resolve-library-id, tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::record-rule, tool::laravel-boost::search-docs, tool::playwright::browser_click, tool::playwright::browser_close, tool::playwright::browser_console_messages, tool::playwright::browser_drag, tool::playwright::browser_drop, tool::playwright::browser_emulate_media, tool::playwright::browser_evaluate, tool::playwright::browser_file_upload, tool::playwright::browser_fill_form, tool::playwright::browser_find, tool::playwright::browser_handle_dialog, tool::playwright::browser_hover, tool::playwright::browser_navigate, tool::playwright::browser_navigate_back, tool::playwright::browser_network_request, tool::playwright::browser_network_requests, tool::playwright::browser_press_key, tool::playwright::browser_resize, tool::playwright::browser_run_code_unsafe, tool::playwright::browser_select_option, tool::playwright::browser_snapshot, tool::playwright::browser_tabs, tool::playwright::browser_take_screenshot, tool::playwright::browser_type, tool::playwright::browser_wait_for, y las skills crud-completo, deploying-to-cloud, infer-conventions, laravel-best-practices, tailwindcss-development y testing-best-practices.

El perfil `frontend.json` bloquea todas las herramientas de laravel-boost salvo browser-logs, get-absolute-url y search-docs. He cargado la skill `tailwindcss-development` y `search-docs`, que respondió «Not connected». No existe `.ai/rules`. No he leído `.env`.

He corregido I3 en las dos vistas y las tres pruebas pasan. Ninguna prueba cubre todavía el caso con error, así que ese comportamiento está sin verificar.

## Los controladores (leídos, sin cambios)

- **Movimientos:** `MovimientoController::create` (`app/Http/Controllers/Web/MovimientoController.php:67-93`) genera `'claveEnvio' => (string) Str::uuid()` en la línea 90 cada vez que muestra el paso 2. El paso 1 no tiene clave ni campo oculto.
- **Piezas:** `PiezaController::create` (`app/Http/Controllers/Web/PiezaController.php:62-69`) la genera en la línea 66. `edit()` no la pasa, y `_form` solo pinta el campo en el alta.
- **Redirección:** ningún Form Request cambia la redirección. Un 422 vuelve al GET del formulario y `create()` genera una clave nueva.

## Cambios

- **`resources/views/movimientos/create.blade.php:44`:** el campo oculto usa ahora `$errors->has('clave_envio') ? $claveEnvio : old('clave_envio', $claveEnvio)`. Amplié el comentario en las líneas 40-43.
- **`resources/views/movimientos/create.blade.php:12-18`:** el aviso de errores que ya existía (`x-ui.alert type="error"`, con `role="alert"`) mantiene «Revisa los campos marcados: hay datos que no son válidos.». Debajo añade, con `@error('clave_envio')`, un `<p class="mt-1 font-medium">` con el mensaje del servidor.
- **`resources/views/piezas/_form.blade.php:20`:** la misma expresión en el campo oculto, que solo existe en el alta. Comentario en las líneas 16-19.
- **`resources/views/piezas/_form.blade.php:64-69`:** aviso nuevo `x-ui.alert type="error"` con `@error('clave_envio')`. Solo sale en el alta, justo antes de `x-form.actions` (línea 71). Esta pantalla no tenía ningún aviso general de errores.

No he tocado componentes compartidos, CSS, JS, PHP fuera de Blade, ni los demás campos y su `old()`. No hace falta `npm run build`: `mt-1` y `font-medium` ya se usan en `components/form/input.blade.php`.

## Por qué cierran I3

- **Antes:** después de un 422 en `clave_envio`, `old()` devolvía la clave rechazada y cada reintento la volvía a enviar.
- **Ahora, con error en la clave:** el campo lleva la clave que `create()` acaba de generar, así que el siguiente envío sale con una clave sin usar. Sirve para los dos mensajes:
  - «Esta clave de envío ya se usó en otra operación…» (`app/Services/InventarioPiezas.php:377`).
  - «El formulario ha caducado…» (`MovimientoRequest.php:110-111` y `GuardarPiezaRequest.php:151-152`).
- **Con errores solo en otros campos:** se mantiene la clave anterior, así que un doble clic o un reenvío de la misma operación sigue sin duplicar nada.
- **El mensaje:** sale tal cual llega del servidor, escapado con `{{ }}`, dentro de un `role="alert"`. Antes, en movimientos solo se veía el texto genérico y en el alta de piezas no se veía nada.

## Resultado de las pruebas

`php artisan view:clear` respondió «Compiled views cleared successfully». Ejecuté cada archivo por separado:

| Archivo | Resultado |
|---|---|
| `tests/Feature/Web/MovimientosWebTest.php` | 15/15, 73 aserciones |
| `tests/Feature/Web/PiezasWebTest.php` | 23/23, 144 aserciones |
| `tests/Feature/Web/InventarioPiezasWebTest.php` | 11/11, 131 aserciones |

`app/Services/InventarioPiezas.php` cambió durante la sesión: otro perfil lo está editando. El mensaje de clave usada pasó de la línea 372 a la 377 y apareció `esLaEntradaInicialDeSuAlta`. Repetí las tres pruebas después y dieron el mismo resultado. `git diff --check` no muestra avisos.

Estas pruebas solo pintan los formularios sin errores (comprueban `name="clave_envio"`). Confirman que las vistas compilan y que el caso normal sigue igual, pero no ejecutan el caso con error. Tampoco lo he probado en el navegador, porque no tengo credenciales de la aplicación.

## Pruebas que debería añadir QA

Se puede seguir el patrón `from(...)->followingRedirects()->post(...)` que ya usan `InicioAutenticacionDashboardWebTest.php:117-121` y `CategoriasWebTest.php:199-203`, leyendo el `value` del campo `name="clave_envio"` en el HTML.

**En `MovimientosWebTest`:**
1. **Clave usada en otra operación:** registrar una compra con la clave K y después enviar una venta con K desde la URL del paso 2.
   - Debe verse «Esta clave de envío ya se usó en otra operación…» dentro de `role="alert"`.
   - El campo oculto debe llevar un UUID distinto de K, y la acción y la cantidad deben conservar su valor.
   - Un envío con la clave nueva registra la venta: 2 movimientos y el stock cambia.
2. **Formulario caducado:** enviar sin `clave_envio` y con `abc`. Debe verse «El formulario ha caducado…» y el campo oculto debe llevar un UUID nuevo.
3. **Error en otro campo:** enviar K con `cantidad` 0. El campo sigue con K y no aparece el mensaje de clave. Después, dos envíos válidos con K crean un solo movimiento.

**En `PiezasWebTest` o `InventarioPiezasWebTest`:**
4. **Alta con clave ya usada:** por ejemplo, con un movimiento de otro usuario que tenga la clave K.
   - El mensaje aparece antes del botón «Registrar pieza» (`assertSeeInOrder`).
   - El campo oculto lleva un UUID nuevo y `nombre` conserva su valor.
   - No se crea ninguna pieza.
5. **Alta caducada:** igual que la prueba 2.
6. **Alta con `nombre` vacío:** se mantiene K y no aparece el aviso de clave.
7. **Edición:** no hay `name="clave_envio"` ni aviso de clave.

## Para backend (fuera de mi perfil)

- **Texto del mensaje de clave usada:** dice «Vuelve a abrir el formulario o genera una clave nueva». En la web ya basta con volver a enviar, y «genera una clave nueva» está pensado para la API. Un texto propio para la web se cambia en `app/`.
- **Falta `clave_envio.string`:** ni `MovimientoRequest` ni `GuardarPiezaRequest` tienen un mensaje en español para esa regla. Si alguien manipula el formulario y envía un array, el aviso mostraría el mensaje por defecto de Laravel, que no está en español.
