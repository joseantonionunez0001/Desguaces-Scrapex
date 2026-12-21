# Fase 2: informe original del agente backend

Copia literal, sin cambios. Fuente: línea 1290 de messages.jsonl de la sesión de Kiro (resultado de invoke_sub_agent entregado a la sesión principal, 2026-12-20T22:21:43.155Z UTC). Recuperado del registro de la sesión el 21 de diciembre de 2026.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input; y, cargándolas con load_resource: tool::context7::query-docs, tool::context7::resolve-library-id, tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::search-docs (laravel-boost respondió "Not connected" en todas las llamadas).

# Fase 2: entrega de backend

Las tareas A, B, C y D están hechas. La E no se implementa porque ya está resuelta. Las pruebas web indicadas pasan (82/82). En la API fallan 3 de 70: dos por la clave obligatoria de la tarea A y la que ya estaba en rojo a propósito. No hay ningún otro fallo.

## Archivos cambiados

**`app/Http/Controllers/Api/MovimientoApiController.php`** (método `store`, líneas 43-90)
- La regla de `clave_envio` pasa a `['required', 'string', 'uuid']` (l. 63).
- Se pasa `$datos['clave_envio']` sin el `?? (string) Str::uuid()` (l. 85).
- PHPDoc actualizado (l. 43-52). He quitado `use Illuminate\Support\Str`, que ya no se usaba.

**`app/Http/Controllers/Api/PiezaApiController.php`** (método `store`, líneas 50-80)
- El mismo cambio de regla (l. 65) y de llamada (l. 75), con su PHPDoc.
- `destroy` no cambia y sigue usando `Str::uuid()`.

**`app/Services/InventarioPiezas.php`**
- Docblock de la clase (l. 24-26): un reenvío solo vale si es la misma operación del mismo usuario.
- `darDeAlta` (l. 34-77):
  - La comprobación previa usa `reenvioDeLaMismaOperacion($clave, $usuario, Movimiento::ENTRADA)`.
  - El `catch (UniqueConstraintViolationException $error)` (l. 64-73) relanza `$error` si no hay ningún movimiento con la clave. Si lo hay, aplica la misma comprobación.
- `registrar` (l. 79-138): lo mismo, con `($clave, $usuario, $accion, $pieza)`. El `catch` está en las l. 128-136.
- `reenvioDeLaMismaOperacion()` es nuevo (l. 345-380) y es la única comprobación:
  - Devuelve null si la clave no se ha usado.
  - Si se usó, exige el mismo `id_usuario`, el mismo `tipo_movimiento` y, si se indica pieza, el mismo `id_pieza`.
  - Si no coincide, lanza `ValidationException` en `clave_envio` con «Esta clave de envío ya se usó en otra operación. Vuelve a abrir el formulario o genera una clave nueva.».
- `movimientosDeLaClave()` es nuevo (l. 382-392). Contiene la consulta `clave` / `clave-%` que antes estaba repetida.
- `movimientoYaRegistrado()` se mantiene (l. 394).

**`app/Http/Controllers/Web/UsuarioController.php`**
- `use Illuminate\Support\Facades\DB` (l. 15).
- `store` (l. 95-116): `save()` y `syncRoles()` dentro de un `DB::transaction`, que devuelve el `User`.
- `update` (l. 166-191): `save()`, `syncRoles()` y `revocarAccesos()` dentro de otro.
- `gestionable()` y el Form Request se siguen ejecutando antes de escribir.
- `revocarAccesos` solo toca la base de datos (tokens y tabla `sessions`), así que es seguro dentro de la transacción. Spatie 8.5 `syncRoles` también.

**`database/migrations/2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table.php`** (nueva, creada con `make:migration`, 75 líneas)
- **Motores distintos de SQLite:** `alter table movimientos add constraint movimientos_cantidad_no_negativa check (cantidad >= 0)`. El `down()` hace `drop constraint`.
- **SQLite:** dos triggers, `movimientos_cantidad_no_negativa_al_insertar` (`before insert`) y `movimientos_cantidad_no_negativa_al_actualizar` (`before update of cantidad`).
  - Los dos hacen `when new.cantidad < 0` y `raise(abort, 'movimientos_cantidad_no_negativa: la cantidad no puede ser negativa')`.
  - El `down()` los elimina con `drop trigger if exists`.
  - El mensaje no coincide con el patrón de unicidad de Laravel. Por eso un negativo da `QueryException` y nunca `UniqueConstraintViolationException`.
