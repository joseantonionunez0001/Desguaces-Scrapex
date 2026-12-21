# Iteración 2: informe original del agente seguridad-auditoria (nueva revisión)

Copia literal, sin cambios. Fuente: línea 2172 de messages.jsonl (2026-12-21T01:17:52.646Z UTC), resultado de invoke_sub_agent con el agente seguridad-auditoria.

---

Herramientas disponibles: list_directory, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, file_search, grep_search, read_code, load_resource, tool_call, report_progress, user_input. Con load_resource se pueden cargar tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries, tool::laravel-boost::record-rule y tool::laravel-boost::search-docs, y las skills crud-completo, deploying-to-cloud, infer-conventions, laravel-best-practices, tailwindcss-development y testing-best-practices.

He cargado `database-schema`, que respondió «Not connected», y las skills `laravel-best-practices` y `testing-best-practices`. No he usado `database-query` ni he leído `.env`.

## 2. Estado de B1, I1 e I3

**B1: cerrado.**
- **Código:** en el alta, `reenvioDeLaMismaOperacion()` exige `esLaEntradaInicialDeSuAlta()` (`app/Services/InventarioPiezas.php:372-374`). Ese método comprueba que la categoría del movimiento es de `Acceso::desguaceId($usuario)` (`:396-399`).
  - Se aplica en la comprobación previa (`:47`) y en el `catch` (`:68`).
  - El 422 sale antes del `findOrFail` (`:48` y `:74`).
  - `Acceso::desguaceId()` usa el `id_desguace` del usuario de la petición y memoriza el resultado por usuario y sede (`app/Support/Acceso.php:33-58`). No arrastra la sede anterior.
  - Vale para las peticiones posteriores al cambio de sede, igual que el resto del control de acceso.
- **Pruebas:** `tests/Feature/Api/MovimientoApiTest.php:608` (comprobación previa, con el `PUT /api/usuarios/{id}/desguace` real) y `:635` (`catch`, con 2 intentos de inserción). Las dos comprueban el cuerpo exacto del 422 y que no queda nada en la sede B.

**I1: cerrado, con el residual (a).**
- **Código:** la pieza la registró ese usuario (`:400`) y no tiene movimientos anteriores (`:401-404`).
- **Pruebas:**
  - `:667`: una entrada posterior sobre una pieza propia da 422 y el stock sigue en 5.
  - `:695`: la primera entrada de una pieza de otro usuario da 422. `PiezaFactory` no crea movimientos, así que esta prueba solo depende de `piezas.id_usuario`.
- **Contra la regla anterior:** según QA, las 4 pruebas fallaban con 201 (28/32).

**I3: cerrado.**
- **Código:**
  - Con error en `clave_envio`, el campo oculto lleva la clave nueva que genera `create()` (`resources/views/movimientos/create.blade.php:44` y `resources/views/piezas/_form.blade.php:20`).
  - El mensaje sale en `create.blade.php:15-16` y `_form.blade.php:66-67`, dentro de `x-ui.alert` (`role="alert"`, `components/ui/alert.blade.php:17-19`).
- **Pruebas:** `tests/Feature/Web/MovimientosWebTest.php:271`, `:299` y `:320`, y `tests/Feature/Web/PiezasWebTest.php:407`, `:431` y `:470`.

**Comprobaciones pedidas**
- **Idempotencia:** los reenvíos válidos siguen respondiendo 201 con el mismo id.
  - En el alta: `MovimientoApiTest:321` y `:413`.
  - En movimientos: `:301` y `:354`.
  - En la web: `InventarioPiezasWebTest:181` y `MovimientosWebTest:320`.

  Las condiciones nuevas solo se añaden con `&&` (`InventarioPiezas.php:370-374`), así que no se acepta ningún reenvío que antes se rechazara.
- **Fugas entre sedes:** todos los casos dan el mismo 422 genérico (`:378`), comprobado con `assertExactJson` (`MovimientoApiTest:123-129`). `registrar()` no necesita el cambio:
  - la pieza llega ya filtrada por sede (`MovimientoApiController.php:56` y `:75`, y el route binding en la web);
  - el reenvío exige el mismo `id_pieza` (`:373`).
- **Rendimiento:** un envío normal hace la misma única consulta que antes (`movimientoYaRegistrado`).
  - Las hasta 3 consultas nuevas solo se ejecutan si la clave existe y coinciden el usuario y la acción.
  - Usan la clave primaria y el índice de la clave foránea `movimientos.id_pieza` (`2026_11_23_191646_…:21`).
  - La sede ya está memorizada por el middleware `ExigeDesguaceAsignado`.
