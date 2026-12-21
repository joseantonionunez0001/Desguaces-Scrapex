# Estado de la práctica de Kiro

Rama: `Jose-Antonio`. Actualizado el 21 de diciembre de 2026, para que Antonio pueda continuar.

## Resumen

La rama `Jose-Antonio` ya incluye el trabajo de Antonio (`Antonio-Castaño-v2`, integrado también en `Desarrollo`). Encima de ese trabajo se ha hecho lo siguiente:

- **Agentes:** los cuatro perfiles tienen ahora herramientas y permisos que Kiro aplica de verdad.
- **Specs:** se han implementado y verificado las tareas pendientes de dos specs mediante un workflow de varios agentes.
- **Servidores MCP:** se han demostrado los tres.
- **Power:** se ha creado y probado un Power de base de datos.
- **Base de datos:** la aplicación usa ahora MySQL (`desguacetfg`), con los datos copiados de la antigua SQLite.

De los ocho apartados de la práctica, siete tienen evidencias. Falta **Remote SSH**.

## Estado de los ocho apartados

| # | Apartado | Estado | Evidencia principal |
|---|---|---|---|
| 1 | Specs | Hecho, con tareas pendientes de decisión | `.kiro/specs/*/tasks.md` y `.kiro/workflow-output/tarea-de-spec/informe-final.md` |
| 2 | Hooks | Hecho, con disparos reales | `.kiro/evidencias/hooks-disparos.md` |
| 3 | Steering y skills | Hecho | `.kiro/steering/` y `.kiro/skills/crud-completo/` (aplicada para crear Proveedor) |
| 4 | Servidores MCP | Hecho, los tres demostrados | `.kiro/evidencias/mcp-servers.md` |
| 5 | Powers | Hecho, con activación real | `.kiro/evidencias/powers.md` |
| 6 | Remote SSH | **Pendiente** | Hace falta un servidor Linux con acceso SSH |
| 7 | Agentes especializados | Hecho, los cuatro trabajando | `.kiro/agents/` e informes de `.kiro/workflow-output/tarea-de-spec/` |
| 8 | Workflows | Hecho, orquestado a mano (ver más abajo) | `.kiro/workflows/tarea-de-spec.workflow.json` e `informe-final.md` |

## Funcionalidades implementadas en esta tanda

**Clave de envío en la API**

- `clave_envio` es obligatoria en `POST /api/movimientos` y en `POST /api/piezas`.
- Un reenvío con la misma clave devuelve lo que ya estaba registrado. Solo vale si la operación la hizo el mismo usuario y, en el alta de una pieza, si es la entrada inicial en su sede actual.
- Las claves ajenas responden 422 con un mensaje genérico, sin datos de otra sede.
- Código: `app/Services/InventarioPiezas.php`.

**Errores de unicidad**

- Un error de unicidad que no viene de la clave se propaga como 500, sin SQL y sin dejar nada registrado.

**Cantidades negativas**

- Migración nueva `2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table`: añade un `CHECK cantidad >= 0` en MySQL y MariaDB, y triggers en SQLite.
- **No está aplicada** en `desguacetfg`.

**Transacciones en usuarios**

- `Web\UsuarioController::store` y `update` hacen dentro de una misma transacción tres cosas: guardar la cuenta, asignar el rol y revocar los accesos.

**Interfaz**

- Accesibilidad del doble factor, del banner de cookies y del selector de tema.
- Los formularios de movimientos y de altas de pieza generan una clave nueva cuando la anterior se rechaza, y muestran el aviso.

**Documentación**

- `DOCUMENTACION_INVENTARIO.md` incluye ahora el contrato del reenvío y las limitaciones conocidas (a) y (b).

## Archivos y carpetas relevantes

| Ruta | Contenido |
|---|---|
| `.kiro/agents/` | `backend`, `frontend`, `qa` y `seguridad-auditoria`, con `tools`, `permissions`, `resources` y `mcpServers` |
| `.kiro/hooks/` y `.kiro/scripts/` | Los dos hooks y sus scripts de PowerShell |
| `.kiro/steering/` | `coding-standards.md`, `api-convenciones.md` (se carga con los archivos de la API) y `seguridad.md` (siempre) |
| `.kiro/skills/` | `crud-completo` y las skills de Laravel Boost |
| `.kiro/specs/` | `aislamiento-desguace`, `movimientos-existencias` y `roles-permisos` |
| `.kiro/workflows/` | Receta `tarea-de-spec.workflow.json` |
| `.kiro/powers/scrapex-base-de-datos/` | El Power (`plugin.json`, instrucciones, steering y dos skills) |
| `.kiro/settings/mcp.json` | Servidor `laravel-boost` (sin secretos) |
| `.kiro/workflow-output/tarea-de-spec/` | Informes literales de cada agente, verificaciones e informe final, ya saneados |
| `.kiro/evidencias/` | Evidencias de MCP, Powers y hooks |

