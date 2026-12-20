---
inclusion: always
---

# Seguridad

Estas reglas valen para toda la aplicación. Las normas de código generales están en [coding-standards.md](coding-standards.md).

## Datos que nunca salen en una respuesta

- Nunca devuelvas `password` ni `remember_token`. Los modelos con usuarios los ocultan con `$hidden`. Si añades un modelo con credenciales o tokens, ocúltalos igual.
- No devuelvas tokens de API fuera del login. Los tokens se muestran una sola vez.
- No registres contraseñas en logs ni en `RegistroSistema`.

## Roles y permisos

- Los roles no se aceptan en `store()` ni en `update()`. Se asignan con los métodos dedicados (`asignarRol`, `syncRoles` desde el servicio de administración).
- Nombres de roles y permisos desde las constantes de `RoleSeeder` y `PermissionSeeder`, nunca con cadenas sueltas.
- Nadie modifica su propia cuenta ni sus roles.
- Toda ruta que modifica datos lleva `auth` y `permission:`.

## Cabeceras y CORS

- Las cabeceras de seguridad las aplica `App\Http\Middleware\CabecerasDeSeguridad`. No las repitas en controladores.
- CORS: hoy no existe `config/cors.php`, así que la API no acepta orígenes cruzados. Si hace falta uno, crea `config/cors.php` con `paths: ['api/*']` y orígenes explícitos. Nunca `*` con credenciales.
- Crear o cambiar la configuración de CORS, o las cabeceras, requiere revisión: explica el impacto antes de tocarlo.

## Secretos

- Ningún secreto, contraseña ni token en el código, en los tests ni en el repositorio.
- Las credenciales van en `.env`, que no se sube. Los tests usan datos de factory.
- Si necesitas un secreto nuevo, añade la clave a `.env.example` sin valor y explica para qué sirve.
- Las contraseñas de prueba como `password` solo existen en factories y seeders de desarrollo.

## Entrada de datos

- Valida toda entrada antes de guardarla. Tipos y límites en el Form Request o en `validate()`.
- Usa consultas parametrizadas (Eloquent o binding). No concatenes SQL.
- Los identificadores de otra sede se rechazan con `ExisteEnMiSede` y responden 404 si se piden por URL.

## Cambios que requieren confirmación

Antes de ejecutar en un entorno compartido, explica el impacto y pide confirmación para:

- Migraciones que alteran datos existentes.
- Cambios en roles, permisos o configuración de autenticación.
- Cambios en CORS, cabeceras o sesiones.
