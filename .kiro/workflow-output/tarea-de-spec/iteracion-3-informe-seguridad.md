# Iteración 3: informe original del agente seguridad-auditoria (revisión final)

Copia literal, sin cambios. Fuente: línea 2341 de messages.jsonl (2026-12-21T01:49:36.265Z UTC), resultado de invoke_sub_agent con el agente seguridad-auditoria.

---

Herramientas disponibles: list_directory, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, file_search, grep_search, read_code, load_resource, tool_call, report_progress, user_input. Con load_resource se pueden cargar tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::record-rule y tool::laravel-boost::search-docs, y las skills crud-completo, deploying-to-cloud, infer-conventions, laravel-best-practices, tailwindcss-development y testing-best-practices.

He cargado las skills `laravel-best-practices` y `testing-best-practices`. No he usado ninguna herramienta de `laravel-boost` ni he leído `.env`, aunque está abierto en el editor.

## 2. Estado de N1 y N2

**N1: cerrado.** La frase «misma clave y mismo usuario» ya no está en el archivo. `DOCUMENTACION_INVENTARIO.md:108-126` coincide con el código:
- **`:109`:** la regla `['required', 'string', 'uuid']` (`PiezaApiController.php:66` y `MovimientoApiController.php:64`).
- **`:111`:** el 422 genérico en `clave_envio` (`InventarioPiezas.php:376-380`).
- **Alta, `:114-117`:** recoge las cuatro condiciones del código y ninguna más:
  - el usuario y la acción `entrada` (`:370-371`);
  - el primer movimiento de la pieza (`:401-404`);
  - `piezas.id_usuario` (`:400`);
  - la sede actual (`:396-399`).
- **Movimiento, `:120-121`:** el usuario, la pieza y la acción (`:370-373`). `ExisteEnMiSede` rechaza en `id_pieza` una pieza archivada o de otra sede antes de llegar a `registrar()`:
  - la regla está en `MovimientoApiController.php:57` y comprueba en `ExisteEnMiSede.php:29`;
  - el scope de sede conserva el borrado lógico de la pieza (`Pieza.php:124-127` y `RestringidoPorDesguace.php:30`).
- **(a) `:125` y (b) `:126`:** coinciden con el código. La premisa de (a) es cierta: hoy solo `darDeAlta()` crea piezas (`PiezaController.php:77`, `PiezaApiController.php:71` y `DatabaseSeeder.php:171`).
- **PHPDoc:** `PiezaApiController.php:55-58` y `MovimientoApiController.php:48-52` dicen lo mismo con «solo si» y no prometen nada más.
- Una frase de `:110` promete más de lo que hace el código (ver N4). No reabre N1.

**N2: cerrado.**
- **`PiezasWebTest.php:452-458`:** dos `POST` con la misma clave, el mismo `$gerente` y `from(route('piezas.create'))`, y en los dos `assertRedirect(route('piezas.show', $pieza))`. Un rechazo volvería a `piezas.create`. QA lo comprobó con una mutación: la prueba falló en `:458`.
- **`:459-469`:** quedan 1 pieza con stock 5, 1 Entrada con la clave y saldo de 0 a 5, y 1 registro. La prueba cumple `testing-best-practices`: valores conocidos, `assertSame` y resultado completo.
- **Ejecución:** `PiezasWebTest` pasa 26/26 a las 02:31:46, con 175 aserciones. En la iteración 2 tenía 166; las 9 nuevas son de esta prueba.
- **Corrijo lo que dije en la iteración 2:**
  - `InventarioPiezasWebTest.php:184-185` y `:193-194` usan `assertRedirect()` sin URL, así que no prueban que el reenvío se acepte.
  - `MovimientosWebTest.php:333-334` sí lo prueba: un rechazo volvería a `movimientos.create`, que es la URL previa que fija `:74`.

**Los cambios de la iteración 3 no tocan la lógica:**
- **Controladores:** contra `HEAD`, los únicos cambios de código son los que ya revisé en la iteración 2 (la regla, el fallback y el `use Str`). El resto es PHPDoc, y por eso las reglas bajan una línea (63→64 y 65→66).
- **`InventarioPiezas.php`:** no se ha guardado en esta iteración. Su último `pint-al-guardar` es `kiro-hooks.log:24`, de las 01:28:44, y mis referencias de la iteración 2 siguen siendo válidas.
- **Log de hooks:** las 4 últimas líneas son `kiro-hooks.log:25-28`, de las 02:27:47 a las 02:27:50.
  - Pint termina con salida 0 en los dos controladores.
  - `tests-api-al-guardar` da 102 pruebas que pasan y 1 que falla. El log no dice cuál falla, pero cuadra con la de `fecha_hora`: entra en `--filter=Api` y falla siempre.
- **Recuentos:** respecto a la iteración 2 solo cambia `PiezasWebTest`. Los otros 9 archivos tienen las mismas pruebas y aserciones.
- **Diff:** `git diff --check` no da avisos en los 4 archivos. No cambian las rutas, `config`, las dependencias, las migraciones antiguas ni `phpunit.xml`. El texto nuevo no contiene secretos.

