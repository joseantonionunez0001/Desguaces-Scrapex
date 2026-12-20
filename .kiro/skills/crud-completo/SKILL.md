---
name: crud-completo
description: "Procedimiento para crear un CRUD completo de una entidad de Desguaces Scrapex: modelo con SoftDeletes y acceso por desguace, migración, factory, seeder, Form Request, controlador API, ruta con permiso de Spatie y pruebas de acceso por sede. Usar cuando se añade una entidad nueva con la API."
---

# CRUD completo

Procedimiento para añadir una entidad de inventario con su API. El ejemplo de referencia es `Proveedor`, que se creó con esta skill. Las reglas generales están en `.kiro/steering/api-convenciones.md`, `.kiro/steering/seguridad.md` y `.kiro/steering/coding-standards.md`.

## Antes de empezar

1. Lee `DOCUMENTACION_ACCESO_POR_DESGUACE.md` y `database/migrations` para no duplicar tablas.
2. Decide la sede. Si la entidad pertenece a un desguace, tendrá `id_desguace` y el scope `RestringidoPorDesguace`. Si es catálogo común (como `Marca`), no tendrá sede y debes justificarlo en la documentación.
3. Usa `php artisan make:*` con `--no-interaction` para crear los archivos. No los escribas a mano desde cero.

## Pasos

1. Migración nueva: `php artisan make:migration create_<tabla>_table --no-interaction`. Clave primaria explícita, `id_desguace` con `constrained()` y `restrictOnDelete()`, `softDeletes()` y `timestamps()`. Nunca edites migraciones ya existentes.
2. Modelo: `php artisan make:model <Nombre> --no-interaction`. Usa `HasFactory`, `RestringidoPorDesguace` y `SoftDeletes`. Declara `$table`, `$primaryKey`, `$fillable` y la relación `desguace()`. Añade `scopeDelDesguace` con `qualifyColumn('id_desguace')`.
3. Factory: `php artisan make:factory <Nombre>Factory --no-interaction`. Usa `DesguaceFactory::idPorDefecto()` para `id_desguace`.
4. Seeder: `php artisan make:seeder <Nombre>Seeder --no-interaction`. Crea datos por cada desguace y regístralo en `DatabaseSeeder`.
5. Permiso: añade el recurso en `PermissionSeeder::RECURSOS_CRUD`. Decide en `RolePermissionSeeder` qué roles lo crean o editan. Los permisos de administrador de desguace se generan solos. Ejecuta el seeder para aplicarlo.
6. Form Request: `php artisan make:request Api/Guardar<Nombre>Request --no-interaction`. Reglas de tipo y longitud. Las claves foráneas con `ExisteEnMiSede`. `authorize()` devuelve `true` porque el permiso lo comprueba la ruta.
7. Controlador API: `php artisan make:controller Api/<Nombre>ApiController --no-interaction`. Métodos `index`, `show`, `store`, `update` y `destroy` con el formato `{data, success}`. Creación 201, eliminación con mensaje.
8. Ruta: añade el recurso al array `$recursos` de `routes/api.php` con su prefijo de permisos.
9. Pruebas: `tests/Feature/Api/<Nombre>ApiTest.php` con éxito, validación, 401, 403, 404 de otra sede y borrado lógico.
10. Formato: `vendor/bin/pint --dirty --format agent` sobre los PHP modificados.
11. Verificación: `php artisan test --filter=<Nombre>ApiTest`, y `--filter=AccesoPorDesguaceTest` si la entidad tiene sede. Luego `php artisan route:list --path=api --name=<recurso>`.

## Lista de comprobación

- [ ] Migración nueva, sin editar las existentes.
- [ ] Modelo con SoftDeletes y scope por desguace.
- [ ] Factory y seeder, con datos en cada sede.
- [ ] Permiso añadido a la matriz por rol.
- [ ] Form Request con `ExisteEnMiSede` para las claves foráneas.
- [ ] Respuestas `{data, success}` con 200, 201 y 422.
- [ ] Ruta con `permission:` y dentro del middleware de sede.
- [ ] Pruebas de acceso por sede (404 de otra sede).
- [ ] Pint aplicado. Tests afectados en verde.

## Errores frecuentes

- Olvidar el permiso en `RolePermissionSeeder`: el gerente recibe 403 aunque exista la ruta.
- Usar `exists:` en lugar de `ExisteEnMiSede`: permite referenciar datos de otra sede.
- Hacer `delete()` físico con SoftDeletes: rompe el historial. Usa `delete()` del modelo con SoftDeletes, que ya es borrado lógico.
- Registrar la entidad en la ruta sin `desguace.asignado`: una cuenta sin sede accede a datos.
