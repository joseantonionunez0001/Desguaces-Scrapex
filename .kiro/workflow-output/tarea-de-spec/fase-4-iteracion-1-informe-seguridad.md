# Fase 4, iteración 1: informe original del agente seguridad-auditoria

Copia literal, sin cambios. Fuente: línea 1852 de messages.jsonl (2026-12-21T00:17:25.813Z UTC), resultado de invoke_sub_agent con el agente seguridad-auditoria.

---

Herramientas disponibles: list_directory, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, file_search, grep_search, read_code, load_resource, tool_call, report_progress, user_input; se pueden cargar con load_resource: tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::record-rule y tool::laravel-boost::search-docs, además de las skills crud-completo, deploying-to-cloud, infer-conventions, laravel-best-practices, tailwindcss-development y testing-best-practices.

He cargado `database-schema`, que respondió «Not connected», y las skills `laravel-best-practices` y `testing-best-practices`. No he usado `database-query` ni he leído `.env`.

## 1. Fuentes leídas

- **Criterios:** los 21 son los **originales**, de `fase-1-criterios-seguridad.md`. Coinciden con la sección CRITERIOS de `fase-1-informe-agente-seguridad.md`.
- **Specs:** `requirements.md`, `design.md` y `tasks.md` de `movimientos-existencias`, `roles-permisos` y `aislamiento-desguace`.
- **Steering:** `seguridad.md`, `api-convenciones.md` y `coding-standards.md`.
- **Evidencias:** todas las de la lista: fase 2, frontend, fase 3 y su testdox, fase 3b y su verificación. También `fase-3-informe-agente-qa.md` y las fotos de estado y de `desguacetfg` de las fases 3 y 4.
- **Código:** `git status --porcelain --untracked-files=all`, `git diff` de cada archivo y lectura completa de la migración, `MovimientoApiTest.php`, el script y los cuatro JSON de agentes. Como contexto, también `AdministracionDesguaces`, `ExisteEnMiSede`, `Movimiento`, `GuardarUsuarioRequest`, `bootstrap/app.php`, las vistas web de movimientos y piezas y `RegistroSistemaApiController`.
- **Comandos:**
  - `route:list` de api, movimientos, piezas, login y registro-sistema;
  - `config:show` de `cors`, `session`, `sanctum` y `auth`;
  - `git log` y `git show` (solo nombres de archivo, sin contenido);
  - `composer audit` y `npm audit --omit=dev`.

## 2. Criterios

