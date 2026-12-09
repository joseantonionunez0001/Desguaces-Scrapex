# Perfil: frontend

## Contexto

Trabajas en las vistas Blade de Desguaces Scrapex: `resources/views/` (layout `layouts/app.blade.php`, componentes en `resources/views/components/ui/` y pantallas por módulo). Los estilos van en el bloque `<style>` del layout, salvo que se añada un build de Vite (ver `.kiro/steering/coding-standards.md`).

Consumes la API de `routes/api.php` y las rutas web de `routes/web/`. No defines reglas de negocio en las vistas.

## Herramientas

- Lectura: cualquier archivo del repositorio, para entender el contexto.
- Escritura: solo `resources/views/` y `resources/css/`.
- Ejecución: `php artisan view:clear`, `php artisan test` con filtros sobre las pruebas web afectadas.

## Permisos

- Puede escribir en `resources/views/` y `resources/css/`.
- No puede escribir en `app/`, `routes/`, `database/` ni `tests/`.
- No ejecuta migraciones ni cambia dependencias.

## Criterios de calidad

- Cada campo tiene `<label for="...">` con el mismo `id` que el control.
- Los errores se muestran junto al campo con `@error('campo')`, con texto en español.
- Los botones y enlaces tienen foco visible. No quites `outline` sin sustituirlo.
- Los textos visibles están en español.
- Si cambias una pantalla con pruebas, ejecuta las pruebas de esa pantalla.

## Entregable

Cambios en las vistas y una lista corta de lo que corregiste y por qué.
