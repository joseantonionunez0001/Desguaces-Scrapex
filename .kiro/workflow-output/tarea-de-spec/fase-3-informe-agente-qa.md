# Informe del agente QA (fase 3), copia literal

Agente: `qa` (`.kiro/agents/qa.json`), lanzado con `invoke_sub_agent` el 20 y 21 de diciembre de 2026, entre las 23:48 y las 00:17. Este es el texto que devolvió el agente, sin cambios.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input. Con load_resource también se pueden cargar `tool::laravel-boost::browser-logs`, `database-connections`, `database-query`, `database-schema`, `get-absolute-url`, `last-error`, `read-log-entries`, `record-rule` y `search-docs`. No he usado ninguna de esas y el perfil QA solo permite cuatro.

Todas las pruebas afectadas pasan, salvo el fallo de `fecha_hora` que ya existía. No he encontrado bugs de la aplicación.

## 1. Aislamiento (`phpunit.xml`)
- He leído `phpunit.xml`: fija `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y `DB_URL=""`. También pone `CACHE_STORE`, `SESSION_DRIVER` y `MAIL_MAILER` en `array`, y `QUEUE_CONNECTION=sync`.
- Solo he ejecutado `php artisan test` archivo por archivo, Pint con rutas explícitas y `git diff`/`git status`. No he ejecutado nada contra `desguacetfg` ni he tocado `phpunit.xml` ni `.env`. Tampoco he leído `.env`, porque el perfil lo deniega.
- Hay una prueba indirecta de que todo corrió en SQLite. Las pruebas de intercalado buscan SQL con comillas dobles de SQLite (`insert into "movimientos"`), y las de unicidad leen las columnas del mensaje de SQLite. Las dos pasan.
- Un matiz: las `<env>` no llevan `force="true"`. Una variable `DB_*` exportada en el entorno del sistema operativo ganaría a `phpunit.xml`; las que vienen del archivo `.env` no.

## 2. Revisión de las dos pruebas adaptadas
- El `git diff` solo añade `use Illuminate\Support\Str;` y `'clave_envio' => (string) Str::uuid()` en 8 peticiones: 1 en `AutorizacionApiTest` y 7 en `AccesoPorDesguaceTest`.
- No se quita ni se cambia ninguna aserción.
- `assertJsonValidationErrors($campo)` no falla si hay errores de más. Con la clave añadida, el 422 de otra sede depende solo del campo que se prueba.
- En `test_los_formularios_rechazan_referencias_cruzadas_en_piezas_categorias_y_ubicaciones` la clave sobra, porque al cuerpo también le faltan `cantidad` e `id_etiqueta`, pero no hace daño.
- No he corregido nada.

## 3. Pruebas creadas o cambiadas

**`tests/Feature/Api/MovimientoApiTest.php`**: sustituye `test_example` por 28 pruebas. Usa `PreparaAutorizacion`, `RefreshDatabase` y factories, y bucles `foreach` como el resto del proyecto, que no usa data providers.

- **a)** Línea 195, `test_una_compra_valida_responde_201_y_guarda_movimiento_saldos_existencias_y_auditoria`.
  - Responde 201 con `success: 1`.
  - El movimiento guarda el usuario autenticado, los saldos 5→8, la clave, la categoría y la fecha.
  - El stock queda en 8, con 5 unidades pendientes y 3 en el hueco.
  - Se crea un `RegistroSistema` con la sede de la categoría y la `fecha_hora` del servidor (hora congelada).
  - Requisitos 1.1 y 1.2.
- **b)** Líneas 243 (movimientos) y 264 (piezas). Sin clave, con `"abc"`, con `12345`, con `["abc"]` y con `"<uuid>-2"` responden 422 con error solo en `clave_envio`. No cambian piezas, movimientos, registros ni stock. Tarea 2 y requisito 3.1.
- **c)** Líneas 286 (movimiento) y 306 (alta). El reenvío secuencial responde 201 con el mismo `id_movimiento` o `id_pieza`. Queda un solo movimiento y un solo registro, y el stock cambia una vez. Requisitos 1.4 y 3.2.
- **d) Tarea 5**, líneas 339, 369, 398 y 431: movimiento del mismo usuario, movimiento de otro usuario, alta del mismo usuario y alta de otro usuario.
  - Cómo se simula:
    - `DB::listen` detecta el fin de la comprobación previa de la clave y ejecuta una sola vez la operación ganadora con `app(InventarioPiezas::class)`.
    - `DB::beforeExecuting` cuenta las inserciones con la clave.
  - Qué comprueban:
    - El ganador se ejecutó 1 vez.
    - Hubo 2 intentos de inserción para 1 fila, así que la perdedora sí chocó con el índice único.
  - Mismo usuario: responde 201 con el id del ganador y deja 1 movimiento, 1 registro y el stock y las existencias cambiados una sola vez.
  - Otro usuario: responde un 422 exacto, sin datos del ganador y sin nada de la perdedora.
  - El PHPDoc explica que es una simulación determinista y no concurrencia real, y por qué.
- **e)** Claves usadas en otra operación.
  - En movimientos: otro usuario de la sede (457), otra sede (473), otra pieza (494) y otra acción (511).
  - En el alta: otro usuario (527), otra sede (548) y un movimiento que no es una entrada (570).
  - Todas comprueban con `assertExactJson` el mensaje exacto y nada más, sin ids ni datos del movimiento ajeno. No se registra nada.
- **f) Tarea 3**, líneas 596 (alta) y 624 (compra).
  - Un listener `ExistenciaPieza::creating` provoca una violación real del índice `(id_pieza, id_etiqueta)`.
  - Con `app.debug=false` la respuesta es 500 y no contiene SQL.
  - `Exceptions::fake` comprueba que la excepción reportada es `UniqueConstraintViolationException` con columnas `['id_pieza','id_etiqueta']`.
  - No queda nada nuevo. El listener se quita en un `finally`.
- **g)** Cantidades:
  - Cantidad -1 y 0 en la API (649 y 666): 422 sin registros.
  - Base de datos, insertar (691) y actualizar (712): -1 lanza `QueryException` con `movimientos_cantidad_no_negativa`, 0 funciona. Tarea 4 y requisito 4.2.
  - Retirar una ficha sin existencias (731): registra una baja de 0 y archiva la pieza.
  - El PHPDoc indica que actúan los triggers de SQLite y que el CHECK de MySQL/MariaDB no se ejecuta en esta suite.
- **h)** Autorización. Añadidas:
  - 401 sin token (756).
  - 403 para la plataforma (769).
  - 403 con el aviso para una cuenta de sede sin desguace (783).
  - 403 para un gerente que pide `retirar_ficha` (800).
  - 405 en `PUT` y `DELETE` para un administrador con permiso, con el movimiento sin cambios (821). Requisito 4.1.

  Ya cubiertas, no repetidas:
  - 403 del operario: `AutorizacionApiTest::test_operario_no_puede_registrar_movimientos_ni_tocar_piezas_o_stock` (línea 133), `::test_operario_no_accede_a_modulos_de_gestion` (146) y `AccesoPorDesguaceTest::test_un_operario_consulta_su_sede_pero_no_puede_modificar_nada` (373).
  - 404 de un movimiento de otra sede, y 405 en un movimiento ajeno: `AccesoPorDesguaceTest::test_la_ficha_de_otra_sede_por_url_directa_se_rechaza` (328).

**Roles-permisos, tarea 6**
- `tests/Feature/Auth/SpatieSeedersTest.php:54`, prueba nueva `test_sincronizar_permisos_retira_al_rol_anterior_administrador_los_permisos_que_tuviera`.
  - Prepara el rol `administrador` con todos los permisos (`givePermissionTo`).
  - `scrapex:sincronizar-permisos` termina con código 0 y deja el rol con 0 permisos.
  - Un usuario con solo ese rol tiene `getAllPermissions()` vacío y `can()` falso para los 77 permisos.
- `tests/Feature/Web/UsuariosAdminWebTest.php:547`, prueba ampliada sin quitar nada: `test_una_cuenta_sin_sede_ve_el_aviso_y_queda_bloqueada`.
  - Recorre `administrador_desguace`, `gerente` y `operario`.
  - El dashboard muestra el aviso y no enlaza vehículos ni usuarios.
  - `vehiculos.index` y `admin.usuarios.index` responden 403 con el aviso.

## 4. Comandos y resultados reales
Antes de cambiar nada, las pruebas base de la historia 3:
- `php artisan test --compact tests/Feature/Auth/SpatieSeedersTest.php --filter=test_el_rol_anterior_administrador_queda_sin_permisos` → `{"result":"passed","tests":1,"passed":1,"assertions":1}`
- Un `--filter` con `|` no llegó a ejecutarse porque el shell interpretó el `|` (`"test_rol_de_desguace_sin_sede_queda_bloqueado_con_aviso" no se reconoce como un comando`). Lo repetí por separado:
  - `...AutorizacionApiTest.php --filter=test_el_rol_anterior_administrador_no_conserva_permisos_ni_sede` → `passed`, 1/1, 3 aserciones
  - `...AutorizacionApiTest.php --filter=test_rol_de_desguace_sin_sede_queda_bloqueado_con_aviso` → `passed`, 1/1, 9 aserciones
- `...UsuariosAdminWebTest.php --filter=test_una_cuenta_sin_sede_ve_el_aviso_y_queda_bloqueada` → `passed`, 1/1, 5 aserciones

Formato:
- `vendor/bin/pint --format agent tests/Feature/Api/MovimientoApiTest.php tests/Feature/Auth/SpatieSeedersTest.php tests/Feature/Web/UsuariosAdminWebTest.php` → `{"tool":"pint","result":"passed"}`

Ejecuciones finales, después del último Pint:

| Archivo | Pruebas | Pasan | Fallan | Aserciones |
|---|---|---|---|---|
| `tests/Feature/Api/MovimientoApiTest.php` | 28 | 28 | 0 | 269 |
| `tests/Feature/Web/UsuariosAdminWebTest.php` | 30 | 30 | 0 | 200 |
| `tests/Feature/Auth/SpatieSeedersTest.php` | 15 | 15 | 0 | 193 |
| `tests/Feature/Api/AutorizacionApiTest.php` | 22 | 22 | 0 | 83 |
| `tests/Feature/Api/AccesoPorDesguaceTest.php` | 21 | 21 | 0 | 294 |
| `tests/Feature/Web/MovimientosWebTest.php` | 15 | 15 | 0 | 73 |
| `tests/Feature/Web/InventarioPiezasWebTest.php` | 11 | 11 | 0 | 131 |
| `tests/Feature/Web/PiezasWebTest.php` | 23 | 23 | 0 | 144 |
| `tests/Feature/Api/RegistroSistemaApiTest.php` | 3 | 2 | 1 (el preexistente) | 9 |

## 5. Bugs de la aplicación
Ninguno.

El fallo que ya existía, aparte: `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor` (`tests/Feature/Api/RegistroSistemaApiTest.php:52`) falla con «La fecha guardada (2025-12-20 23:14:07) no coincide con la hora del servidor.». No lo he tocado.

## 6. Limitaciones con SQLite en memoria
- **Concurrencia real:** las pruebas de la tarea 5 reproducen el orden de la carrera, no dos conexiones en paralelo. No demuestran los bloqueos del índice único hasta el commit del ganador, los deadlocks (`DeadlockException`) ni el aislamiento de MySQL/MariaDB.
- **`lockForUpdate`:** SQLite no genera `FOR UPDATE`, así que no se demuestra el bloqueo de `piezas` ni de `existencias_pieza` (requisito 2.3).
- **CHECK `movimientos_cantidad_no_negativa`:** no se ejecuta en MySQL, MariaDB ni PostgreSQL. Tampoco se prueba que el `ALTER` falle si ya hay filas negativas. Aquí actúan los triggers.
- **`unsigned`:** SQLite no lo aplica, así que no se demuestra el requisito 2.2.
- **`NULL` en índices únicos:** SQLite los trata como distintos. Por eso la prueba de la tarea 3 usa un hueco con etiqueta; el stock pendiente de ubicar sigue sin protección por índice (tarea 6, pendiente).
- **Dependencia de la forma de las consultas:** las pruebas de la tarea 5 dependen de la consulta de comprobación previa (`select` sobre `"movimientos"` con la clave como único binding) y de la inserción. Si el servicio cambia esa consulta, fallarán con «ganador ejecutado 0 veces» en lugar de pasar sin comprobar nada.
- **Mensajes de framework:** los mensajes de las reglas `required`, `string`, `uuid` y `min` no se comprueban literalmente, solo el campo con error. Los mensajes propios de la aplicación sí se comprueban exactos.

RESULTADO: VERDE