## 3. Criterios

| # | Estado | Evidencia |
|---|---|---|
| 1 | Cumple | `MovimientoApiTest:258` y `:279`. |
| 2 | Cumple | `MovimientoApiController.php:64` y `PiezaApiController.php:66`, sin fallback (`:86` y `:76`). Las líneas se desplazan por el PHPDoc. |
| 3 | **Cumple salvo un caso preexistente (cambia; antes «Cumple»)** | `InventarioPiezas.php:370-374`. API: `MovimientoApiTest:301`, `:321`, `:354` y `:413`. Web: `PiezasWebTest:452-458` (nueva) y `MovimientosWebTest:333-334`. Repetir una retirada de ficha da 422 (N3). |
| 4 | Cumple | `:472`, `:488`, `:509`, `:526`, `:542`, `:563`, `:585`, `:384`, `:446`, `:608` y `:635`. |
| 5 | Cumple | Lo he repetido después de la iteración 3: `clave_envio.*opcional` no da resultados. |
| 6 | Cumple | `InventarioPiezas.php:68-72` y `:132-134`. Pruebas `:724` y `:752`. |
| 7 | Cumple | Mismas pruebas, con `app.debug=false`. En producción depende de `APP_DEBUG`. |
| 8 | Cumple | `git diff --stat -- database/migrations` sale vacío. |
| 9 | Cumple | `:819` y `:840`. |
| 10 | Cumple | `:859`. |
| 11 | No verificable en esta fase | Requiere confirmación y acceso a MariaDB (I4). |
| 12 | Cumple | `:354` y `:384`. |
| 13 | Cumple | `:413`, `:446` y `:635`. |
| 14 | Cumple | `git diff phpunit.xml` sale vacío. `phpunit.xml:26-28` usa SQLite `:memory:`. No existen `.env.testing` ni `bootstrap/cache/config.php`. |
| 15 | Cumple | `UsuarioController.php` no cambia desde la iteración 2: tiene el mismo hash en los dos estados iniciales y no hay disparos de Pint. `UsuariosAdminWebTest` pasa 33/33. |
| 16 | Cumple | Igual que el 15. |
| 17 | Cumple | 33/33 a las 02:31:59. |
| 18 | Cumple | `git diff` de `UsuarioApiController.php` sale vacío. Pasan 3/3, 22/22 y 21/21. |
| 19 | Cumple | `SpatieSeedersTest` pasa 15/15. |
| 20 | Cumple | Está dentro de `UsuariosAdminWebTest` (33/33). |
| 21 | Cumple, según las evidencias | Pint da `passed` en los 3 archivos PHP de esta iteración, y `kiro-hooks.log:25-26` registra `salida_pint=0`. Las 8 clases del filtro y `MovimientoApiTest` pasan por separado (181/181). Mi perfil no me deja ejecutar Pint. |

Solo cambia el estado del criterio 3. En el 2 y el 5 se actualizan las evidencias.

## 4. Hallazgos nuevos

**N3. Baja, sin impacto de seguridad. Fuera del alcance y preexistente.** `app/Http/Controllers/Api/MovimientoApiController.php:57` y `app/Services/InventarioPiezas.php:173`.
- **Qué ocurre:** la retirada (`retirar_ficha=true`) archiva la pieza (`:173`). Si se repite con la misma clave después de completarse, `ExisteEnMiSede` rechaza `id_pieza` antes de mirar la clave. La respuesta es 422 y no el 201 del criterio 3.
- **Por qué no es de seguridad:**
  - No se registra nada, porque cualquier otro movimiento sobre esa pieza también se rechaza.
  - El mensaje es el mismo que para una pieza inexistente.
  - Según el código, dos envíos simultáneos sí terminan en 201 por el `catch` (`InventarioPiezas.php:129-137`).
- **Es preexistente:**
  - La regla de `id_pieza` es la misma que en `HEAD`.
  - En la web, cualquier envío sobre una pieza archivada da 404 (`MovimientosWebTest.php:339-345`).
  - `DELETE /api/piezas/{id}` genera la clave en el servidor (`PiezaApiController.php:118`), así que un reintento da 404.
- **Documentación y pruebas:** `DOCUMENTACION_INVENTARIO.md:121` ya avisa del 422 en `id_pieza` para una pieza archivada, pero no nombra este caso. Ninguna prueba lo cubre.
- **Recomendación:** documentarlo como (c) en `:123-126`. Si el cliente necesita el 201, hacerlo idempotente en una tarea aparte, con:
  - pruebas: 201 para el mismo usuario, y 422 para otro usuario y para otra sede;
  - una revisión de seguridad, porque leería una pieza archivada fuera de `ExisteEnMiSede`.
- **Agente:** backend, y qa si cambia el código. OWASP: no aplica.

