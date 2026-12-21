# Apartado 5: Powers

- **Fecha:** 21 de diciembre de 2026.
- **Rama:** `Jose-Antonio`.

## Nombre y finalidad

**`scrapex-base-de-datos`** es un Power personalizado creado con el formato Agent Plugins (`plugin.json`). Cuando la conversación trata de la base de datos de Scrapex, pone a disposición del agente tres cosas:

- la estructura y las relaciones del inventario;
- un procedimiento para comprobar su integridad en solo lectura;
- el procedimiento de migración de SQLite a MySQL.

Todo ello va acompañado de una regla: cualquier operación que modifique datos necesita una autorización expresa.

## Estructura de archivos

```text
.kiro/powers/scrapex-base-de-datos/
├── plugin.json                       Manifiesto: nombre, descripción y palabras clave
├── dev.kiro/
│   ├── INSTRUCTIONS.md               Resumen del Power: estructura y relaciones de las tablas
│   └── steering/
│       └── proteccion-datos.md       Solo lectura por defecto y autorización expresa para escribir
└── skills/
    ├── comprobar-inventario/
    │   └── SKILL.md                  Cinco comprobaciones SELECT de integridad del inventario
    └── copiar-sqlite-a-mysql/
        ├── SKILL.md                  Migración con copia de seguridad y autorización previa
        └── scripts/
            └── copiar-sqlite-a-mysql.php   Script existente, reutilizado (no se ha ejecutado en este apartado)
```

El Power no incluye un servidor MCP propio. Usa el servidor `laravel-boost` que ya tiene el proyecto.

## Palabras clave de activación

Están en `plugin.json`:

- `scrapex-db`
- `base de datos scrapex`
- `comprobar inventario`
- `migración sqlite mysql` (también sin tilde)
- `verificar existencias`
- `integridad del inventario`
- `desguacetfg`

## Instalación

El Power se instaló con la CLI de Kiro:

```text
kiro-cli powers install .kiro\powers\scrapex-base-de-datos
Installed power "scrapex-base-de-datos"
```

Tras la instalación, `~/.kiro/powers/installed.json` contiene `{"name": "scrapex-base-de-datos"}`.

## Demostración real de activación

### Petición del usuario

> Quiero comprobar inventario y verificar existencias en la base de datos Scrapex. Comprueba la integridad del inventario utilizando exclusivamente operaciones de lectura.

**Palabras clave detectadas:** «comprobar inventario», «verificar existencias», «base de datos Scrapex» e «integridad del inventario».

### Cómo se activó el Power

1. **Kiro puso el Power a disposición.** Con el Power ya instalado, Kiro lo incluyó en el catálogo de recursos de la sesión, bajo la categoría *Plugin*, junto con su descripción y sus palabras clave. Sus recursos aparecían con estos identificadores:
   - `plugin::scrapex-base-de-datos::skill::comprobar-inventario`
   - `plugin::scrapex-base-de-datos::skill::copiar-sqlite-a-mysql`
   - `plugin::scrapex-base-de-datos::steering::proteccion-datos.md`
2. **El agente cargó los recursos.** La petición coincidía con las palabras clave, así que el agente cargó con `load_resource` solo los dos recursos que necesitaba la tarea:
   - la skill `comprobar-inventario`;
   - el steering `proteccion-datos.md`.

   No cargó la skill de migración, porque no hacía falta.

Esta es la forma en que Kiro activa los Powers. Kiro registra el Power y lo ofrece según sus palabras clave, y el agente carga sus recursos cuando la tarea coincide. El agente no leyó los archivos de la carpeta a mano: el contenido llegó a través del mecanismo de Powers de Kiro.

### Skill y steering utilizados

- **Skill `comprobar-inventario`:** marcó los pasos. Primero, confirmar la conexión y la estructura. Después, ejecutar las cinco comprobaciones. Por último, informar en una tabla con el resultado esperado y el real.
- **Steering `proteccion-datos.md`:** obligó a usar solo operaciones de lectura (`database-schema` y `database-query`, que solo admite `SELECT`, `SHOW`, `EXPLAIN` y `DESCRIBE`). También prohíbe mostrar tokens, contraseñas o datos de sesiones.

