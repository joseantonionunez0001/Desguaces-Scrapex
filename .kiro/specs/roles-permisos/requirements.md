# Requisitos: roles y permisos

Referencia: `DOCUMENTACION_ACCESO_POR_DESGUACE.md` (roles y pantallas) y `database/seeders/RolePermissionSeeder.php` (matriz).

## Historia 1. Nadie modifica su propia cuenta ni sus roles

Criterios de aceptación:

1. Ningún usuario edita, da de baja ni cambia sus roles, en web ni en API. Responde 403.
2. Ningún usuario asigna ni retira roles de administración (`administrador_plataforma`, `administrador_desguace`) desde la gestión de cuentas. Solo lo hacen los flujos de designación de Desguaces.
3. Un administrador de desguace solo gestiona cuentas de su sede. Las demás responden 404.

## Historia 2. La contraseña nueva corta los accesos anteriores

Criterios de aceptación:

1. Al cambiar la contraseña de una cuenta, sus sesiones guardadas en base de datos y sus tokens de API dejan de ser válidos.
2. El mismo comportamiento en web y en API.

## Historia 3. Una cuenta sin sede o con rol anterior no tiene acceso

Criterios de aceptación:

1. El rol `administrador` anterior no tiene permisos.
2. Una cuenta con rol de sede y sin `id_desguace` ve el aviso y no accede a nada.

## Historia 4. Las contraseñas cumplen la misma política en todas las vías

Criterios de aceptación:

1. Web, API y comandos usan `Password::defaults()`.