- **XSS:** el mensaje y el `value` del campo oculto pasan por `{{ }}`. Además, la clave del cliente solo se vuelve a pintar si ha pasado la regla `uuid`; si no, hay error y se usa la del servidor. Por eso solo puede contener hexadecimales y guiones.
- **Repeticiones:** con un error en otro campo se conserva la clave. En `MovimientosWebTest:320`, dos envíos de la operación corregida dejan 1 movimiento. Ningún Form Request usa `stopOnFirstFailure`.

**Casos abiertos (a) y (b): son aceptables como limitación documentada y no bloquean.**
- **(a)** Solo afecta a piezas antiguas sin movimientos. Hoy solo `darDeAlta()` crea piezas, y siempre con su Entrada.
  - Exige el mismo usuario que registró la pieza y la misma sede.
  - La respuesta solo da una pieza de su sede que ya puede consultar. El efecto es que no se crea la pieza nueva.
  - Endurecimiento opcional: exigir también `saldo_anterior === 0`, que siempre se cumple en un alta. Así se cierra para las piezas antiguas con stock; cerrarlo del todo requiere marcar el movimiento del alta, con una migración.
- **(b)** Exige el mismo usuario, la misma pieza de su sede y la misma acción. El 201 devuelve la entrada del alta, que es suya.
  - Es de la misma familia que I2.
  - Separar este caso haría que el reintento legítimo de la primera entrada de una pieza del caso (a) diera 422. El cliente podría repetirla con otra clave y duplicar la entrada.
- Ninguno de los dos está documentado en el repositorio (ver N1).

**Pruebas nuevas.**
- Ninguna está vacía ni pasa siempre. Cada prueba de la API depende de una sola condición y comprueba el cuerpo exacto, los recuentos y el stock. Además, `:635` confirma que la petición pasa por el `catch`.
- En la web, `:271`, `:299` y `:407` fallarían con las vistas anteriores.
- `:320`, `:431` y `:470` vigilan lo que no debe cambiar. Antes confirman que el error llegó a la vista, con el mensaje del otro campo o con `assertViewHas('errors', …)`.
- El comentario de QA sobre la sesión `json` es correcto:
  - `Store::prepareErrorBagForSerialization()` sustituye `errors` por un array al guardar (`vendor/laravel/framework/src/Illuminate/Session/Store.php:199-214`).
  - `marshalErrorBag()` la reconstruye al arrancar (`:159-175`).
  - La prueba `:470` lo evita comprobando el error en la misma respuesta.

## 3. Criterios

| # | Estado | Evidencia |
|---|---|---|
| 1 | Cumple | `MovimientoApiTest:258` y `:279`: 422 solo en `clave_envio`, sin filas y sin cambio de stock. |
| 2 | Cumple | `MovimientoApiController.php:63` y `PiezaApiController.php:65`, sin fallback. Las mismas pruebas cubren `"abc"`, un entero, un array y `<uuid>-2`. |
| 3 | Cumple | `InventarioPiezas.php:370-374`. `:301`, `:321`, `:354` y `:413`: 201 con el mismo id y una sola fila. |
| 4 | **Cumple (cambia: antes cumple parcialmente)** | Otro usuario `:472` y `:542`, otra sede `:488` y `:563`, otra pieza `:509`, otra acción `:526` y `:585`, `catch` `:384` y `:446`, y el mismo usuario después de cambiar de sede `:608` y `:635`. |
| 5 | Cumple | La búsqueda de `clave_envio.*opcional` no da resultados (comprobado por mí). |
| 6 | Cumple | `InventarioPiezas.php:68-72` y `:132-134`. Pruebas `:724` y `:752`. |
| 7 | Cumple | Mismas pruebas: 500 sin SQL con `app.debug=false` y sin filas nuevas. En producción depende de `APP_DEBUG`. |
| 8 | Cumple | `git diff` de `database/migrations` vacío. El `down()` no se ha ejecutado. |
| 9 | Cumple | `:819` y `:840`. |
| 10 | Cumple | `:859`. |
| 11 | No verificable en esta fase | Sin cambios. Requiere confirmación y acceso a datos (I4). |
| 12 | Cumple | `:354` y `:384`. |
| 13 | Cumple | `:413` y `:446`, y ahora también `:635`. |
| 14 | Cumple | `git diff phpunit.xml` vacío. No existen `.env.testing` ni `bootstrap/cache/config.php`. |
| 15 | Cumple | `UsuarioController.php` no cambia en esta iteración. `UsuariosAdminWebTest` 33/33. |
| 16 | Cumple | Igual que el 15. |
| 17 | Cumple | 33/33 (verificación de las 02:01:09). |
| 18 | Cumple | `git diff` de `UsuarioApiController.php` vacío. Pasan 3/3, 22/22 y 21/21. |
| 19 | Cumple | `SpatieSeedersTest` 15/15. |
| 20 | Cumple | Está dentro de `UsuariosAdminWebTest` (33/33). |
| 21 | Cumple, según las evidencias | Pint dio `passed` en los 5 archivos PHP de esta iteración. Cada clase del filtro y `MovimientoApiTest` pasan por separado. Mi perfil no me deja ejecutar Pint. |

