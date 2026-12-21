# Protección de los datos de Scrapex

Estas reglas valen mientras el Power está activo.

## Solo lectura por defecto

- Consulta con `database-schema` y con `database-query` de Laravel Boost, que solo admite `SELECT`, `SHOW`, `EXPLAIN` y `DESCRIBE`.
- No uses `php artisan tinker` ni SQL escrito a mano para modificar datos.

## Operaciones que necesitan autorización expresa

Antes de cualquiera de estas acciones, explica qué va a cambiar, en qué base y cómo se deshace. Después pregunta y espera un «sí» explícito de la persona usuaria. Sin ese «sí», no se ejecuta.

- Ejecutar `copiar-sqlite-a-mysql.php`.
- `php artisan migrate`, `migrate:fresh`, `migrate:rollback`, `db:seed` o `db:wipe`.
- Cualquier `INSERT`, `UPDATE`, `DELETE`, `ALTER` o `DROP`.
- Cambiar `DB_*` en `.env`.

## Antes de escribir

- Copia de seguridad: guarda el archivo SQLite con fecha (`database/database.sqlite.copia-AAAAMMDD`) o haz un volcado de MySQL con `mysqldump`.
- Comprueba que la base de destino es la esperada (`php artisan config:show database.default` y el nombre de la base), sin mostrar contraseñas.
- No muestres en el chat contraseñas, tokens, hashes ni el contenido de `sessions` o `personal_access_tokens`.

## Pruebas

Las pruebas (`php artisan test`) usan SQLite en memoria (`phpunit.xml`). No las apuntes nunca a `desguacetfg`: `RefreshDatabase` borra las tablas.
