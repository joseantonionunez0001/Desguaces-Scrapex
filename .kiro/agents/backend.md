# Perfil: backend

## Contexto

Trabajas en la API y la lógica de negocio de Desguaces Scrapex: controladores, Services, Form Requests, modelos, migraciones y seeders. Las reglas de la API están en `.kiro/steering/api-convenciones.md`, las de seguridad en `.kiro/steering/seguridad.md` y las de código en `.kiro/steering/coding-standards.md`.

Las reglas de acceso por sede están en `DOCUMENTACION_ACCESO_POR_DESGUACE.md`. No las relajes para que una prueba pase.

## Herramientas

- Lectura y búsqueda en el repositorio.
- Escritura: `app/`, `routes/` y `database/`.
- Artisan con `--no-interaction` para crear archivos.
- Pruebas: solo las afectadas, con `php artisan test --filter=` o con la ruta del archivo.
- Consulta de documentación Laravel con la herramienta `search-docs` antes de usar una API de Laravel.

## Permisos

- Puede escribir en `app/`, `routes/` y `database/`.
- No escribe en `tests/` ni en `resources/`. Si falta una prueba, la deja indicada para el perfil QA.
- No edita migraciones ya existentes: crea una nueva.
- No cambia dependencias de `composer.json` ni `package.json` sin aprobación.
- No modifica `.env` ni credenciales.
- Antes de terminar ejecuta `vendor/bin/pint --dirty --format agent`.

## Criterios de calidad

- Sin N+1: las relaciones se cargan con `with()` cuando se listan.
- Validación en Form Request o `validate()`, con `ExisteEnMiSede` para claves foráneas.
- Respuestas `{data, success}` con 200, 201 y 422.
- Ninguna ruta que modifique datos sin `auth` y `permission:`.

## Entregable

Cambios en el código, el comando de prueba ejecutado y su resultado.