| # | Estado | Evidencia |
|---|---|---|
| 1 | Cumple | `MovimientoApiTest:243` y `:264`: 422 solo en `clave_envio`. No se crea pieza, movimiento ni registro, y el stock no cambia. |
| 2 | Cumple | `['required','string','uuid']` en `MovimientoApiController.php:63` y `PiezaApiController.php:65`. Sin fallback (`:85` y `:75`). Se prueban `"abc"`, un entero, un array y `<uuid>-2`. |
| 3 | Cumple | `InventarioPiezas.php:366-368` exige el mismo usuario, la misma acción y la misma pieza. `MovimientoApiTest:286` y `:306`: 201 con el mismo id, 1 movimiento, 1 registro y el stock cambia una vez. |
| 4 | Cumple parcialmente | Otro usuario, otra sede, otra pieza y otra acción dan 422 con cuerpo exacto, en la comprobación previa y en el catch (`:369`, `:431`, `:457-570`). En el alta, el mismo usuario después de cambiar de sede recibe 201 (B1). |
| 5 | Cumple | La búsqueda `clave_envio.*opcional` en `DOCUMENTACION_INVENTARIO.md` y `Api/*.php` no da resultados (comprobado por mí). |
| 6 | Cumple | Relanzan la excepción `InventarioPiezas.php:64-73` y `:128-136`. Las pruebas `:596` y `:624` provocan una violación real del índice `(id_pieza, id_etiqueta)` y comprueban la excepción reportada. |
| 7 | Cumple | Las mismas pruebas: 500 sin SQL con `app.debug=false`, sin filas nuevas y sin cambio de stock. En producción depende de `APP_DEBUG`. |
| 8 | Cumple | La migración es nueva. `down()` está en `:48-58` (`drop constraint` en `:57`). Las migraciones antiguas no cambian. El `down()` no se ha ejecutado. |
| 9 | Cumple | `MovimientoApiTest:691` y `:712`: con -1 salta `QueryException` y 0 se acepta, con los triggers de SQLite en la suite estándar. |
| 10 | Cumple | `MovimientoApiTest:731`: baja de 0 y pieza archivada (`InventarioPiezas.php:169`). |
| 11 | No verificable en esta fase | La migración sigue `Pending` en `desguacetfg`. Hace falta confirmación y yo no tengo acceso a datos. |
| 12 | Cumple | `MovimientoApiTest:339` y `:369`: 2 intentos de inserción, el mismo `id_movimiento`, 1 movimiento y 1 registro. Es una simulación determinista. |
| 13 | Cumple | `MovimientoApiTest:398` y `:431`: 1 pieza, 1 entrada y 1 registro. |
| 14 | Cumple | `phpunit.xml` no cambia (SQLite en memoria). Las fotos de `desguacetfg` antes y después de la fase 3 son iguales. |
| 15 | Cumple | `UsuarioController.php:99-112` y `UsuariosAdminWebTest:692`. El fallo se provoca antes del insert en `model_has_roles`, no borrando el rol, y no queda la cuenta. |
| 16 | Cumple | `UsuarioController.php:173-187` y `UsuariosAdminWebTest:776`, con el servicio real: nombre, correo, hash, rol, token y sesión quedan restaurados. |
| 17 | Cumple | 33/33 en `UsuariosAdminWebTest`: las 30 de antes y las 3 de rollback (`fase-3b-rollback-verificacion.txt`). |
| 18 | Cumple | `UsuarioApiController.php` no cambia. `AccesoUsuariosApiTest` 3/3, `AutorizacionApiTest` 22/22 y `AccesoPorDesguaceTest` 21/21. |
| 19 | Cumple | `SpatieSeedersTest:54`: permisos previos con `givePermissionTo`, código 0, 0 permisos y `can()` falso para todos. |
| 20 | Cumple | `UsuariosAdminWebTest:657`: los tres roles ven el aviso en el dashboard y reciben 403 con el aviso en `vehiculos.index` y `admin.usuarios.index`. |
| 21 | Cumple, según las evidencias | Pint dio `passed` en backend y QA, y cada clase del filtro pasa ejecutada por separado. Mi perfil no me deja ejecutarlo de nuevo. |

## 3. Revisión por área

