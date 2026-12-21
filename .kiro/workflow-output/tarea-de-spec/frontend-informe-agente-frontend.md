# Accesibilidad: informe original del agente frontend

Copia literal, sin cambios. Fuente: línea 1155 de messages.jsonl de la sesión de Kiro (resultado de invoke_sub_agent entregado a la sesión principal, 2026-12-20T21:35:45.361Z UTC). Recuperado del registro de la sesión el 21 de diciembre de 2026.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input; y estas, que se cargan con load_resource: tool::context7::query-docs, tool::context7::resolve-library-id, tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::record-rule, tool::laravel-boost::search-docs, tool::playwright::browser_click, tool::playwright::browser_close, tool::playwright::browser_console_messages, tool::playwright::browser_drag, tool::playwright::browser_drop, tool::playwright::browser_emulate_media, tool::playwright::browser_evaluate, tool::playwright::browser_file_upload, tool::playwright::browser_fill_form, tool::playwright::browser_find, tool::playwright::browser_handle_dialog, tool::playwright::browser_hover, tool::playwright::browser_navigate, tool::playwright::browser_navigate_back, tool::playwright::browser_network_request, tool::playwright::browser_network_requests, tool::playwright::browser_press_key, tool::playwright::browser_resize, tool::playwright::browser_run_code_unsafe, tool::playwright::browser_select_option, tool::playwright::browser_snapshot, tool::playwright::browser_tabs, tool::playwright::browser_take_screenshot, tool::playwright::browser_type, tool::playwright::browser_wait_for.

Los tres componentes ya cumplen la lista de comprobación y las 15 pruebas pasan. `get-absolute-url` respondió "Not connected", así que usé `http://desguaces-scrapex.test`. Solo he tocado 4 archivos: dos vistas, dos componentes y `app.css`. No he cambiado JS ni PHP. Los contrastes son medidos en Chrome con Playwright.

## Lo que corregí

1. **`resources/views/auth/dos-factores.blade.php:36`**: he añadido `inputmode="numeric"`, `pattern="[0-9]{6}"` y `maxlength="6"` al campo `codigo`. Coinciden con la regla `digits:6` del controlador. `autocomplete="one-time-code"` ya estaba.
2. **`dos-factores.blade.php:19-21`**: el `<p>` de la clave llevaba `aria-label`. ARIA no permite dar nombre a un párrafo, y si un lector lo aplicara, leería la etiqueta en lugar de la clave. He pasado el texto "Clave de configuración" a un `<p class="sr-only">` justo antes, para que al copiar la clave no se copie también.
3. **`components/tema/selector.blade.php:7`**: el interruptor tiene ahora un nombre fijo, `aria-label="Tema oscuro"`. Antes el nombre salía del texto visible y cambiaba con el estado. En tema claro se anunciaba "Tema claro, desactivado" con el tema claro activo. El texto visible y el JS siguen igual.
4. **`selector.blade.php:7`**: he cambiado `focus-visible:outline-blue-600` por `outline-current`. El foco sobre la cabecera pública daba 2,79:1 (el mínimo es 3:1). Ahora da 12:1 en la cabecera pública. En la barra del panel da 7,6:1 en claro y 9,9:1 en oscuro.
5. **`components/cookies/banner.blade.php:5` y `resources/css/app.css:77-88`**:
   - **Problema:** a 375×667 el banner tapaba al 100 % el enlace "Regístrate" cuando recibía el foco, y la página no podía desplazarse.
   - **Cambio:** he añadido `data-banner-cookies` al banner y, en `app.css`, `scroll-padding-bottom` y `padding-bottom` de 14rem mientras el banner está visible.
   - **Resultado:** 0 % tapado a 375×667 y a 320×568. Es solo CSS, así que funciona sin JS.
   - **Efecto secundario:** mientras no se elige, queda un hueco de 14rem al final de la página.
6. **`app.css:181-184`**: en tema oscuro, el foco de "Rechazar todas" (2,79:1) y de "Aceptar todas" (1,41:1) pasa a 8,11:1. El cambio afecta a todos los `x-ui.button` en oscuro.
7. **`app.css:186-193`**: en tema oscuro, el borde de los campos `.erp-input` pasa de 1,41:1 a 3,07:1 y el foco de 2,79:1 a 5,75:1. Los campos con error siguen en rojo (3,84:1).
8. **`app.css:195-197`**: en tema oscuro, el borde del banner tenía el mismo color que su fondo. Ahora tiene 3,75:1 contra la página.

## Lo que revisé y estaba bien

- **Campo del código:** `x-form.input` genera el mismo `id` en el campo y en `label for`. El error aparece debajo del campo, con `aria-invalid` y `aria-describedby`, y en español (mensajes de `DosFactoresController`). El componente usa `$errors->first()`, que hace lo mismo que `@error`. No lo cambié porque es un componente compartido.
- **Banner:** se expone como región "Usamos cookies". Los botones son nativos y se alcanzan con Tab. En tema claro, el foco da 5,25:1 y 10,37:1, y el texto 10,4:1 (14,6:1 en oscuro).
- **Tema en `app.js`:** `aria-checked` se actualiza al cargar y al pulsar, y la tecla Espacio alterna el tema. La elección se guarda en `scrapex-tema` y se mantiene al recargar. No hay errores en consola.

## Instantánea de Playwright en `/login`

- **Antes:** `switch "Tema claro"`, que pasa a `switch "Tema oscuro" [checked]` al pulsarlo. El banner aparece como `region "Usamos cookies"` con un título h2 y sus dos botones.
- **Después:** `switch "Tema oscuro"` en claro y `switch "Tema oscuro" [checked]` en oscuro, también tras recargar. El banner no cambia.
- **Doble factor:** no pude abrir la página porque necesita sesión. La revisé por código y comprobé en la vista compilada que los atributos nuevos llegan al campo.

## Pruebas

- La primera ejecución falló: la shell tomó `|` como tubería ("CookiesConsentimientoTest no se reconoce como un comando…").
- La repetí con el filtro entre comillas simples y dobles: `--filter '"DosFactoresTest|CookiesConsentimientoTest|TemaVisualTest"'`. Resultado: **15 pruebas, 15 correctas, 56 aserciones, 3,3 s**.
- `npm run build` terminó bien y ejecuté `php artisan view:clear`.

## Pendiente (fuera de mis carpetas o de estos componentes)

- **Idioma de la página:** `/login` tiene `<html lang="en">` aunque está en español, porque la app usa el idioma `en` (WCAG 3.1.1). Lo debe corregir el perfil backend con `APP_LOCALE=es`.
- **Cabecera a 320 px:** la cabecera de `layouts/guest.blade.php` se sale 49 px por la derecha. Se puede corregir con `flex-wrap` y `min-h-16`.
- **Bordes en claro:** el borde de `.erp-input` tiene 1,49:1 en tema claro. No lo cambié porque afecta a todos los formularios.
- **Nombre del interruptor:** en tema claro, el texto visible "Tema claro" no coincide con el nombre "Tema oscuro", lo que afecta al control por voz (WCAG 2.5.3). Lo ideal sería un texto visible fijo, pero eso cambia textos existentes.
- **Ramas:** `DOCUMENTACION_VISTAS.md` marca `app.css` como base compartida. Si las otras ramas siguen separadas, hay que llevar este cambio a todas.
