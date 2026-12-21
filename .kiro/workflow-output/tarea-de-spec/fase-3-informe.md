# Workflow `tarea-de-spec`, fase 3 (pruebas con el agente QA)

- **Fecha:** 20 y 21 de diciembre de 2026, de 23:48 a 00:21.
- **Rama:** `Jose-Antonio`. HEAD `4941e91`. Los cambios no tienen commit ni se han subido.
- **Receta:** `.kiro/workflows/tarea-de-spec.workflow.json`. Esta fase es el paso `pruebas` del bucle `entrega`.
- **Tareas:**
  - movimientos-existencias: 2, 3, 4 y 5.
  - roles-permisos: 6. La 4 se implementó en la fase 2 y la 5 se cerró sin código.
- **Estado de las tareas:** ninguna está marcada todavía como hecha en los `tasks.md`.

## Agente utilizado

El agente es `qa`, definido en `.kiro/agents/qa.json`. Lo lanzó el orquestador con `invoke_sub_agent`. Su informe literal está en `fase-3-informe-agente-qa.md`.

| Elemento | Configuración del perfil |
|---|---|
| `tools` | `read`, `write`, `shell` y, de `laravel-boost`, solo `database-schema`, `search-docs`, `last-error` y `read-log-entries`. |
| `permissions` | Escribir: solo `tests/**`. Leer `.env`, `.env.*`, `auth.json` o `storage/*.key`: denegado. Consola permitida: `php artisan test`, `make:test`, `phpunit`, `pint`, `git status`, `git diff` y `git log`. Consola denegada: `migrate`, `db:*`, `tinker`, `composer require`, `npm install`, `git commit`, `git push`, `git reset`, `git checkout`, `git clean` y `git stash`. |
| Prueba de que respetó los permisos | Ningún archivo fuera de `tests/` cambió de SHA-256 entre `fase-3-estado-inicial.txt` (23:48) y `fase-3-estado-final.txt` (00:17). |

## Aislamiento de la base de datos

| Comprobación | Resultado |
|---|---|
| `phpunit.xml` | `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=""`, `CACHE_STORE=array` y `SESSION_DRIVER=array`. |
| `php artisan test` | Collision ejecuta `clearEnv()` (`vendor/nunomaduro/collision/src/Adapters/Laravel/Commands/TestCommand.php:97` y `:340-351`). Borra las variables cargadas del `.env` antes de lanzar PHPUnit. |
| Entorno del sistema | No hay variables `DB_*`. Las `<env>` no llevan `force="true"`, así que una variable `DB_*` exportada en el sistema ganaría a `phpunit.xml`. |
| `desguacetfg` antes y después | Idéntica (`fase-3-desguacetfg-antes.txt` y `fase-3-desguacetfg-despues.txt`): 36 tablas, 32 migraciones, 1 usuario con la misma huella, 5 roles, 73 permisos, 124 asignaciones con la misma huella y 9 sesiones. |
| Migración nueva en `desguacetfg` | `2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table` sigue en `Pending`. No se ha aplicado. |
| `git diff phpunit.xml` | Vacío. |

## Archivos modificados en esta fase

Todos están en `tests/`.

| Archivo | Cambio |
|---|---|
| `tests/Feature/Api/MovimientoApiTest.php` | Nuevo. 839 líneas y 28 pruebas. Sustituye `test_example`. |
| `tests/Feature/Auth/SpatieSeedersTest.php` | +25 líneas: 1 prueba nueva. |
| `tests/Feature/Web/UsuariosAdminWebTest.php` | +16 y -10 líneas. La prueba de cuenta sin sede recorre ahora los tres roles de sede. Conserva todas sus aserciones anteriores y añade la gestión de usuarios. |
| `tests/Feature/Api/AccesoPorDesguaceTest.php` | +11 y -3 líneas (hecho antes de la interrupción y revisado en esta fase): `clave_envio` en 7 peticiones. |
| `tests/Feature/Api/AutorizacionApiTest.php` | +2 líneas (hecho antes de la interrupción y revisado en esta fase): `clave_envio` en 1 petición. |

Las líneas eliminadas son solo las 3 peticiones que ganan `clave_envio` y el cuerpo de la prueba de cuenta sin sede, que ahora va dentro del bucle. No se ha quitado ni debilitado ninguna aserción. No hay `markTestSkipped` ni `markTestIncomplete` en los archivos tocados. La única prueba omitida del proyecto ya existía: `VehiculosWebTest.php:313`.

## Pruebas creadas

