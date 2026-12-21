# Fase 1: informe original del agente seguridad-auditoria

Copia literal, sin cambios. Fuente: línea 1150 de messages.jsonl de la sesión de Kiro (resultado de invoke_sub_agent entregado a la sesión principal, 2026-12-20T21:34:46.604Z UTC). El último mensaje guardado en la transcripción de la sub-ejecución 10fa0fe7-2f40-4a50-a628-2475191e8d26 está cortado a 3014 caracteres; esta es la respuesta completa.

Durante la fase 1 este informe no se guardó en el repositorio. Se ha recuperado del registro de la sesión el 21 de diciembre de 2026.

---

Herramientas disponibles: list_directory, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, file_search, grep_search, read_code, load_resource, tool_call, report_progress, user_input

**Limitaciones de esta sesión:**
- He cargado `tool::laravel-boost::database-schema` y `search-docs`, pero respondieron "Not connected". El esquema lo he sacado de las migraciones.
- No he podido ver datos. El catálogo incluye `database-query`, pero no lo he usado porque el perfil lo excluye.
- `execute_pwsh` solo acepta los comandos permitidos (`git ls-files` fue denegado).
- No he leído `.env`.
- Todos los datos que me pasaste son correctos.

## 1. Tareas

### movimientos-existencias, tarea 2: exigir `clave_envio` en la API
**Archivos:**
- `app/Http/Controllers/Api/MovimientoApiController.php`: regla en la línea 59, `?? (string) Str::uuid()` en la 81, PHPDoc en la 47.
- `app/Http/Controllers/Api/PiezaApiController.php`: regla en la 61, fallback en la 71, PHPDoc en la 53. La clave que genera `destroy` en la línea 113 no entra en la tarea.
- `DOCUMENTACION_INVENTARIO.md:102` (dice "opcional") y `:105`.

**Riesgos:**
- **Validación:** usar `['required', 'string', 'uuid']`, como la web (`MovimientoRequest.php:62`, `GuardarPiezaRequest.php:68`). La regla `uuid` también impide enviar claves derivadas `<uuid>-N` (`InventarioPiezas.php:141`) y que lleguen `%` o `_` al `LIKE` de las líneas 81 y 113.
- **Autorización:** sin cambios. `permission:` se ejecuta antes que la validación, así que los `[]` de operario y sin rol siguen dando 403.
- **Hallazgo M1 (media, A01:2025 Broken Access Control).** Archivo `InventarioPiezas.php`:
  - `movimientoYaRegistrado` (líneas 324-327) busca la clave con `withoutGlobalScopes`.
  - Las líneas 41-42, 59-61, 80-81 y 112-113 devuelven lo que encuentran sin comprobar usuario, pieza ni sede.
  - Con claves elegidas por el cliente, una clave repetida puede ser constante, copiada de un ejemplo o leída en `GET /api/movimientos` (`Movimiento` no oculta `clave_envio`). En ese caso la API devuelve con 201 el movimiento o la pieza de otra sede y no registra la operación nueva.
  - **Recomendación:** aceptar el reenvío solo si el movimiento guardado es del mismo usuario. En `registrar()`, además, de la misma pieza y acción. En `darDeAlta()`, una `entrada` del mismo usuario cuya pieza sea visible con el scope actual. Si no, lanzar `ValidationException` en `clave_envio` con un mensaje genérico.
  - Va más allá del texto literal de la tarea. Si se aplaza, quitad el criterio 4 y dejadlo como hallazgo abierto. El código va con la tarea 3.
- **Contrato:** cambia para los clientes de la API. Ningún archivo de `resources/` llama a estas rutas.
- **Fuera de alcance:** reenviar una retirada de ficha da 422 en `id_pieza`, porque `ExisteEnMiSede` excluye las piezas archivadas. No duplica nada.

No está resuelta por otra tarea.

### Tarea 3: propagar el error de unicidad
**Archivos:** `app/Services/InventarioPiezas.php`, el catch de `registrar()` (líneas 112-114) y el de `darDeAlta()` (líneas 59-62). La spec solo nombra `registrar()`. Incluyo `darDeAlta()` porque tiene el mismo catch. Si se deja fuera, quitadlo de los criterios 6, 7 y 13.

