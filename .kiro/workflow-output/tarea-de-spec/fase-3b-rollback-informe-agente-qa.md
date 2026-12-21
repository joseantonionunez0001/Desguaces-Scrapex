# Pruebas de rollback (tarea 4 de roles-permisos): informe original del agente QA

Copia literal, sin cambios. Fuente: línea 1762 de messages.jsonl (2026-12-20T23:58:52.004Z UTC), resultado de invoke_sub_agent con el agente qa.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input.
Las herramientas de laravel-boost también se pueden cargar con load_resource y tool_call (browser-logs, database-connections, database-query, database-schema, get-absolute-url, last-error, read-log-entries, record-rule, search-docs), pero qa.json solo permite database-schema, search-docs, last-error y read-log-entries. No he usado ninguna.

Las tres pruebas de rollback están añadidas y pasan, igual que el resto del archivo: 33 de 33. Solo he modificado `tests/Feature/Web/UsuariosAdminWebTest.php`. El cambio que ya estaba sin confirmar en `test_una_cuenta_sin_sede_ve_el_aviso_y_queda_bloqueada` sigue igual.

## 2. Aislamiento

- `phpunit.xml:26-28` fija `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y `DB_URL=""`. La línea 31 fija `SESSION_DRIVER=array`. `git diff --stat` no muestra cambios en `phpunit.xml`.
- La prueba 3 cambia la configuración solo durante la prueba: `session.driver=database` y `session.connection=null`. Con esto, el manejador de sesiones y `revocarAccesos()` usan la conexión predeterminada (SQLite en memoria) aunque `.env` defina `SESSION_CONNECTION`. No he podido leer `.env` porque qa.json lo deniega.
- No he ejecutado nada contra MySQL. En lugar de `database-schema`, que inspecciona la conexión configurada, he leído las migraciones.

## 3. Cómo hace Spatie `syncRoles` (versión 8.5.0)

Archivo: `vendor/spatie/laravel-permission/src/Traits/HasRoles.php`.

- **319-335, `syncRoles()`:**
  - En la línea 322, `collectRoles()` resuelve los nombres de rol antes de escribir. Un rol inexistente lanzaría `RoleDoesNotExist` ahí.
  - Los eventos están desactivados (`config/permission.php:139`), así que en la línea 329 llama a `detachRoles()`.
  - `detachRoles()` llega a la línea 212, `$relation->detach($roles)`, porque los equipos también están desactivados (`config/permission.php:151`).
  - Ese `detach()` está en `InteractsWithPivotTable.php:519` y hace el borrado en la línea 542: `delete from "model_has_roles"` (todos los roles de la cuenta).
- **334 → 255, la asignación:** `assignRole()` llama a `attach()`. Ese `attach()` está en `InteractsWithPivotTable.php:336` y hace la inserción en la línea 344: `insert into "model_has_roles"`.

Es decir, primero un `delete` y después un `insert`, como se esperaba. Las tres pruebas lo confirman con el orden de las escrituras anotadas.

Los savepoints no los ven los ganchos de las pruebas: `ManagesTransactions.php:176` crea el savepoint y `:318-321` hace el `ROLLBACK TO SAVEPOINT`, ambos con `getPdo()->exec()`.

## 4. Pruebas nuevas

Las constantes están en las líneas 31-48 y los helpers en las 92-173.

Cómo se demuestra el rollback:
- `anotarEscrituras()` (línea 98) es el contador. Anota cada escritura con `DB::listen`, y como `QueryExecuted` solo se emite cuando la sentencia termina, cada anotación es una escritura ejecutada de verdad.
- `fallarAntesDe()` (línea 117) lanza la excepción con `DB::beforeExecuting`, antes de que la sentencia se ejecute.
- `fallarDespuesDe()` (línea 134) lanza la excepción con `DB::listen`, justo después de que la sentencia se ejecute.
- `assertTerminaPorElFalloProvocado()` (línea 148) comprueba el 500 y, con `Exceptions::fake`, que la excepción reportada es la provocada y no otra.

**Prueba 1: `test_un_fallo_al_asignar_el_rol_deshace_el_alta_de_la_cuenta` (línea 692). Cubre el criterio 15.**
- **Fallo provocado:** una `RuntimeException` antes de ejecutar `insert into "model_has_roles"`.
- **Punto exacto:** `UsuarioController.php:108`, en `syncRoles`, que pasa por `HasRoles.php:334` y `:255`. La excepción salta en `Connection.php:808-810`. Ya se han ejecutado el `insert into "users"` (línea 107) y el `delete from "model_has_roles"`.
- **Aserciones principales:**
  - la respuesta es un 500 por la excepción provocada;
  - escrituras ejecutadas: `['insert into "users"', 'delete from "model_has_roles"']`;
  - el evento `created` capturó la cuenta con su id;
  - no queda ninguna cuenta con `gema@scrapex.test` ni ninguna fila de `model_has_roles` para ese id;
  - el número de usuarios no cambia.
- **Diferencia con el criterio:** el criterio 15 propone borrar el rol `gerente` para que Spatie falle. He seguido el método del encargo. Los dos fallan después del `insert` de `users`, y el mío además después del `delete` de roles.

**Prueba 2: `test_un_fallo_al_asignar_el_rol_deshace_la_edicion_de_la_cuenta` (línea 731). Cubre la tarea 4 en `update()` sin contraseña nueva y complementa el criterio 16.**
- **Fallo provocado:** el mismo que en la prueba 1.
- **Punto exacto:** `UsuarioController.php:180`, antes del `insert`. Ya se han ejecutado el `update "users"` (línea 179) y el `delete` del rol de operario.
- **Aserciones principales:**
  - las escrituras ejecutadas son `['update "users"', 'delete from "model_has_roles"']`;
  - el nombre sigue siendo `Olga Operaria`;
  - el correo sigue siendo `olga@scrapex.test`;
  - el hash es idéntico al de antes;
  - los roles son `['operario']`.
- **Nota:** como no se envía contraseña, el hash solo confirma que esa columna no cambia. El rollback lo demuestran el nombre, el correo y el rol.

**Prueba 3: `test_un_fallo_al_revocar_los_accesos_deshace_la_edicion_y_restaura_token_y_sesion` (línea 776). Cubre el criterio 16.**
- **Opción elegida:** el servicio real con el driver de sesiones `database`.
  - Es la más fiel porque ejecuta `revocarAccesos()` sin cambios: los borrados de las líneas 125 y 128 y la rama de la línea 127.
  - Además, `database` es el valor por defecto de `config/session.php:21`.
  - Un doble del servicio solo demostraría que se deshace lo que hace el doble, no lo que hace `revocarAccesos()`.
- **Fallo provocado:** una `RuntimeException` justo después de que termine `delete from "sessions" where "user_id" = ?`.
- **Punto exacto:** la excepción sale de `AdministracionDesguaces.php:128`, a través de `Connection.php:830`. Esa línea está dentro de `revocarAccesos()`, que se llama en `UsuarioController.php:184`, dentro del `DB::transaction` de la línea 173.
- **Por qué después y no antes:** si fallara antes del borrado, la sesión seguiría ahí aunque no hubiera transacción. Fallando después, la sesión se borra de verdad y su comprobación demuestra el rollback.
- **Aserciones principales:**
  - se ejecutan las cinco escrituras en orden: `update` de `users`, `delete` e `insert` de `model_has_roles`, `delete` de tokens y `delete` de sesiones;
  - en el momento del fallo, consultado dentro de la transacción, ya no hay token ni sesión;
  - después del rollback, el nombre y el correo son los de antes y el hash es idéntico;
  - `Hash::check('Clave-Anterior-1', …)` sigue validando;
  - el rol sigue siendo `['operario']`;
  - el token existe (`assertModelExists`) y la fila de `sessions` existe con su id y `user_id`.
- **Sesión con `SESSION_DRIVER=array`:** no se puede comprobar. `revocarAccesos()` se salta el borrado (línea 127) y el driver `array` no guarda sesiones en la tabla. Por eso la prueba cambia el driver solo durante su ejecución.

## 5. Comandos y resultados

Pint (después de la última edición):
- `vendor/bin/pint --format agent tests/Feature/Web/UsuariosAdminWebTest.php` → `{"tool":"pint","result":"passed"}`

Cada prueba por separado (añadí la ruta del archivo para acotar la ejecución):
- `php artisan test --compact tests/Feature/Web/UsuariosAdminWebTest.php --filter=test_un_fallo_al_asignar_el_rol_deshace_el_alta_de_la_cuenta` → `{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":7,"duration_ms":1051}`
- `php artisan test --compact tests/Feature/Web/UsuariosAdminWebTest.php --filter=test_un_fallo_al_asignar_el_rol_deshace_la_edicion_de_la_cuenta` → `{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":7,"duration_ms":1048}`
- `php artisan test --compact tests/Feature/Web/UsuariosAdminWebTest.php --filter=test_un_fallo_al_revocar_los_accesos_deshace_la_edicion_y_restaura_token_y_sesion` → `{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":12,"duration_ms":1044}`. Antes de añadir la comprobación en el momento del fallo, esta prueba pasó con 10 aserciones.

El archivo completo:
- `php artisan test --compact tests/Feature/Web/UsuariosAdminWebTest.php` → `{"tool":"phpunit","result":"passed","tests":33,"passed":33,"assertions":226,"duration_ms":5966}`

No ha fallado ninguna prueba.

## 6. Bugs de la aplicación

Ninguno: la transacción de `store()` y la de `update()` cubren todas sus escrituras.

Hay dos observaciones fuera del alcance de la tarea:
- `UsuarioRolController.php:31` hace `syncRoles` sin transacción, y el bucle `removeRole` de las líneas 49-51 tampoco la usa. Si falla el `insert`, la cuenta se queda sin rol, es decir, sin acceso.
- `AdministracionDesguaces.php:128` borra las sesiones en la conexión predeterminada y no tiene en cuenta `session.connection`. Solo importa si `SESSION_CONNECTION` apunta a otra conexión.

## 7. Limitaciones

- **SQLite en lugar de MySQL:** la transacción del controlador se ejecuta como un savepoint anidado en la transacción de `RefreshDatabase` sobre SQLite en memoria. No se comprueba una transacción independiente de MySQL.
- **Prueba de mutación sin ejecutar:** no he quitado el `DB::transaction` para ver las pruebas en rojo, porque no puedo modificar `app/`. Por cómo están escritas, sin transacción la prueba 1 dejaría la cuenta creada, la 2 dejaría el nombre nuevo y la cuenta sin rol, y la 3 dejaría los datos cambiados y el token y la sesión borrados.
- **Sentencias atadas a SQLite:** los prefijos SQL usan las comillas de SQLite (`"users"`) y solo valen con la conexión de pruebas.
- **Fallos simulados:** los fallos son excepciones provocadas, no errores reales de la base de datos. El mensaje evita los textos de bloqueo que Laravel trata como error de concurrencia.
- **Fila de sesión creada a mano:** la fila de `sessions` se crea con el query builder (`sesionAbiertaDe`, línea 159) porque esa tabla no tiene modelo ni factory.

RESULTADO: VERDE