- **PHPDoc:** por qué CHECK y no `unsigned`: `unsigned` no existe en PostgreSQL ni en SQLite, y en MySQL el error depende del modo estricto. También explica por qué se acepta 0 y documenta:
  - las versiones mínimas: MySQL 8.0.16, y 8.0.19 para `DROP CONSTRAINT`;
  - que el CHECK valida las filas existentes;
  - que los triggers se pierden si Laravel recrea la tabla en SQLite.
- **Decisión:** uso `DROP CONSTRAINT` en lugar del `DROP CHECK` de MySQL. Con el driver `mysql` conectado a un servidor MariaDB, `getDriverName()` devuelve `mysql`, y MariaDB no acepta `DROP CHECK`.

**`DOCUMENTACION_INVENTARIO.md`**
- Líneas 102 y 105: `clave_envio` (obligatoria, UUID).
- Nuevo bloque en las l. 107-111 con el contrato del reenvío: 422 si falta o no es válida, 201 con lo registrado si es la misma operación, 422 si es de otra.

**Sin cambios:**
- `UsuarioApiController.php`: la tarea E ya está cubierta por `rechazarSiNoGestionable`, línea 246.
- `tests/` y `resources/`.
- `tasks.md`: las tareas se marcan en el paso de cierre.

## Comandos ejecutados y resultado real

1. Línea base antes de cambiar nada, `php artisan test --compact tests/Feature/Api`: 70 pruebas, 69 en verde. Solo falla `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor`.
2. `php artisan make:migration add_restriccion_cantidad_no_negativa_to_movimientos_table --no-interaction`: crea `2026_12_20_221417_…`.
3. `vendor/bin/pint --dirty --format agent`: `{"tool":"pint","result":"passed"}`. Lo ejecuté dos veces; la segunda, después del último cambio. El PHP sin seguimiento `.kiro/powers/.../copiar-sqlite-a-mysql.php` no se tocó: tiene el mismo SHA-256 antes y después.
4. `php artisan test --compact --filter '"InventarioPiezasWebTest|MovimientosWebTest|PiezasWebTest|UsuariosAdminWebTest|AccesoUsuariosApiTest"'`: **passed, 82/82**, 550 aserciones. Con `--list-tests` comprobé que entran las cinco clases (11 + 15 + 23 + 30 + 3).
5. `php artisan test --compact tests/Feature/Api`: **70 pruebas, 67 en verde, 3 fallos**:
   - `AccesoPorDesguaceTest::test_un_gerente_gestiona_el_inventario_de_su_sede` (l. 293): 422, «The clave envio field is required.». Viene de la tarea A.
   - `AutorizacionApiTest::test_gerente_gestiona_piezas_y_stock_de_su_sede` (l. 190): el mismo error. Viene de la tarea A.
   - `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor` (l. 52): ya estaba en rojo a propósito.
6. Prueba adicional con las clases que insertan movimientos por factory: `--filter '"CategoriasWebTest|InicioAutenticacionDashboardWebTest|AccesoPorDesguaceWebTest|DesguacesWebTest"'` da 55/55. Confirma que los triggers no rompen esas pruebas.
7. Criterio 5, `Select-String -Path DOCUMENTACION_INVENTARIO.md,app/Http/Controllers/Api/*.php -Pattern 'clave_envio.*opcional'`: 0 coincidencias.
8. `php artisan migrate:status`: la migración nueva sigue en `Pending`. No la he aplicado.

## Pruebas para QA

**Adaptar (fallan por la tarea A):**
- `AutorizacionApiTest::test_gerente_gestiona_piezas_y_stock_de_su_sede` (l. 185-190): añadir `clave_envio` al `POST /api/movimientos`.
- `AccesoPorDesguaceTest::test_un_gerente_gestiona_el_inventario_de_su_sede` (l. 289-297): añadir `clave_envio` al `POST /api/piezas` y al `POST /api/movimientos`.
- Opcional: las pruebas de referencias cruzadas de `AccesoPorDesguaceTest` (l. 405-430 y 449) envían sin clave. Siguen en verde porque comprueban su campo, pero el 422 ahora también trae `clave_envio`. Con una clave válida, el error queda solo en el campo que se prueba.