**Hallazgo (baja, A10:2025 Mishandling of Exceptional Conditions):**
- Si la violación no es de `clave_envio`, `MovimientoApiController.php:84-87` responde 201 con `data: []` sin haber registrado nada, y el cliente no reintenta.
- `darDeAlta()` lee `id_pieza` de `null` en la línea 61 y da un 500 con un mensaje engañoso.
- Es poco probable: el bloqueo de la pieza (línea 86) serializa las operaciones en MariaDB.

**Recomendación:** si no existe un movimiento con esa clave, relanzar la excepción. Si existe, aplicar la comprobación de M1.

**Exposición:** `bootstrap/app.php:52-54` devuelve JSON en `api/*`. Con `APP_DEBUG=true`, el 500 incluye el SQL y los valores. En producción `APP_DEBUG` debe valer false.

No está resuelta por otra.

### Tarea 4: restricción en `movimientos.cantidad`
**Archivos:** una migración nueva creada con `make:migration`. No se editan `2026_11_09_000017_create_movimientos_table.php` (línea 18, `integer('cantidad')`) ni `2026_11_23_191646_...`.

**Hallazgo (baja, sin categoría OWASP):** solo `exigirCantidad` impide negativos. Cualquier escritura fuera del servicio los guarda.

**`CHECK (cantidad >= 0)` mejor que `unsigned`:**
- `unsigned` solo rechaza en modo estricto. Laravel lo activa (`config/database.php:60,80`), pero otro cliente sin `STRICT_TRANS_TABLES` guarda -1 como 0 con solo un aviso.
- MariaDB 10.11 aplica el CHECK con cualquier `sql_mode`. MySQL anterior a 8.0.16 lo ignora, así que hay que comprobar el motor de producción.

**Tiene que aceptar 0:** `InventarioPiezas.php:147` registra una baja con cantidad 0 al retirar una pieza sin unidades. Ninguna prueba cubre ese caso, así que una restricción `> 0` pasaría la suite y fallaría en producción.

**SQLite:**
- Laravel 13.40 no tiene `check()` en el Blueprint.
- SQLite no admite `ADD CONSTRAINT` y no aplica `unsigned`.
- La prueba necesita una regla equivalente en SQLite (triggers o reconstruir la tabla) o una MariaDB desechable. Nunca `desguacetfg`: `RefreshDatabase` borra sus tablas.

**Datos:** no he podido contar filas negativas, y los movimientos históricos podrían tenerlas. MariaDB revisa las filas existentes al añadir un CHECK, así que la migración fallaría en vez de alterar datos. Pedid confirmación antes de aplicarla fuera de local.

No está resuelta por otra.

### Tarea 5: prueba de reintento concurrente
**Archivos:** solo pruebas. No hay pruebas de API de movimientos ni de piezas. Propongo `tests/Feature/Api/MovimientoApiTest.php`.

**Riesgos:**
- `InventarioPiezasWebTest::test_un_doble_envio_no_duplica_el_alta_ni_el_movimiento` (líneas 181-198) solo pasa por la comprobación previa y no cuenta `RegistroSistema` (requisito 1.4). La prueba nueva tiene que llegar al catch.
- SQLite en memoria usa una sola conexión y no aplica `lockForUpdate`, así que no hay concurrencia real.
- Se puede simular con `DB::connection()->beforeStartingTransaction()` (`vendor/.../Database/Connection.php:1104`). Se ejecuta antes de crear el savepoint (`Concerns/ManagesTransactions.php:131-136`), así que la operación ganadora sobrevive al rollback de la perdedora.
- Depende de la tarea 3 y de M1.

No está resuelta por otra.

### roles-permisos, tarea 4: transacción en el alta y el cambio de rol
**Archivos:** `app/Http/Controllers/Web/UsuarioController.php`, `store` (líneas 91-108) y `update` (líneas 155-178).

**Hallazgo (baja, A07:2025 Authentication Failures):**
- En `update`, si `syncRoles()` (línea 168) falla después de `save()` (línea 167) con contraseña nueva, nunca se llega a `revocarAccesos()` (línea 172). La contraseña cambia y las sesiones y tokens anteriores siguen valiendo, en contra del requisito 2.1.
- En `store`, un fallo deja una cuenta sin rol con el correo ocupado.

**Transacción:** el driver de sesión es `database`, así que `revocarAccesos` (tokens y tabla `sessions`) entra en la misma transacción.

**Autorización:** `gestionable()` (línea 157) y `GuardarUsuarioRequest` siguen antes de escribir nada. El rol sale solo de `validated()` y la sede solo de `Acceso::desguaceId()`.