La lista completa sale de `php vendor/bin/phpunit --testdox` y está en `fase-3-testdox.txt`. Los criterios C1 a C21 son los del análisis de seguridad de la fase 1.

| Criterio | Pruebas en `MovimientoApiTest` |
|---|---|
| Creación correcta (requisitos 1.1 y 1.2) | `una compra valida responde 201 y guarda movimiento saldos existencias y auditoria` |
| Tarea 2, `clave_envio` obligatoria (C1 y C2) | `crear un movimiento sin una clave de envio uuid…` y `dar de alta una pieza sin una clave de envio uuid…`. Cada una prueba sin clave, con `"abc"`, con un entero, con un array y con `"<uuid>-2"`. |
| Reintento secuencial (C3) | `reenviar un movimiento con la misma clave…` y `reenviar un alta con la misma clave…` |
| Tarea 5, intercalado simulado (C12 y C13) | `un reenvio intercalado del mismo usuario…`, `un envio intercalado de otro usuario…`, `un alta reenviada de forma intercalada…` y `un alta intercalada de otro usuario…` |
| Claves ajenas (C4) | Movimientos: otro usuario de la sede, otra sede, otra pieza y otra acción. Alta: otro usuario, otra sede y la clave de un movimiento que no es una entrada. |
| Tarea 3, unicidad ajena a la clave (C6 y C7) | `un alta que choca con el indice unico de existencias…` y `una compra que choca con el indice unico de existencias…` |
| Tarea 4, cantidades (C9 y C10) | `un movimiento con cantidad cero o negativa…`, `un alta con cantidad cero o negativa…`, `la base de datos rechaza insertar…`, `la base de datos rechaza cambiar la cantidad…` y `retirar la ficha de una pieza sin existencias…` |
| Autorización (requisito 4.1) | 401 sin token; 403 para la plataforma; 403 para una cuenta sin sede; 403 para un gerente que pide `retirar_ficha`; 405 en PUT y DELETE con permiso. |

En `tests/Feature/Auth/SpatieSeedersTest.php`, la prueba `sincronizar permisos retira al rol anterior administrador los permisos que tuviera` cubre C19.

En `tests/Feature/Web/UsuariosAdminWebTest.php`, la prueba ampliada `una cuenta sin sede ve el aviso y queda bloqueada` cubre C20 para los tres roles de sede.

Ya estaban cubiertos y no se han duplicado:
- 403 del operario: `AutorizacionApiTest:133` y `:146`, y `AccesoPorDesguaceTest:373`.
- 404 de un movimiento de otra sede: `AccesoPorDesguaceTest:328`.

## Comandos ejecutados y resultados

**Agente QA.** Lanzó estos comandos; los resultados son los que copió en su informe:
- `php artisan test --compact <archivo>`, archivo por archivo, y `--filter` con cada prueba base de la historia 3.
- `vendor/bin/pint --format agent` sobre sus 3 archivos, con rutas explícitas. Resultado: `passed`.
- `git diff` y `git status`.

**Verificación independiente del orquestador.** La salida completa está en `fase-3-pruebas-verificacion.txt`. Cada archivo se ejecutó por separado:

| Comando | Pruebas | Pasan | Fallan | Aserciones |
|---|---|---|---|---|
| `php artisan test --compact tests/Feature/Api/MovimientoApiTest.php` | 28 | 28 | 0 | 269 |
| `php artisan test --compact tests/Feature/Api/AutorizacionApiTest.php` | 22 | 22 | 0 | 83 |
| `php artisan test --compact tests/Feature/Api/AccesoPorDesguaceTest.php` | 21 | 21 | 0 | 294 |
| `php artisan test --compact tests/Feature/Auth/SpatieSeedersTest.php` | 15 | 15 | 0 | 193 |
| `php artisan test --compact tests/Feature/Web/UsuariosAdminWebTest.php` | 30 | 30 | 0 | 200 |
| `php artisan test --compact tests/Feature/Web/InventarioPiezasWebTest.php` | 11 | 11 | 0 | 131 |
| `php artisan test --compact tests/Feature/Web/MovimientosWebTest.php` | 15 | 15 | 0 | 73 |
| `php artisan test --compact tests/Feature/Web/PiezasWebTest.php` | 23 | 23 | 0 | 144 |
| `php artisan test --compact tests/Feature/Api/AccesoUsuariosApiTest.php` | 3 | 3 | 0 | 21 |
| `php artisan test --compact tests/Feature/Api/RegistroSistemaApiTest.php` | 3 | 2 | 1, preexistente | 9 |

En total: 171 pruebas, 170 pasan y 1 falla. La que falla es el fallo preexistente.

