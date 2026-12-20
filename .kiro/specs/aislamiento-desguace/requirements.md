# Requirements Document

## Introduction

Aislamiento por desguace en Desguaces Scrapex. Cada usuario de una sede ve y modifica solo los datos de su sede, en la API y en la web, y las consultas internas del servicio de inventario también respetan esa sede. Referencia: `DOCUMENTACION_ACCESO_POR_DESGUACE.md`.

## Glossary

- **Sede (desguace)**: el desguace al que pertenece un usuario y sus datos de inventario.
- **Rol de sede**: `administrador_desguace`, `gerente` u `operario`. Solo acceden con una sede válida.
- **Plataforma**: rol `administrador_plataforma`. Configura desguaces y no ve inventario.
- **Hueco**: etiqueta de almacén donde se ubica una pieza.
- **Registro de sistema**: registro de auditoría de una acción, con usuario, fecha, hora y sede.
- **Scope por desguace**: filtro global que limita las consultas a la sede del usuario.

## Requirements

### Requirement 1: Un usuario solo ve y modifica datos de su sede

User story: Como responsable de un desguace, quiero que mi equipo vea y modifique solo los datos de su sede, para que la información de otros desguaces no se mezcle con la mía.

#### Acceptance Criteria

1. WHEN un usuario con rol de sede pide registros de inventario, THE SYSTEM SHALL devolver solo los que pertenecen a su `users.id_desguace`, en API y en web.
2. WHEN un usuario pide por URL directa una ficha de otra sede (consulta, edición o borrado), THE SYSTEM SHALL responder 404, igual que si el registro no existiera.
3. WHEN un formulario envía un identificador de otra sede, THE SYSTEM SHALL rechazarlo con el mismo mensaje que un identificador inexistente.
4. WHEN un usuario tiene rol de sede pero no tiene una sede válida, THE SYSTEM SHALL responder 403 con el aviso de contactar con administración. Inicio, dashboard y logout siguen disponibles.
5. THE SYSTEM SHALL no mostrar datos de inventario a la plataforma.
6. THE SYSTEM SHALL conservar cada registro de sistema en la sede donde ocurrió, aunque su autor cambie de sede después.
7. WHEN una validación de duplicado falla, THE SYSTEM SHALL no revelar datos de otra sede. (Pendiente, ver tareas.)

### Requirement 2: Las consultas internas también respetan la sede

User story: Como responsable de seguridad, quiero que las consultas internas del servicio de inventario también respeten la sede, para no depender solo de los controladores.

#### Acceptance Criteria

1. WHEN `InventarioPiezas` realiza una operación, THE SYSTEM SHALL comprobar que el hueco pertenece a la misma sede que la pieza.
2. WHEN una consulta usa `withoutGlobalScopes()`, THE SYSTEM SHALL tener una comprobación de sede explícita o estar documentada como intencionada.