**Fuera de alcance, no implementar aquí:**
- (Baja, A01) La validación se ejecuta antes que `gestionable()`. Con datos inválidos, una cuenta de otra sede devuelve errores de validación en vez de 404, y `unique()->ignore()` confirma su correo. Está relacionado con aislamiento-desguace tarea 5.
- `Api\UsuarioApiController::store/update` tampoco usa transacción.

No está resuelta por otra.

### Tarea 5: comprobar la sede en `rechazarSiNoGestionable`
Ya resuelta por aislamiento-desguace tarea 6:
- `UsuarioApiController.php:246-277` comprueba la sede en las líneas 254-261 y responde 404. Se usa en `update`, `destroy`, `asignarRol` y `retirarRol`.
- Pruebas: `AccesoUsuariosApiTest` (3), `AccesoPorDesguaceTest::test_el_administrador_local_no_toca_usuarios_de_otra_sede` y `AutorizacionApiTest::test_nadie_puede_modificar_sus_propios_roles`.
- `consulta()` (línea 228) filtra antes, así que ninguna prueba HTTP llega a esa rama. Es lo esperado en defensa en profundidad.

Se cierra sin cambios de código.

### Tarea 6: pruebas de la historia 3
**Cobertura actual:**
- **3.1:** `SpatieSeedersTest::test_el_rol_anterior_administrador_queda_sin_permisos` (línea 41, base vacía) y `AutorizacionApiTest::test_el_rol_anterior_administrador_no_conserva_permisos_ni_sede` (línea 229).
- **3.2:** `AutorizacionApiTest::test_rol_de_desguace_sin_sede_queda_bloqueado_con_aviso` (línea 98, los tres roles), `UsuariosAdminWebTest::test_una_cuenta_sin_sede_ve_el_aviso_y_queda_bloqueada` (línea 547, solo gerente) y `ProveedorApiTest::test_una_cuenta_con_rol_de_sede_sin_desguace_queda_bloqueada` (línea 153).
- El bloqueo es estructural: `ExigeDesguaceAsignado` está en el grupo `web` (`bootstrap/app.php:35`) y en todas las rutas de recursos de la API. Solo `login`, `logout` y `user` quedan fuera (`route:list --path=api -v`).

**Conclusión:** cubren la historia 3 salvo dos huecos, así que no hace falta un archivo dedicado.
- Nadie prueba la actualización de una base existente. Si se borrara `syncPermissions([])` del rol anterior en `RolePermissionSeeder`, la prueba actual seguiría pasando, porque `RoleSeeder` ya crea el rol sin permisos.
- En la web, 3.2 solo se prueba con gerente.
- Opcional: ninguna prueba web entra con el rol `administrador`.

## 2. Pruebas que dejarán de pasar
- **`tests/Feature/Api/AutorizacionApiTest.php::test_gerente_gestiona_piezas_y_stock_de_su_sede`:** el `POST /api/movimientos` sin clave (línea 185) espera 201 (línea 190) y recibirá 422. Lo causa la tarea 2.
- **`tests/Feature/Api/AccesoPorDesguaceTest.php::test_un_gerente_gestiona_el_inventario_de_su_sede`:** `POST /api/piezas` (líneas 289-293) y `POST /api/movimientos` (líneas 294-297) sin clave esperan 201 y recibirán 422. Lo causa la tarea 2.
- **Siguen pasando, pero conviene añadirles `clave_envio`:** `AccesoPorDesguaceTest::test_un_formulario_con_un_identificador_de_otra_sede_se_rechaza` (casos en las líneas 414-418, peticiones en 422-429). Así el 422 depende solo del campo de otra sede.
- Las tareas 3, 4 (con `>= 0`), 5 y las de roles-permisos no rompen ninguna prueba.
- `RegistroSistemaApiTest` ya está en rojo a propósito (bug de `fecha_hora`) y no se debe a estos cambios.