- **Validación de entradas:** `clave_envio` es un UUID obligatorio en la API y en la web, así que no llegan `%` ni `_` al `LIKE`. Las claves foráneas usan `ExisteEnMiSede` y la cantidad es `min:1` en la API y `>= 0` en la base de datos.
- **Autenticación y autorización:** las rutas de movimientos y piezas llevan `auth:sanctum`, `throttle:api`, `ExigeDesguaceAsignado` y `permission:`. `retirar_ficha` exige además `piezas.eliminar`, y el 401 y los 403 están probados (`MovimientoApiTest:756-800`).
- **Permisos y roles de Spatie:** el rol solo sale de `validated()`, limitado por `Rule::in(Acceso::rolesConcedibles())`, y `syncRoles` va dentro de la transacción. El rol `administrador` queda con 0 permisos (C19).
- **Aislamiento entre desguaces:** un reenvío ya no devuelve lo que registró otro usuario, en otra pieza o en otra sede. La excepción es el alta del mismo usuario después de cambiar de sede (B1).
- **Idempotencia:** la comprobación previa y los dos catch pasan por `reenvioDeLaMismaOperacion` (`InventarioPiezas.php:358`) y el índice único de `clave_envio` (`2026_11_23_191646_…:28`). No se compara el cuerpo de la petición (I2).
- **Transacciones:** alta y movimientos aplican todo en `DB::transaction`, y el catch actúa después del rollback. En usuarios, la cuenta, el rol y la revocación van juntos. Con `session.connection = null`, el borrado de sesiones entra en la misma transacción.
- **CORS:** no existe `config/cors.php`, pero `HandleCors` es global y `config:show cors` da `api/*` con `allowed_origins: *` y `supports_credentials: false`. `seguridad.md` dice que la API no acepta orígenes cruzados, y no es así (P3). Estos cambios no tocan CORS ni cabeceras.
- **Exposición de secretos:** no hay secretos en el código, las pruebas, el script ni las evidencias. La búsqueda de `$2y$`, `base64:`, tokens y claves no da resultados. Solo aparecen contraseñas de prueba, como en las pruebas existentes, y correos `@scrapex.test`; las fotos de `desguacetfg` solo tienen recuentos y sumas de control. `.env` nunca se ha versionado.
- **Tratamiento de errores:** un error de validación da 422 con el formato de Laravel y un mensaje genérico. Una unicidad ajena a la clave da 500 sin SQL con `app.debug=false`. Con `APP_DEBUG=true`, ese 500 de `api/*` incluiría el SQL y sus valores.
- **Steering:** cumplen el formato `{data, success}`, PHPDoc, migración nueva y pruebas de 401, 403 y validación. Hay desviaciones preexistentes: `can('piezas.eliminar')` con cadena suelta (`MovimientoApiController.php:68`), la regla de roles (P10) y la de CORS (P3).
- **Specs:** en movimientos-existencias se cubren 1.4, 3.1, 3.2 y 4.2 (en base de datos, solo después de migrar). En roles-permisos, 2.1 ya es atómico y 3.1 y 3.2 están probados. Los `design.md` y `requirements.md` siguen marcando como «Pendiente» lo que ya está hecho.
- **OWASP:**
  - A01: B1 (baja).
  - A02: CORS y perfiles de agentes, ambos preexistentes.
  - A03: dependencias con avisos altos, preexistente.
  - A04 y A05: sin hallazgos (el SQL crudo de la migración solo usa constantes).
  - A07 y A10: resueltos los hallazgos de la fase 1.
  - A09: la incidencia aparte.

## 4. Hallazgos

### En los cambios de estas tareas

No hay hallazgos críticos, altos ni medios.

**B1. Baja.** `app/Services/InventarioPiezas.php:46-47` y `:67-73`, junto con `:366-368`.
- **Qué ocurre:** en el alta, el reenvío solo exige una `entrada` del mismo usuario y devuelve la pieza con `withoutGlobalScopes()`. Un usuario que la plataforma ha cambiado de sede puede reutilizar una clave antigua de alta y recibir 201 con la ficha actual (nombre, precio, estado y stock) de una pieza de su sede anterior. Además, no se da de alta nada en la sede nueva.
- **Recomendación:** resolver la pieza con el alcance de sede (`Pieza::withTrashed()->find(...)`), o comparar la sede de la categoría del movimiento con `Acceso::desguaceId($usuario)`. Si no coincide, devolver el mismo 422 genérico. Añadir la prueba «mismo usuario después de cambiar de sede: 422 sin datos».
- **Clasificación:** A01:2025, dentro del alcance (tarea 3, criterio 4). Corrigen backend (código) y qa (prueba).

**I1. Informativa.** Las mismas líneas.
- **Qué ocurre:** una clave usada en una `entrada` de `POST /api/movimientos` sobre otra pieza se acepta como reenvío de `POST /api/piezas`. Responde 201 con una pieza que ya existía y no crea la nueva.
- **Recomendación:** aceptar solo la entrada inicial de una pieza creada por ese usuario.
- **Clasificación:** A06:2025, dentro del alcance. Corrige backend.

**I2. Informativa.** `InventarioPiezas.php:46` y `:96`.
- **Qué ocurre:** un reenvío con la misma clave y una cantidad, origen o destino distintos responde 201 con lo anterior, sin avisar al cliente.
- **Recomendación (opcional):** responder 422 si cambian los campos clave.
- **Clasificación:** A06:2025, dentro del alcance. Corrige backend.