Otros criterios comprobados por el orquestador:
- **C5:** `Select-String -Path DOCUMENTACION_INVENTARIO.md,app/Http/Controllers/Api/*.php -Pattern 'clave_envio.*opcional'` da 0 coincidencias.
- **C14:** `git diff --quiet phpunit.xml` devuelve 0, es decir, sin cambios.
- **C18:** `git diff --quiet app/Http/Controllers/Api/UsuarioApiController.php` devuelve 0, es decir, sin cambios.

## Fallo preexistente (no es de esta fase)

`RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor` (`tests/Feature/Api/RegistroSistemaApiTest.php:52`) falla con el mensaje «La fecha guardada (2025-12-20 23:19:36) no coincide con la hora del servidor.». La causa es que `RegistroSistemaApiController::store` guarda la `fecha_hora` que envía el cliente. Antonio dejó esta prueba en rojo a propósito y está fuera de estas specs. No se ha tocado.

## Errores de la aplicación encontrados

QA no encontró ninguno, así que no ha hecho falta volver al agente backend.

## Limitaciones: lo que SQLite en memoria no demuestra

- **Tarea 5:** las pruebas son una simulación determinista de un intercalado, no concurrencia real. SQLite en memoria usa una sola conexión y las peticiones se ejecutan una detrás de otra. Las pruebas reproducen el orden de la carrera:
  - la petición perdedora pasa la comprobación previa;
  - la ganadora registra la operación;
  - la perdedora choca con el índice único.

  `DB::beforeExecuting` comprueba que hubo 2 intentos de inserción para 1 fila. No demuestran los bloqueos ni los deadlocks de MySQL o MariaDB con dos conexiones.
- **`lockForUpdate`:** SQLite no genera `FOR UPDATE`, así que el requisito 2.3 no se demuestra.
- **Tarea 4:** en las pruebas actúan los triggers de SQLite. El CHECK `movimientos_cantidad_no_negativa` de MySQL, MariaDB y PostgreSQL no se ejecuta en esta suite. No se ha comprobado en ninguna base MySQL porque esta fase prohíbe aplicar migraciones en `desguacetfg`. Tampoco se ha probado el `down()` de la migración (parte de C8).
- **`unsigned`:** SQLite no lo aplica, así que el requisito 2.2 no se demuestra.
- **`NULL` en índices únicos:** el stock pendiente de ubicar sigue sin protección por índice. Es la tarea 6 de movimientos-existencias, pendiente de decisión.

## Tareas de las specs verificadas (sin marcar todavía)

| Spec y tarea | Estado tras la fase 3 |
|---|---|
| movimientos-existencias 2 | Verificada: C1, C2 y C5. |
| movimientos-existencias 3 | Verificada: C3, C4, C6 y C7. |
| movimientos-existencias 4 | Verificada solo en SQLite (triggers): C9 y C10. Falta el CHECK en MySQL o MariaDB (C11) y el `down()` (parte de C8). |
| movimientos-existencias 5 | Verificada como simulación determinista del intercalado: C12 y C13. No es concurrencia real. |
| roles-permisos 4 | Implementada en la fase 2. Las 30 pruebas de `UsuariosAdminWebTest` pasan (C17), pero ninguna prueba fuerza el rollback de las transacciones: C15 y C16 siguen sin verificar. |
| roles-permisos 5 | Cerrada sin código (resuelta por aislamiento-desguace 6). `AccesoUsuariosApiTest` pasa 3/3 y `UsuarioApiController.php` no ha cambiado (C18). |
| roles-permisos 6 | Verificada: las pruebas base de la historia 3 pasan, más C19 y C20. |

## Archivos de evidencia

Todos están en esta carpeta:
- `fase-3-estado-inicial.txt`: git y SHA-256 de los archivos fuera de `tests/` antes de lanzar QA.
- `fase-3-estado-final.txt`: git después de QA, archivos cambiados fuera de `tests/` (ninguno), omisiones y líneas eliminadas.
- `fase-3-desguacetfg-antes.txt` y `fase-3-desguacetfg-despues.txt`: fotos de solo lectura de la base MySQL.
- `fase-3-pruebas-verificacion.txt`: salida de cada ejecución independiente.
- `fase-3-testdox.txt`: nombres de las pruebas con su resultado.
- `fase-3-informe-agente-qa.md`: informe literal del agente QA.
- `storage/logs/kiro-hooks.log` (fuera de esta carpeta e ignorado por git): disparos de los hooks en la fase 2. En esta fase no se disparó ninguno, porque QA solo escribe en `tests/`.

RESULTADO: VERDE
