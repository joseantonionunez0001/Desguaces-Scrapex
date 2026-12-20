# Diseño: roles y permisos

## Piezas existentes

- `Database\Seeders\RoleSeeder`: constantes de roles, `ROLES_GESTIONABLES` (solo gerente y operario) y `ROLES_ADMINISTRACION`.
- `Database\Seeders\RolePermissionSeeder`: matriz rol → permiso.
- `App\Support\Acceso`: `puedeGestionarEquipo`, `rolesConcedibles`, `ROLES_ADMINISTRACION`.
- `App\Services\AdministracionDesguaces`: designación de administradores, cambio de sede y `revocarAccesos` (borra tokens y sesiones de base de datos).
- Controladores: `Web\UsuarioController`, `Web\UsuarioRolController`, `Api\UsuarioApiController`, `Api\DesguaceApiController`.
- Middleware de Spatie `permission:<recurso>.<accion>` en cada ruta.

## Cambios de esta sesión

### Revocación al cambiar contraseña (web)

`Web\UsuarioController::update` inyecta `AdministracionDesguaces` y llama a `revocarAccesos` solo cuando llega una contraseña nueva. La API ya lo hacía con `tokens()->delete()`.

Por qué solo con contraseña nueva: cambiar nombre o rol no necesita cerrar sesión. Los permisos se recalculan en cada petición.

## Pendiente

- `DesguaceApiController` valida la contraseña con `min:8` en lugar de `Password::defaults()`.
- Alta y cambio de rol en `UsuarioController::store` y `update` no van en transacción. Riesgo bajo: una cuenta sin rol no tiene acceso.