Respecto a la iteración 1 solo cambia el 4.

## 4. Hallazgos nuevos

No hay hallazgos críticos, altos, medios ni bajos. Esta iteración no toca rutas, configuración, CORS, cabeceras ni dependencias, y `git diff --check` no da avisos.

**N1. Informativa.** `DOCUMENTACION_INVENTARIO.md:111` y `app/Http/Controllers/Api/PiezaApiController.php:55-57`.
- **Qué ocurre:** describen el reenvío del alta como «misma clave y mismo usuario». No recogen las dos condiciones nuevas (la sede actual y la Entrada inicial) ni los casos (a) y (b), que solo constan en el informe de backend.
- **Recomendación:** añadir las dos condiciones y los casos (a) y (b) como limitaciones conocidas.
- **Alcance:** dentro (tarea 3). Corrige backend.

**N2. Informativa.** `tests/Feature/Web/PiezasWebTest.php:431`.
- **Qué ocurre:** el PHPDoc dice que un doble envío posterior no duplica la pieza, pero la prueba no lo ejecuta. La prueba existente `InventarioPiezasWebTest.php:184-185` usa `assertRedirect()` sin URL, así que pasaría igual si el segundo envío se rechazara. En la web, el reenvío válido del alta solo queda probado de forma indirecta; en la API sí está probado (`:321` y `:413`).
- **Recomendación (opcional):** en `:431`, enviar dos veces el alta corregida con la misma clave. Comprobar `assertRedirect(route('piezas.show', …))` en los dos envíos y que queda 1 pieza.
- **Alcance:** dentro. Corrige qa.

## 5. Hallazgos preexistentes (P1 a P10)

Siguen igual:
- **P1:** `composer audit --locked` sigue dando 73 avisos en 13 paquetes. `composer.lock` y `package-lock.json` no cambian.
- **P2 y P8:**
  - Los JSON de `.kiro/agents/` siguen permitiendo `git diff*`, `git log*`, `git show*` y `npm audit*` sin excluir `--no-index`, `--output` ni `npm audit fix`.
  - backend sigue permitiendo `config:show*`.
  - `seguridad-auditoria.json:5` incluye `last-error` y `read-log-entries`, y el catálogo sigue listando `database-query`.
- **P3:** no existe `config/cors.php`. `config:show cors` da `api/*` y `sanctum/csrf-cookie`, `allowed_origins *` y `supports_credentials false`.
- **P4:** `AdministracionDesguaces.php:127-128` no cambia.
- **P7:** `copiar-sqlite-a-mysql.php:197` sigue imprimiendo `getMessage()`.
- **P9:** sigue sin existir `.env.example`.
- **P5, P6 y P10:** sus archivos no cambian en esta iteración.
- **Otros:** I2, I4 y la incidencia de `fecha_hora` siguen igual; esa prueba falla en la verificación de las 02:01:20.

## 6. Limitaciones

- No he ejecutado pruebas ni Pint. Los resultados vienen de `iteracion-2-pruebas-verificacion.txt` y de los informes.
  - En ese archivo, `PiezasWebTest` aparece dos veces, y la segunda ejecución tiene la misma hora (02:01:09) que `UsuariosAdminWebTest`.
  - El total de 184 no cuenta la repetición. No cambia el resultado.
- La ejecución contra la regla anterior (28/32) la hizo QA; yo no la he repetido.
- Los cambios de esta tarea no están versionados, así que no puedo aislar el diff de la iteración 2. He revisado el estado actual contra `HEAD`.
- `database-schema` respondió «Not connected», así que los índices los he revisado en las migraciones.
- Las pruebas usan SQLite: no demuestran concurrencia real, `lockForUpdate` ni el CHECK de MySQL. No hay foto de `desguacetfg` posterior a esta iteración.
- He usado `git status`. Lo permite `seguridad-auditoria.json:35`, aunque el texto del perfil no lo cita.
- `tests/Support/LeeFormularios.php`, `MovimientoApiTest.php` y la migración nueva siguen sin versionar. Si el commit no incluye el trait, `MovimientosWebTest` y `PiezasWebTest` fallarán.

VEREDICTO: APROBADO