**I3. Informativa.** `resources/views/movimientos/create.blade.php:12` y `:35`, y `resources/views/piezas/_form.blade.php:17`.
- **Qué ocurre:** el nuevo 422 de clave ya usada solo muestra un aviso genérico. Como el formulario reutiliza `old('clave_envio')`, el reintento falla hasta que se vuelve a abrir. No es un problema de seguridad.
- **Recomendación:** mostrar el mensaje y generar una clave nueva al volver con errores.
- **Clasificación:** dentro del alcance (efecto de la tarea 3 en la web). Corrige frontend.

**I4. Informativa.** `database/migrations/2026_12_20_221417_…:45`.
- **Qué ocurre:** ninguna prueba ejecuta el CHECK de MySQL o MariaDB y el `down()` no se ha ejecutado nunca. Además, MySQL anterior a 8.0.16 ignora el CHECK sin avisar.
- **Recomendación:** antes de migrar, con confirmación, comprobar la versión del motor, `SELECT COUNT(*) … WHERE cantidad < 0` y `migrate --pretend` (criterio 11).
- **Clasificación:** A08:2025, dentro del alcance. Corrige backend, con confirmación de una persona.

### Preexistentes o fuera de alcance

No cambian el veredicto.

**P1. Alta.** Dependencias.
- **Qué ocurre:** `composer audit` da 73 avisos en 13 paquetes. Entre ellos, `laravel/framework` 13.40.0 tiene «Numeric validation can exhaust resources via extreme exponent input» (alto, CVE-2026-142610), que aplica al patrón `numeric` y `min` de `precio` (`PiezaApiController.php:132`). Hay también avisos altos en `symfony/http-foundation`, `http-kernel` y `mime`, y en `guzzlehttp/guzzle`. `npm audit` da `ws` 8.0.0–8.22.2 como alto.
- **Recomendación:** actualizar, con aprobación. `laravel/framework` 13.46.0 o superior corrige los avisos del framework que aparecen en el listado.
- **Clasificación:** A03:2025, preexistente.

**P2. Media.** `.kiro/agents/seguridad-auditoria.json:35`, `qa.json:40`, `frontend.json:49` y `backend.json:53`.
- **Qué ocurre:** los patrones `git diff*`, `git log*`, `git show*` y `npm audit*` admiten opciones que rompen las garantías de los perfiles:
  - `--no-index` lee cualquier archivo, `.env` incluido;
  - `--output=<archivo>` escribe archivos;
  - `npm audit fix` modifica `package-lock.json` y `node_modules`;
  - en el perfil backend, `config:show*` muestra los secretos ya resueltos.

  Además, backend, qa y frontend ejecutan PHP con `php artisan test`, así que la denegación de `.env` solo es orientativa en esos perfiles. No lo he probado, porque sería saltarse el perfil.
- **Recomendación:** denegar `*--no-index*`, `*--output*` y `npm audit fix*`, y limitar `config:show` a claves sin secretos. Las reglas `mcp` que se han añadido en este diff restringen bien y son correctas.
- **Clasificación:** A02:2025, preexistente. Lo corrige el orquestador.

**P3. Baja.** `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php:520` y `.kiro/steering/seguridad.md`.
- **Qué ocurre:** se aplica el CORS por defecto del framework: cualquier origen, sin credenciales. El riesgo es bajo porque la API usa token Bearer y no tiene `statefulApi()`.
- **Recomendación:** crear `config/cors.php` con orígenes explícitos (requiere revisión según el steering) o corregir el texto del steering.
- **Clasificación:** A02:2025, preexistente.

**P4. Baja.** `app/Services/AdministracionDesguaces.php:127-128`.
- **Qué ocurre:** las sesiones se borran en la conexión predeterminada y no se tiene en cuenta `SESSION_CONNECTION`. Si esa clave apunta a otra conexión, cambiar la contraseña no cierra las sesiones.
- **Recomendación:** usar `DB::connection(config('session.connection'))`.
- **Clasificación:** A07:2025, preexistente.

**P5. Baja.** `UsuarioController.php:168` y `GuardarUsuarioRequest`.
- **Qué ocurre:** la validación se ejecuta antes que `gestionable()`. Con datos inválidos, una cuenta de otra sede devuelve errores de validación en lugar de 404, y la regla `unique` permite confirmar si un correo existe.
- **Clasificación:** A01:2025, preexistente.