## Specs: completadas y pendientes

**movimientos-existencias**

- Completadas y verificadas: tareas 2 y 3, y subtareas 4.1 y 5.1.
- **4.2 (pendiente):** probar el `CHECK` y el `down()` de la migración en MySQL o MariaDB. Hasta ahora solo se ha probado en SQLite. Aplicar la migración necesita confirmación.
- **5.2 (pendiente):** concurrencia real con dos conexiones en MySQL. Lo que hay es una simulación determinista del intercalado, no concurrencia real.
- **6 (pendiente):** el índice del stock pendiente de ubicar. Requiere una decisión del equipo sobre el modelo de datos.

**roles-permisos**

- Tareas 4, 5 y 6 completadas. La 5 se resolvió con la tarea 6 de aislamiento, sin código nuevo.

**aislamiento-desguace**

- Tareas 1 a 4, 6 y 7 completadas (las hizo Antonio).
- **5 (pendiente):** decidir entre un mensaje genérico o índices por sede en los errores de unicidad de correo, matrícula y número de bastidor.

## Hooks

- `pint-al-guardar`: se activa con `PostFileSave` en `app/`, `routes/` y `database/`, y formatea con Pint el archivo guardado.
- `tests-api-al-guardar`: se activa con `PostFileSave` en los controladores de la API y en `routes/api.php`, y ejecuta `php artisan test --filter=Api`.
- Kiro los disparó solo mientras trabajaban los agentes: 22 veces el de Pint y 6 el de pruebas.
- El registro original está en `storage/logs/kiro-hooks.log`, que es local. La copia saneada es `.kiro/evidencias/hooks-disparos.md`.

## Steering y skills

**Steering**

- `coding-standards.md`: normas generales.
- `api-convenciones.md`: se carga al tocar archivos de la API.
- `seguridad.md`: se carga siempre.

**Skills**

- `crud-completo` es el procedimiento reutilizable. Se aplicó para crear el CRUD de Proveedor.
- Los perfiles de agente cargan estos archivos mediante `resources`.

## Servidores MCP

| Servidor | Dónde está configurado | Demostración |
|---|---|---|
| Laravel Boost | `.kiro/settings/mcp.json` y `.mcp.json` | `database-schema` de `piezas` y `movimientos`. Confirma el índice único de `clave_envio` y que todavía no hay `CHECK` en `cantidad` |
| Context7 | `mcpServers` de los perfiles `backend` y `frontend` | `resolve-library-id` y `query-docs` sobre `DB::transaction`, relacionados con `UsuarioController` |
| Playwright | `mcpServers` del perfil `frontend` | `browser_snapshot` de `/login`: campos etiquetados, `switch` de tema y región de cookies |

Laravel Boost se desconecta a veces y responde `Not connected`. Se arregla pulsando **Reconnect** en el panel MCP Servers de Kiro.

## Power

- **`scrapex-base-de-datos`** usa el formato `plugin.json`. Sus palabras clave son, entre otras, `scrapex-db`, `comprobar inventario`, `verificar existencias` y `migración sqlite mysql`.
- **Instalación:** `kiro-cli powers install <ruta>/.kiro/powers/scrapex-base-de-datos`. Se instala en el perfil de cada usuario, no en el repositorio.
- **Demostración real:** al pedir «comprobar inventario y verificar existencias», Kiro ofreció el Power y el agente cargó su skill `comprobar-inventario` y su steering de protección. Las cinco comprobaciones de solo lectura dieron 0, porque el inventario de `desguacetfg` está vacío.
- **Protección de datos:** cualquier operación que escriba datos, como el script de copia o las migraciones, exige un «sí» explícito.

## Agentes especializados

| Agente | Función | Límite |
|---|---|---|
| `backend` | Controladores, servicios, migraciones y documentación | No escribe en `tests/` ni en `resources/`. `migrate` pide confirmación |
| `frontend` | Vistas, accesibilidad y estilos. Usa Playwright | Solo escribe en `resources/views`, `resources/css` y `resources/js` |
| `qa` | Escribe y ejecuta pruebas | Solo escribe en `tests/`. No corrige la aplicación |
| `seguridad-auditoria` | Revisiones y criterios de seguridad | Solo lectura. No puede escribir ni leer `.env` |