**N4. Informativa. Dentro del alcance (texto de N1).** `DOCUMENTACION_INVENTARIO.md:110`.
- **Qué ocurre:** el texto dice que en un reenvío «el resto del cuerpo se valida igual». En `POST /api/movimientos` solo se aplican la validación de la petición (`MovimientoApiController.php:56-65`) y el permiso de retirada (`:69-71`).
  - El reenvío sale en `InventarioPiezas.php:97-99`, antes de las comprobaciones de la operación (`:106-125` y `:192-202`): cantidad, hueco, motivo, origen de la sede y existencias.
  - Por ejemplo, repetir una venta sin `cantidad` da 201, mientras que el primer envío sin `cantidad` da 422.
  - En el alta no hay diferencia. No se registra nada ni se devuelven datos de otro usuario.
- **Recomendación:** sustituir la frase por «El resto del cuerpo pasa la validación de la petición (tipos, límites y `ExisteEnMiSede`), pero no se compara con el del primer envío ni se le aplican las comprobaciones de la operación».
- **Agente:** backend. OWASP: no aplica. No bloquea.

## 5. Pendiente o fuera del alcance

- **P1** (alta, preexistente): las dependencias tienen 73 avisos en 13 paquetes, y `ws` sale como alto. No he repetido `composer audit`; `composer.lock` y `package-lock.json` no cambian.
- **P2** (media): los patrones `git diff*`, `git log*`, `git show*` y `npm audit*` de `.kiro/agents/*.json` admiten `--no-index`, `--output` y `npm audit fix`.
- **P3** (baja): no existe `config/cors.php`, así que se aplica el CORS por defecto (cualquier origen, sin credenciales).
- **P4** (baja): `AdministracionDesguaces.php:127-128` borra las sesiones de la conexión predeterminada y no de `session.connection`.
- **P5** (baja): `UsuarioController.php:168` valida antes de `gestionable()`. Una cuenta de otra sede da 422 en lugar de 404, y `unique` confirma si existe un correo.
- **P6** (baja): el alta y el cambio de rol no van en transacción (`UsuarioApiController::store` y `UsuarioRolController.php:31` y `:49-51`).
- **P7** (informativa): `copiar-sqlite-a-mysql.php:74` copia sesiones y tokens, y `:197` imprime `getMessage()`.
- **P8** (informativa): `seguridad-auditoria.json:5` permite `last-error` y `read-log-entries`, y el catálogo sigue listando `database-query`.
- **P9** (informativa): no existe `.env.example`.
- **P10** (informativa): el steering prohíbe aceptar roles en `store()` y `update()`, lo que contradice `DOCUMENTACION_ACCESO_POR_DESGUACE.md` §5 y `UsuarioController.php:108` y `:180`.
- **I2** (opcional): el reenvío no compara el cuerpo con el del primer envío. Ahora consta en `DOCUMENTACION_INVENTARIO.md:110`.
- **I4:** ninguna prueba ejecuta el CHECK de MySQL o MariaDB, y el `down()` no se ha ejecutado nunca. El criterio 11 sigue pendiente de confirmación.
- **(a):** documentado en `:125`. Cerrarlo del todo requiere marcar la Entrada inicial con una migración; exigir `saldo_anterior === 0` lo cierra solo en parte.
- **(b):** documentado en `:126`. Requiere la misma marca.
- **Retirada de ficha repetida (N3):** falta decidir si se documenta como (c) o se corrige.
- **N4:** hay que ajustar el texto de `:110`.
- **`fecha_hora`:** `RegistroSistemaApiTest.php:52` sigue fallando. Es anterior a estas tareas y queda fuera del alcance.

## 6. Limitaciones

- **Pruebas y Pint:** no los he ejecutado. Los resultados vienen de `iteracion-3-pruebas-verificacion.txt`, de los informes y del log de hooks. Tampoco he repetido la mutación de QA.
- **Diff de la iteración 3:** los cambios no están versionados (`HEAD` sigue en `4941e91`), así que no puedo aislarlo. Lo he deducido de cuatro fuentes: el diff contra `HEAD`, el log de hooks, los recuentos de pruebas y los informes.
  - Mi perfil no permite `Get-FileHash`, así que no he podido recalcular los hashes del estado inicial.
  - Los cambios en la documentación, las vistas y las pruebas no disparan hooks. Para esos archivos dependo de los informes y de los recuentos.
- **Concurrencia:** SQLite no la demuestra. Lo que digo en N3 sobre los envíos simultáneos sale de leer el código.
- **Herramientas:** no he usado `database-schema` porque esta iteración no toca el esquema. El perfil bloqueó `git --no-pager diff`, así que usé `git diff`.
- **Archivos sin versionar:** siguen sin versionar `tests/Support/LeeFormularios.php`, `tests/Feature/Api/MovimientoApiTest.php` y la migración `2026_12_20_221417_…`. Si el commit no incluye el trait, fallarán `MovimientosWebTest` y `PiezasWebTest`.

VEREDICTO: APROBADO
