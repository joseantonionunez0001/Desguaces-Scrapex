# Iteración 2: informe original del agente QA (verificación de B1, I1 e I3)

Copia literal, sin cambios. Fuente: línea 2071 de messages.jsonl (2026-12-21T01:00:11.149Z UTC), resultado de invoke_sub_agent con el agente qa.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input

Las 10 pruebas pedidas están escritas y pasan contra el código corregido. No he encontrado ningún bug en las correcciones de B1, I1 e I3.

## 1. Aislamiento

- `phpunit.xml:26-28` define `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y `DB_URL=""`.
- No existen `.env.testing` ni `bootstrap/cache/config.php`.
- `DB_CONNECTION`, `DB_DATABASE` y `DB_URL` están vacías en el proceso.
- `php artisan test` borra las variables de `.env` antes de lanzar PHPUnit (`vendor/nunomaduro/collision/src/Adapters/Laravel/Commands/TestCommand.php:340-354`).
- Las seis clases ejecutadas usan `RefreshDatabase`.
- No he ejecutado nada contra `desguacetfg`.

## 2. Archivos

- He modificado `tests/Feature/Api/MovimientoApiTest.php`, `tests/Feature/Web/MovimientosWebTest.php` y `tests/Feature/Web/PiezasWebTest.php`.
- He creado `tests/Support/LeeFormularios.php`.
- No he cambiado ninguna prueba existente. Los hashes de `InventarioPiezas.php`, de las dos vistas y de `phpunit.xml` son los mismos al empezar y al terminar.

## 3. Pruebas nuevas

| # | Prueba | Línea | Verifica |
|---|---|---|---|
| 1 | `test_reenviar_la_clave_de_un_alta_hecha_en_la_sede_anterior_responde_422_sin_revelar_la_pieza_ni_registrar_nada` | `MovimientoApiTest.php:608` | B1, comprobación previa (condición de sede) |
| 2 | `test_un_alta_intercalada_del_mismo_usuario_en_su_sede_anterior_responde_422_sin_revelar_la_pieza_ni_registrar_nada` | `MovimientoApiTest.php:635` | B1, `catch` (2 intentos de inserción, 422, ninguna fila en B) |
| 3 | `test_el_alta_con_la_clave_de_una_entrada_posterior_sobre_una_pieza_existente_responde_422_sin_registrar_nada` | `MovimientoApiTest.php:667` | I1, entrada inicial (1 pieza, 2 movimientos, 2 registros, stock 5) |
| 4 | `test_el_alta_con_la_clave_de_la_primera_entrada_de_una_pieza_registrada_por_otro_usuario_responde_422_sin_registrar_nada` | `MovimientoApiTest.php:695` | I1, `piezas.id_usuario` |
| 5 | `test_una_clave_usada_en_otra_operacion_muestra_el_aviso_y_el_reintento_con_la_clave_nueva_registra_la_venta` | `MovimientosWebTest.php:271` | I3, clave ya usada |
| 6 | `test_un_formulario_caducado_muestra_el_aviso_y_lleva_una_clave_nueva` | `MovimientosWebTest.php:299` | I3, sin clave y con `abc` |
| 7 | `test_un_error_en_otro_campo_conserva_la_clave_y_el_doble_envio_corregido_registra_un_solo_movimiento` | `MovimientosWebTest.php:320` | I3, se mantiene K |
| 8 | `test_el_alta_con_una_clave_ya_usada_muestra_el_aviso_antes_del_boton_y_lleva_una_clave_nueva_sin_crear_la_pieza` | `PiezasWebTest.php:407` | I3 en el alta |
| 9 | `test_el_alta_con_el_nombre_vacio_conserva_la_clave_y_no_muestra_el_aviso_de_clave` | `PiezasWebTest.php:431` | I3, se mantiene K |
| 10 | `test_el_formulario_de_edicion_no_lleva_clave_de_envio_ni_su_aviso` | `PiezasWebTest.php:470` | I3, edición |

Cómo están hechas:

- **Cambio de sede (pruebas 1 y 2):** uso la ruta real `PUT /api/usuarios/{id}/desguace`, con el helper `cambiarDeSedeYVolverAAutenticarse` (`MovimientoApiTest.php:198`).
  - Es el procedimiento que describe B1 y revoca los tokens, así que después hago `Sanctum::actingAs($usuario->fresh())`.
  - El helper comprueba el 200 y que `data.id_desguace` es la sede B. Actualizar `id_desguace` a mano se saltaría ese procedimiento.
  - En la prueba 2, el ganador usa el modelo cargado antes del cambio, que sigue en A.
- **Prueba 4:** la pieza la registra otro gerente de la misma sede (`Pieza::factory()->for(..., 'usuario')`). Así solo falla la condición de `piezas.id_usuario`.
- **Lectura del HTML:** el trait `LeeFormularios` tiene `valorDelCampo` (:21), `opcionElegida` (:31), `textoDeLosAvisos` (:41) y `assertClaveDeEnvioNueva` (:55).
  - Usa DOMDocument con XPath, porque para comprobar que el mensaje está «dentro de un `role="alert"`» hay que mirar la estructura del HTML.
  - No uso `Dom\HTMLDocument` porque es de PHP 8.4 y `composer.json` admite `^8.3`.
- **Archivo de las pruebas 8 a 10:** las pongo en `PiezasWebTest`, que es el que ya tiene las pruebas de los formularios de alta y de edición.

## 4. Comandos y resultados

- `vendor/bin/pint --format agent tests/Support/LeeFormularios.php tests/Feature/Api/MovimientoApiTest.php tests/Feature/Web/MovimientosWebTest.php tests/Feature/Web/PiezasWebTest.php` → `passed`. Después lo repetí sobre `PiezasWebTest.php` → `passed`.
- `php artisan test --compact tests/Feature/Api/MovimientoApiTest.php` → passed, 32/32, 311 aserciones.
- `php artisan test --compact tests/Feature/Web/MovimientosWebTest.php` → passed, 18/18, 111 aserciones.
- `php artisan test --compact tests/Feature/Web/PiezasWebTest.php`:
  - **Primeras dos ejecuciones: 25/26.** Fallaba mi prueba 10, por un error mío y no de la aplicación.
  - La sesión usa `serialization => 'json'` (`config/session.php:231`). Con esa opción, unos errores que se meten con `withSession`, o que se leen con `assertSession*` entre dos peticiones, llegan vacíos a la petición siguiente. La prueba se habría quedado en verde sin comprobar nada.
  - La corregí: un alta rechazada deja el error de clave en la sesión y `assertViewHas('errors', …)` confirma que la vista de edición lo recibe.
  - **Ejecución final: passed, 26/26, 166 aserciones.**
- `php artisan test --compact tests/Feature/Web/InventarioPiezasWebTest.php` → passed, 11/11, 131 aserciones.
- `php artisan test --compact tests/Feature/Api/AccesoPorDesguaceTest.php` → passed, 21/21, 294 aserciones.
- `php artisan test --compact tests/Feature/Api/RegistroSistemaApiTest.php` → failed, 2/3. Solo falla la prueba preexistente (ver más abajo).

**Comprobación contra la regla anterior (B1 e I1):**
- Con un archivo temporal, ejecuté `MovimientoApiTest` contra una subclase del servicio con la regla de antes de la corrección: bastaba una entrada del mismo usuario.
- Resultado: 28/32. Fallan exactamente las pruebas 1 a 4, con «Expected response status code [422] but received 201».
- En la prueba 2, las aserciones de la carrera (2 inserciones) pasaron antes del fallo, así que pasó por el `catch`.
- Borré ese archivo y otro temporal de diagnóstico de la sesión. No queda ninguno.

## 5. Bugs encontrados

Ninguno.

**Fallo preexistente, aparte:** `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor` (`tests/Feature/Api/RegistroSistemaApiTest.php:52`) falla con «La fecha guardada (2025-12-21 00:57:12) no coincide con la hora del servidor». Según la auditoría, la causa está en `RegistroSistemaApiController.php:39` y `:44`. Lo corrige backend y queda fuera de esta tarea.

## 6. Limitaciones

- La prueba 2 es una simulación determinista con SQLite en memoria, no concurrencia real. `lockForUpdate` no tiene efecto en SQLite.
- La comprobación contra el código anterior solo la hice para B1 e I1. Para I3 no ejecuté las pruebas contra las vistas antiguas.
  - Con las vistas antiguas, el campo oculto llevaría K o `abc` y el mensaje no estaría en el aviso, así que las pruebas 5, 6 y 8 fallarían.
  - Las pruebas 7, 9 y 10 vigilan los casos que no deben cambiar, y también pasarían con las vistas antiguas.
- No he probado en navegador, porque no hay Dusk.
- No cubro los casos abiertos (a) y (b) del informe de backend. Están documentados como aceptados y no forman parte de esta iteración.

RESULTADO: VERDE