## Workflow `tarea-de-spec`

**Fases**

1. Análisis de seguridad, que fijó 21 criterios.
2. Implementación (backend).
3. Pruebas (QA).
4. Revisión de seguridad.

Después hubo dos iteraciones de corrección más, hasta llegar al máximo de tres. El cierre lo hizo backend.

**Resultado:** QA en VERDE y seguridad con veredicto APROBADO.

**Validaciones entre fases**

- Se calculó el SHA-256 de los archivos antes y después de cada agente, para comprobar que ninguno escribió fuera de su zona.
- Se tomaron fotos de solo lectura de `desguacetfg` antes y después. Son idénticas.
- Después de cada fase, el orquestador volvió a ejecutar las pruebas.

### Qué fue automático y qué fue manual

- **Automático (lo hizo Kiro):**
  - los disparos de los hooks;
  - la carga del steering y las skills;
  - la aplicación de los permisos de cada agente;
  - la oferta del Power por palabras clave.
- **Manual:** la receta del workflow no se lanzó con el motor de workflows, porque la sesión no tenía esa herramienta. El orquestador ejecutó cada paso con `invoke_sub_agent`, siguiendo el orden de la receta, y evaluó a mano las condiciones `RESULTADO: VERDE` y `VEREDICTO: APROBADO`. La receta tampoco se ha validado con `validate_workflow`.

## Resultados de las últimas pruebas

Ejecutadas el 21 de diciembre de 2026, archivo por archivo, sobre SQLite en memoria: **184 de 184** pruebas superadas, tras corregir `fecha_hora` en el commit `4d9c4a5`.

| Archivo | Resultado |
|---|---|
| MovimientoApiTest | 32/32 |
| AutorizacionApiTest | 22/22 |
| AccesoPorDesguaceTest | 21/21 |
| AccesoUsuariosApiTest | 3/3 |
| PiezasWebTest | 26/26 |
| MovimientosWebTest | 18/18 |
| InventarioPiezasWebTest | 11/11 |
| UsuariosAdminWebTest | 33/33 |
| SpatieSeedersTest | 15/15 |
| RegistroSistemaApiTest | 3/3 |

La prueba `RegistroSistemaApiTest::test_la_fecha_del_registro_la_fija_el_servidor` estaba en rojo a propósito. Ya pasa: desde el commit `4d9c4a5`, `RegistroSistemaApiController::store` guarda `now()` e ignora la `fecha_hora` que envía el cliente.

## Incidencias conocidas

- **La prueba de `fecha_hora`:** resuelta en el commit `4d9c4a5`. La fecha del registro de auditoría la fija el servidor.
- **La migración nueva no está aplicada** en `desguacetfg`.
- **El inventario de `desguacetfg` está vacío.** La base solo tiene 1 usuario (administrador de plataforma), 5 roles y 73 permisos, copiados de SQLite.
- **La API de proveedores** responde 403 en `desguacetfg`, porque faltan sus permisos. Se corrige ejecutando `PermissionSeeder` y `RolePermissionSeeder`, con confirmación.
- **El `php` de Herd es un `.bat`**, y el carácter `|` dentro de `--filter` rompe el comando. Hay que ejecutar cada prueba por separado.
- **Laravel Boost se desconecta a veces** (ver «Servidores MCP»).
- **`.env.example` restaurado.** Lo había borrado un commit automático de CyberPanel (`4b85f47`). Se ha recuperado y actualizado con MySQL (`desguacetfg`), Sanctum y las claves del administrador, siempre sin valores secretos.

**Hallazgos de seguridad pendientes.** Ninguno bloquea; el detalle está en `iteracion-3-informe-seguridad.md`.

- **N3:** repetir una retirada de ficha ya registrada responde 422 en lugar de 201.
- **N4:** la frase de `DOCUMENTACION_INVENTARIO.md:110` promete más validación de la que se hace en un reenvío.
- **I2:** un reenvío no compara su cuerpo con el del primer envío.
- **P1 (alto):** `composer audit` da 73 avisos en 13 paquetes, entre ellos uno en `laravel/framework` 13.40.0. Se corrige actualizando, con aprobación.
- **P2 (medio):** los patrones `git diff*` y `npm audit*` de los perfiles de agente admiten `--no-index`, `--output` y `npm audit fix`.