**Añadir:**
- **Criterio 1:** 422 en `clave_envio` en los dos endpoints, sin clave y con `"abc"`, con un entero y con `"<uuid>-2"`. No cambia el número de `Pieza`, `Movimiento` ni `RegistroSistema`.
- **Criterio 3:** un reenvío del mismo usuario (y, en movimientos, misma pieza y acción) da 201. Queda 1 `Movimiento`, 1 `RegistroSistema` (y 1 `Pieza` en el alta), y el stock cambia una vez.
- **Criterio 4, comprobación previa:** una clave usada por otro usuario (también de otra sede), en otra pieza o con otra acción da 422 con el mensaje exacto, sin ids ni datos del otro movimiento y sin registrar nada. En el alta, también con una clave de un movimiento que no es una entrada.
- **Criterio 4, `catch` con la clave existente:** un `DB::listen` que, la primera vez que ve el SELECT de `movimientos` con `clave_envio` de la comprobación previa, inserta el movimiento en conflicto (con un indicador para que no repita).
  - Esa inserción ocurre fuera del savepoint del servicio, así que sobrevive al rollback y el `catch` la encuentra.
  - Con el mismo usuario, pieza y acción: 201. Con otro usuario: 422.
- **Criterios 6 y 7, violación que no viene de la clave:** un listener `ExistenciaPieza::creating` que inserta antes una fila con el mismo `(id_pieza, id_etiqueta)`. Provoca una violación real en `sumar()`.
  - Resultado esperado: 500 en `POST /api/piezas` y en `POST /api/movimientos` (por ejemplo, una compra a un hueco sin existencias).
  - No queda ninguna pieza, movimiento, registro ni existencia, y el stock no cambia.
- **Criterio 8 (SQLite):** insertar o actualizar con `cantidad = -1` lanza `QueryException`. Con `0` funciona, incluido `retirarFicha()` de una pieza sin stock. Después de `down()`, `-1` se acepta.
- **Criterios 15 y 16:**
  - Si `syncRoles` falla, `store` no deja una cuenta creada. Por ejemplo, borrando el `Role` de la base de datos antes de la petición, si `Acceso::rolesConcedibles` no consulta la tabla.
  - En `update`, con un doble de `AdministracionDesguaces` cuyo `revocarAccesos` lance una excepción, el nombre, la contraseña y el rol quedan como estaban.

## Limitaciones y observaciones para la revisión

- **Laravel Boost no conectado:** no pude usar `database-schema`, `database-query` ni `search-docs`. Usé las migraciones, el código de `vendor/` (Laravel 13.40.0, Spatie 8.5.0) y Context7 para la sintaxis de SQLite y MySQL. No he podido comprobar si la base local tiene cantidades negativas. Antes de aplicar la migración, ejecuta `SELECT COUNT(*) FROM movimientos WHERE cantidad < 0;`. Si devuelve más de 0, la migración falla sin cambiar nada.
- **Web, para el perfil frontend:** el nuevo error en `clave_envio` vuelve al formulario, pero:
  - `piezas/_form.blade.php` no muestra el error, y `movimientos/create.blade.php` solo muestra el aviso genérico.
  - Los dos reutilizan `old('clave_envio', $claveEnvio)`, así que el reintento falla otra vez hasta que se reabre el formulario. Ya pasaba con «El formulario ha caducado».
- **Reintento de `retirar_ficha` por la API:** la pieza ya está archivada y `ExisteEnMiSede` rechaza `id_pieza` con un 422, no un 201. No registra nada, así que es seguro, pero no devuelve lo registrado. Ya pasaba antes y queda fuera de estas tareas.
- **`UsuarioApiController::store` (l. 64-72):** hace `save()` y `assignRole()` sin transacción, el mismo riesgo bajo que la tarea D. No lo he tocado porque la tarea E pide no cambiar ese archivo.
- **Caso límite:** si un usuario cambia de sede y reenvía una clave de alta antigua, recibe la pieza de la sede anterior (por `withoutGlobalScopes()`). Cumple la regla de "mismo usuario" y solo expone datos que creó él.
- **Idioma de los mensajes:** los errores `required` y `uuid` de la API salen en inglés por defecto (`app.locale = en`), como el resto de la API. El de la clave reutilizada sale en español.
