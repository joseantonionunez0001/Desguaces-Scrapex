# Requisitos: aislamiento por desguace

Referencia: `DOCUMENTACION_ACCESO_POR_DESGUACE.md`.

## Historia 1. Un usuario solo ve y modifica datos de su sede

Como responsable de un desguace, quiero que mi equipo vea y modifique solo los datos de su sede, para que la información de otros desguaces no se mezcle con la mía.

Criterios de aceptación:

1. Un usuario con rol de sede (`administrador_desguace`, `gerente`, `operario`) solo obtiene registros de inventario cuyo desguace coincide con su `users.id_desguace`, en API y web.
2. Una ficha de otra sede (consulta, edición o borrado por URL directa) responde 404, igual que un registro inexistente.
3. Un formulario que envía un identificador de otra sede se rechaza con el mismo mensaje que un identificador inexistente.
4. Un usuario sin sede válida recibe 403 con el aviso de contactar con administración. Inicio, dashboard y logout siguen disponibles.
5. La plataforma (`administrador_plataforma`) no ve inventario.
6. El historial de auditoría (`registro_sistema`) pertenece a la sede donde ocurrió, aunque su autor cambie de sede después.
7. Un error de validación por duplicado no debe revelar datos de otra sede. (Pendiente, ver tareas.)

## Historia 2. Nada escapa al alcance por consultas internas

Como responsable de seguridad, quiero que las consultas internas del servicio de inventario también respeten la sede, para no depender solo de los controladores.

Criterios de aceptación:

1. Toda operación de `InventarioPiezas` comprueba que el hueco pertenece a la misma sede que la pieza.
2. Las consultas que usan `withoutGlobalScopes()` tienen una comprobación de sede explícita o están documentadas como intencionadas.
