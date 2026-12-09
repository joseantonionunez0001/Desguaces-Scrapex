---
inclusion: fileMatch
fileMatchPattern: "{app/Http/Controllers/Api/**,routes/api.php,app/Http/Requests/Api/**,tests/Feature/Api/**}"
---

# Convenciones de la API

Estas reglas aplican a todo lo que se toca en la API. Las normas generales de código están en [coding-standards.md](coding-standards.md) y no se repiten aquí.

## Formato de respuesta

Toda respuesta JSON tiene la forma `{"data": ..., "success": 1}`.

- Consulta y actualización: 200.
- Creación: 201.
- Eliminación: 200 con `{"data": "<Nombre> eliminado(a)", "success": 1}`.
- Error de validación: 422 con el formato estándar de Laravel (`message` y `errors`).
- Recurso inexistente o de otra sede: 404.
- Sin token: 401. Sin permiso: 403.

No devuelvas el modelo sin `data`. Si el cliente necesita un campo nuevo, añádelo dentro de `data`.

## Rutas

- Todas las rutas van en `routes/api.php`, dentro de `auth:sanctum` y del middleware `desguace.asignado`.
- Cada operación lleva su permiso de Spatie: `permission:<recurso>.<accion>` (ver, crear, editar, eliminar).
- Los recursos de inventario se registran en el array `$recursos` para que las cinco rutas usen el mismo patrón.
- La auditoría (`registro-sistema`) no tiene update ni destroy. Los registros no se modifican ni se borran.

## Controladores

- Un controlador por recurso en `app/Http/Controllers/Api/`, con `index`, `show`, `store`, `update` y `destroy`.
- Las consultas cargan sus relaciones con `with()` para evitar N+1.
- El listado usa `paginate($this->porPagina())->items()`, igual que el resto de controladores.
- Las claves foráneas se validan con `App\Rules\ExisteEnMiSede`, no con `exists:`.

## Validación

- Si la regla se repite en varios endpoints, va en un Form Request de `app/Http/Requests/Api/`.
- Si la regla es única del controlador, `$request->validate()` con reglas en formato de array.
- Nunca aceptes `id_desguace` ni roles desde el cliente cuando la sede la determina el servidor.

## API Resources

- Usa `JsonResource` cuando el endpoint devuelve estructuras con relaciones anidadas o campos que no deben salir.
- Para recursos planos sin relaciones, el modelo sirve tal cual, como hacen los controladores actuales. Mantén el envoltorio `data` en ambos casos.

## Tests

- Cada endpoint nuevo tiene pruebas de: éxito, validación, 401 sin token, 403 sin permiso y 404 de otra sede.
- Ejecuta solo las pruebas afectadas con `php artisan test --filter=NombreDelTest`.