## Configuración local y configuración en el repositorio

**Viaja con el repositorio**

- `.kiro/agents/`, `.kiro/hooks/`, `.kiro/scripts/`, `.kiro/steering/`, `.kiro/skills/`, `.kiro/specs/`, `.kiro/workflows/` y `.kiro/powers/`.
- `.kiro/settings/mcp.json` y `.mcp.json`.
- Las evidencias saneadas.

**Es local de cada ordenador**

- `.env`, con `APP_KEY` y la conexión a la base.
- La base MySQL `desguacetfg`.
- XAMPP y el enlace de Herd (`herd link`).
- La instalación del Power (`~/.kiro/powers/installed.json`).
- Los permisos personales (`~/.kiro/settings/permissions.yaml`).
- La confianza en el workspace.
- El historial y las memorias de Kiro.
- `storage/logs/kiro-hooks.log`.
- Los originales sin sanear de las evidencias (`storage/app/evidencias-originales-20261221/`).

## Trabajo pendiente, por prioridad

1. **Remote SSH (apartado 6):** ejecutar y documentar una tarea en un servidor Linux por SSH, con un entorno limpio y las variables en `.env`, nunca en el chat.
2. **Documento final de la práctica**, que reúna los ocho apartados.
3. **Con confirmación:** aplicar la migración nueva en `desguacetfg` (tarea 4.2) y ejecutar los seeders de permisos de proveedores.
4. **Decidir qué hacer con N3 y N4.** La prueba de `fecha_hora` ya está resuelta.
5. **Con aprobación:** actualizar dependencias (P1) y endurecer los patrones de los agentes (P2).
6. **Decisiones del equipo:** las tareas 5.2 y 6 de movimientos y la 5 de aislamiento.
7. **Integrar `Jose-Antonio` en `Desarrollo`** cuando el equipo lo acuerde.

## Cómo continuar desde otro ordenador

1. Clona el repositorio y cambia a la rama:
   ```bash
   git clone https://github.com/joseantonionunez0001/Desguaces-Scrapex.git
   git checkout Jose-Antonio
   ```
2. Instala las dependencias y compila los recursos:
   ```bash
   composer install
   npm install
   npm run build
   ```
3. Copia `.env.example` a `.env`, rellena las credenciales de tu equipo y genera la clave:
   - Claves: `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=desguacetfg`, `DB_USERNAME`, `DB_PASSWORD`, `SESSION_DRIVER=database` y `MAIL_MAILER=log`.
   - Después ejecuta `php artisan key:generate`.
4. Crea la base `desguacetfg` en MySQL o MariaDB. Después ejecuta `php artisan migrate` y `php artisan db:seed` (este último solo si quieres datos de prueba). La SQLite no está en el repositorio.
5. Sirve la aplicación con Herd (`herd link desguaces-scrapex`) o con `php artisan serve`.
6. En Kiro:
   1. Confía en el workspace.
   2. Comprueba en MCP Servers que `laravel-boost` está conectado.
   3. Instala el Power con `kiro-cli powers install <ruta>/.kiro/powers/scrapex-base-de-datos`.
7. Ejecuta cada archivo de pruebas por separado, por ejemplo `php artisan test --compact tests/Feature/Api/MovimientoApiTest.php`. Las pruebas usan SQLite en memoria y no tocan MySQL.

## Por dónde debe empezar Antonio

1. Lee este documento y `.kiro/workflow-output/tarea-de-spec/informe-final.md`.
2. Prepara el entorno con la sección anterior.
3. Empieza por Remote SSH, que es lo único que falta de los ocho apartados.

Prompt para pegar en Kiro:

```text
Estoy continuando la práctica de Kiro de Desguaces Scrapex en la rama Jose-Antonio.
Lee ESTADO_PRACTICA_KIRO.md y .kiro/workflow-output/tarea-de-spec/informe-final.md
para recuperar el contexto. No repitas el trabajo ya hecho ni marques como completado
nada que no esté demostrado. Lo pendiente principal es el apartado 6, Remote SSH:
ayúdame a ejecutar y documentar una tarea en un servidor Linux por SSH, con entorno
limpio y variables bien gestionadas, sin poner credenciales en el chat ni en el
repositorio. Guarda la evidencia en .kiro/evidencias/remote-ssh.md. No ejecutes
migraciones ni seeders sobre desguacetfg sin pedirme confirmación.
```
