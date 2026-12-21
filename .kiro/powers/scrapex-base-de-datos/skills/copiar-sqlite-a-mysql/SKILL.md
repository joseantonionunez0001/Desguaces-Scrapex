---
name: copiar-sqlite-a-mysql
description: Procedimiento para copiar los datos de la base SQLite anterior de Desguaces Scrapex a MySQL o MariaDB con el script del Power. Escribe en la base de destino, así que exige autorización expresa. Usar al pedir migración sqlite mysql o copiar datos de SQLite.
---

# Copiar SQLite a MySQL

Escribe en la base de destino. Sigue `dev.kiro/steering/proteccion-datos.md`: no ejecutes ningún paso que escriba sin un «sí» explícito de la persona usuaria.

## Qué hace el script

`scripts/copiar-sqlite-a-mysql.php`:

- Abre la SQLite en solo lectura.
- Escribe solo en tablas vacías del destino. Si alguna tiene filas, se detiene sin copiar nada.
- Copia todo en una transacción, en el orden de las claves foráneas.
- No copia `migrations` ni, salvo `--incluir-temporales`, `cache` y `cache_locks`.
- Si una columna del origen no existe en el destino y tiene datos, se detiene, salvo con `--forzar`.
- Al terminar, compara el número de filas de cada tabla.

## Pasos

1. **Solo lectura.** Confirma el destino con `database-connections` y comprueba con `database-schema` que las tablas existen.
2. **Copia de seguridad del origen:** `Copy-Item database/database.sqlite database/database.sqlite.copia-AAAAMMDD`.
3. **Pide autorización.** Explica qué se escribirá, en qué base y cómo se deshace (vaciar las tablas copiadas). Espera el «sí».
4. **Si el destino no tiene tablas**, pide autorización aparte para `php artisan migrate`.
5. **Ejecuta, con autorización**, desde la raíz del proyecto:
   `php .kiro/powers/scrapex-base-de-datos/skills/copiar-sqlite-a-mysql/scripts/copiar-sqlite-a-mysql.php database/database.sqlite.copia-AAAAMMDD`
6. **Verifica en solo lectura** con la skill `comprobar-inventario` y con un recuento de filas por tabla.

## Precauciones conocidas

- El script copia también `sessions`, `personal_access_tokens` y `password_reset_tokens`. Si no se quieren conservar sesiones ni tokens, dilo antes de ejecutar.
- Si falla, el script imprime el mensaje de error de la base de datos, que puede incluir valores. No lo copies al chat si contiene hashes o tokens.
