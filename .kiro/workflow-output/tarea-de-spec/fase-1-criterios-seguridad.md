# Los 21 criterios de seguridad de la fase 1 (originales)

Copia literal de la sección CRITERIOS del informe de la fase 1 del agente seguridad-auditoria. Fuente: línea 1150 de messages.jsonl de la sesión de Kiro (resultado de invoke_sub_agent entregado a la sesión principal, 2026-12-20T21:34:46.604Z UTC). El último mensaje guardado en la transcripción de la sub-ejecución 10fa0fe7-2f40-4a50-a628-2475191e8d26 está cortado a 3014 caracteres; esta es la respuesta completa.

El informe completo está en `fase-1-informe-agente-seguridad.md`.

---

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