## CRITERIOS
1. `POST /api/movimientos` y `POST /api/piezas` sin `clave_envio` responden 422 con error en `clave_envio`. No se crea `Pieza`, `Movimiento` ni `RegistroSistema`, y `piezas.stock` no cambia.
2. Con una `clave_envio` no válida (`"abc"`, un entero, un array o `"<uuid>-2"`), los dos endpoints responden 422. La regla es `['required', 'string', 'uuid']` y desaparece el fallback de `MovimientoApiController.php:81` y `PiezaApiController.php:71`.
3. Un reenvío por API con la misma clave responde 201 con el mismo `id_movimiento` o `id_pieza` que la primera vez. En movimientos debe ser el mismo usuario, la misma pieza y la misma acción; en el alta, el mismo usuario. En la base queda un solo `Movimiento` con esa clave y un solo `RegistroSistema` nuevo, y el stock cambia una vez.
4. Una clave ya usada por otro usuario, para otra pieza u otra acción, o en otra sede, responde 422 en `clave_envio` con un mensaje genérico. La respuesta no lleva datos de ese movimiento ni de su pieza, y no se registra nada. Vale para la comprobación previa y para el catch.
5. `Select-String -Path DOCUMENTACION_INVENTARIO.md,app/Http/Controllers/Api/*.php -Pattern 'clave_envio.*opcional'` no devuelve nada.
6. Si la violación de unicidad no viene de la clave de la petición, `registrar()` y `darDeAlta()` relanzan la `UniqueConstraintViolationException` original. Se puede forzar con un listener `ExistenciaPieza::creating` que inserte antes un duplicado de `(id_pieza, id_etiqueta)`.
7. En ese caso la API responde 500, nunca 201. Con `config(['app.debug' => false])`, el cuerpo no contiene SQL ni valores. No queda `Movimiento`, `RegistroSistema`, `ExistenciaPieza`, cambio de stock ni `Pieza` del alta.
8. La tarea 4 es una migración nueva y su `down()` elimina la restricción. `git diff --stat` no toca `2026_11_09_000017_...` ni `2026_11_23_191646_...`.
9. Una prueba que inserta con el query builder espera `QueryException` con `cantidad = -1` e inserción correcta con 0. Se ejecuta en la suite estándar (con una regla equivalente en SQLite) o con un comando anotado contra una MariaDB desechable, nunca contra `desguacetfg`.
10. Retirar la ficha de una pieza sin existencias registra una baja con `cantidad = 0` y archiva la pieza.
11. Antes de migrar MariaDB local o producción, y con confirmación, `SELECT COUNT(*) FROM movimientos WHERE cantidad < 0` devuelve 0 y `php artisan migrate --pretend` solo muestra la sentencia de la restricción. Después, `SHOW CREATE TABLE movimientos` muestra el CHECK.
12. En la prueba de carrera, la segunda operación pasa la comprobación previa y choca con el índice único de `clave_envio`. Las dos llamadas devuelven el mismo `id_movimiento`, queda un `Movimiento` y un `RegistroSistema` nuevo, y el stock y las existencias cambian una sola vez.
13. La misma prueba de carrera para `darDeAlta()` deja una `Pieza`, una `entrada` y un `RegistroSistema`.
14. `git diff phpunit.xml` sale vacío y ninguna prueba se conecta a `desguacetfg`.
15. `UsuarioController::store` hace `save()` y `syncRoles()` en un solo `DB::transaction`. Para probarlo, se borra el rol `gerente` antes del POST: la validación usa la lista fija y Spatie lanza `RoleDoesNotExist`. Después no queda ninguna fila en `users` con ese correo.
16. `UsuarioController::update` hace `save()`, `syncRoles()` y `revocarAccesos()` en un solo `DB::transaction`. Si un mock de `revocarAccesos` lanza una excepción, el nombre, el correo, el hash de la contraseña, el rol, los tokens y las sesiones quedan como estaban.
17. Las 30 pruebas de `UsuariosAdminWebTest` siguen en verde.
18. `git diff app/Http/Controllers/Api/UsuarioApiController.php` sale vacío, y `AccesoUsuariosApiTest`, `AutorizacionApiTest` y `AccesoPorDesguaceTest` pasan.
19. Nueva prueba en `SpatieSeedersTest`: con el rol `administrador` y permisos previos (`givePermissionTo`), `scrapex:sincronizar-permisos` termina con código 0 y el rol queda con 0 permisos.
20. La prueba web de cuenta sin sede recorre `administrador_desguace`, `gerente` y `operario`. El dashboard muestra el aviso, y `vehiculos.index` y `admin.usuarios.index` responden 403 con el aviso.
21. `vendor/bin/pint --dirty --format agent` no deja cambios. `php artisan test --compact --filter="AutorizacionApiTest|AccesoPorDesguaceTest|AccesoUsuariosApiTest|InventarioPiezasWebTest|MovimientosWebTest|PiezasWebTest|UsuariosAdminWebTest|SpatieSeedersTest"` pasa, junto con los archivos de prueba nuevos.