**P6. Baja.** `UsuarioApiController::store` y `UsuarioRolController.php:31` y `:49-51`.
- **Qué ocurre:** el alta y el cambio de rol no van en transacción. Si falla la asignación, la cuenta queda sin rol, es decir, sin acceso.
- **Clasificación:** preexistente. Queda fuera por el criterio 18.

**P7. Informativa.** `.kiro/powers/…/copiar-sqlite-a-mysql.php:74` y `:197`.
- **Qué ocurre:** el script no tiene secretos y solo escribe en tablas vacías, dentro de una transacción. Sin embargo, copia `sessions`, `personal_access_tokens` y `password_reset_tokens`. Si falla, imprime `getMessage()`, que en una `QueryException` incluye el SQL con valores (hashes y tokens).
- **Recomendación:** excluir esas tablas por defecto e imprimir solo el SQLSTATE.
- **Clasificación:** fuera de alcance. Lo corrige el orquestador.

**P8. Informativa.** `seguridad-auditoria.json`.
- **Qué ocurre:** el texto del perfil solo menciona `database-schema`, pero `tools` también permite `last-error` y `read-log-entries`, que pueden mostrar logs con datos. El catálogo de esta sesión sigue listando `database-query`, y no he comprobado si la denegación se aplica al llamarla.
- **Clasificación:** fuera de alcance. Lo corrige el orquestador.

**P9. Informativa.** Historial de git.
- **Qué ocurre:** `.env.example` ya no existe; lo borró el commit `4b85f47` «Auto commit by CyberPanel Weekly cron», que hace commits automáticos desde el servidor. Aun así, el steering pide declarar ahí las claves nuevas. En el historial nunca hubo un `.env`, y `.env.example` no tuvo valores en claves sensibles (búsqueda con `-G`, sin mostrar valores).
- **Clasificación:** preexistente.

**P10. Informativa.** `seguridad.md` dice que no se aceptan roles en `store()` ni en `update()`.
- **Qué ocurre:** la regla contradice `DOCUMENTACION_ACCESO_POR_DESGUACE.md` §5 y el código (`UsuarioController.php:108` y `:180`). El riesgo está acotado por `rolesConcedibles`.
- **Recomendación:** alinear el steering con el diseño documentado.
- **Clasificación:** preexistente.

## 5. Incidencia aparte: `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor`

- **Dónde:** `tests/Feature/Api/RegistroSistemaApiTest.php:52` falla porque `app/Http/Controllers/Api/RegistroSistemaApiController.php:39` valida la `fecha_hora` del cliente y la línea `:44` la guarda.
- **Qué ocurre:** un usuario con `registro_sistema.crear` puede fechar registros de auditoría en el pasado o en el futuro.
- **Severidad:** media, A09:2025.
- **Recomendación:** fijar la fecha con `now()` en el servidor e ignorar el campo del cliente. La prueba lo sigue enviando y espera 201.
- **Alcance:** no forma parte de estas tareas ni cambia el veredicto. Cuando se decida, lo corrige backend.

## 6. Limitaciones

- No he ejecutado pruebas ni Pint. Sus resultados vienen de las evidencias.
- `database-schema` respondió «Not connected». Los índices y restricciones los he revisado en las migraciones, y no he visto el esquema real de `desguacetfg`.
- Sin `.env` no puedo confirmar el valor de `APP_DEBUG`, `SESSION_SECURE_COOKIE` ni `SESSION_CONNECTION`, ni la versión del motor de producción.
- La suite usa SQLite. Por eso no demuestra:
  - `lockForUpdate` ni los deadlocks;
  - el CHECK de MySQL;
  - el tipo `unsigned`.

  Las pruebas de carrera son simulaciones deterministas.
- `fase-4-estado-inicial.txt` (00:35) es anterior a las pruebas 3b (00:58). He revisado el árbol actual, y no hay foto de `desguacetfg` posterior a 3b.

Seguimiento recomendado, no bloqueante: B1 (backend y qa; conviene anotarlo como pendiente en el cierre), I3 (frontend) e I4 antes de migrar (backend, con confirmación).

VEREDICTO: APROBADO
