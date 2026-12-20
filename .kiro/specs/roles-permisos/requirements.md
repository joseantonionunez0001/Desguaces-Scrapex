# Requirements Document

## Introduction

Roles y permisos de Desguaces Scrapex. Define qué puede hacer cada rol, cómo se revocan los accesos cuando cambia la cuenta y qué política de contraseñas se aplica en todas las vías. Referencia: `DOCUMENTACION_ACCESO_POR_DESGUACE.md` (roles y pantallas) y `database/seeders/RolePermissionSeeder.php` (matriz).

## Glossary

- **Rol de sede**: `administrador_desguace`, `gerente` u `operario`. Solo tienen acceso con una sede asignada.
- **Plataforma**: rol `administrador_plataforma`. Configura desguaces y no ve inventario.
- **Revocar accesos**: eliminar los tokens de API y las sesiones guardadas en base de datos de una cuenta.
- **Política de contraseñas**: `Password::defaults()`, la misma regla en web, API y comandos.
- **Rol anterior**: `administrador`, conservado sin permisos.

## Requirements

### Requirement 1: Nadie modifica su propia cuenta ni sus roles

User story: Como responsable de seguridad, quiero que ninguna cuenta pueda cambiar sus propios roles ni sus datos de acceso, para que los privilegios no se puedan ampliar desde dentro.

#### Acceptance Criteria

1. WHEN un usuario intenta editar, dar de baja o cambiar sus propios roles, en web o en API, THE SYSTEM SHALL responder 403.
2. WHEN un usuario intenta asignar o retirar roles de administración (`administrador_plataforma`, `administrador_desguace`) desde la gestión de cuentas, THE SYSTEM SHALL rechazar la operación. Solo los flujos de designación de Desguaces pueden hacerlo.
3. WHEN un administrador de desguace intenta gestionar una cuenta de otra sede, THE SYSTEM SHALL responder 404.

### Requirement 2: La contraseña nueva corta los accesos anteriores

User story: Como usuario, quiero que al cambiar mi contraseña se cierren los accesos anteriores, para que una sesión o un token robado deje de funcionar.

#### Acceptance Criteria

1. WHEN se cambia la contraseña de una cuenta, THE SYSTEM SHALL revocar sus sesiones guardadas en base de datos y sus tokens de API.
2. THE SYSTEM SHALL aplicar el mismo comportamiento en web y en API.

### Requirement 3: Una cuenta sin sede o con rol anterior no tiene acceso

User story: Como responsable de la plataforma, quiero que las cuentas sin sede válida o con el rol anterior no tengan permisos, para no conceder acceso por error al cambiar la configuración.

#### Acceptance Criteria

1. THE SYSTEM SHALL dar al rol `administrador` anterior cero permisos.
2. WHEN una cuenta tiene un rol de sede y no tiene `id_desguace`, THE SYSTEM SHALL mostrar el aviso y no permitir el acceso a ningún recurso.

### Requirement 4: Las contraseñas cumplen la misma política en todas las vías

User story: Como responsable de seguridad, quiero que web, API y comandos validen las contraseñas igual, para que no exista una vía más débil que las demás.

#### Acceptance Criteria

1. THE SYSTEM SHALL validar las contraseñas de web, API y comandos con `Password::defaults()`.