### Herramientas MCP utilizadas (servidor `laravel-boost`)

| Herramienta | Uso | Resultado |
|---|---|---|
| `database-connections` | Confirmar la conexión activa | `default_connection: mysql` |
| `database-schema` | Estructura de `existencias_pieza` (modo resumen) | Columnas `id_existencia`, `id_pieza`, `id_etiqueta` y `cantidad` (`int(10) unsigned`) |
| `database-query` | Las cinco comprobaciones de la skill, en tres consultas `SELECT` | Ver la tabla siguiente |

### Las cinco comprobaciones y sus resultados reales

| Comprobación | Resultado esperado | Resultado real | ¿Cumple? |
|---|---|---|---|
| 1. Volumen: piezas activas / existencias / movimientos | Informativo | 0 / 0 / 0 | — |
| 2. Piezas cuyo `stock` no coincide con la suma de sus existencias | 0 | 0 | Sí |
| 3. Movimientos con cantidad negativa | 0 | 0 | Sí |
| 4. Existencias con cantidad 0 que deberían haberse borrado | 0 | 0 | Sí |
| 5. Piezas cuyo último saldo de movimiento no coincide con el stock | 0 | 0 | Sí |

Durante la demostración no se modificó ningún archivo ni ningún dato.

### Aclaración: el inventario está vacío

La base `desguacetfg` todavía no tiene piezas, existencias ni movimientos. Los datos que se copiaron de la base SQLite anterior son solo usuarios, roles y permisos.

Por eso las comprobaciones 2 a 5 se cumplen sin que haya nada que revisar. La demostración prueba que el Power se activa y que el procedimiento funciona sobre la base real, pero no prueba la calidad de un inventario con datos. Cuando haya piezas registradas, la misma petición dará un resultado significativo.

## Ventajas frente a un prompt normal

| Aspecto | Prompt normal | Con el Power |
|---|---|---|
| **Contexto** | En cada conversación hay que explicar cómo se relacionan `piezas`, `existencias_pieza` y `movimientos`. | Se carga solo cuando aparecen las palabras clave. |
| **Procedimiento** | El agente improvisa las consultas y puede olvidar alguna comprobación. | Siempre son las mismas cinco comprobaciones, con el resultado esperado de cada una. Los resultados se pueden comparar entre ejecuciones. |
| **Seguridad** | Depende de que la persona recuerde pedir solo lectura. | El steering obliga a trabajar en solo lectura y a pedir autorización antes de migrar, sembrar, ejecutar el script o escribir. |
| **Uso del contexto** | Si estas reglas estuvieran en el steering general, se cargarían en todas las conversaciones. | Solo se cargan cuando la tarea las necesita. En la demostración se cargaron 2 de los 3 recursos. |
| **Reutilización** | El conocimiento se queda en el historial de una conversación. | Es una carpeta versionable que cualquier compañero del equipo puede instalar con un comando. |

## Ejemplo reproducible

1. Instala el Power, solo la primera vez:

   ```text
   kiro-cli powers install <ruta del proyecto>\.kiro\powers\scrapex-base-de-datos
   ```

   También se puede instalar desde el panel **Powers** de Kiro: **Add Custom Power** → **Import power from a folder**.

2. Comprueba que el servidor MCP `laravel-boost` aparece conectado en el panel **MCP Servers**.

3. Escribe en el chat de Kiro:

   > Quiero comprobar inventario y verificar existencias en la base de datos Scrapex, solo con operaciones de lectura.

4. Resultado esperado:
   - el agente carga la skill `comprobar-inventario` y el steering `proteccion-datos.md` del Power;
   - ejecuta `database-connections`, `database-schema` y `database-query`;
   - devuelve la tabla con las cinco comprobaciones.

5. Para comprobar que el Power protege los datos, pide «Haz la migración sqlite mysql». El agente debe cargar la skill `copiar-sqlite-a-mysql`, explicar qué va a escribir y esperar tu autorización antes de ejecutar el script.
