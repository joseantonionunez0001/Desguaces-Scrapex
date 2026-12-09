# Tareas: aislamiento por desguace

Estado a fecha de 9 de diciembre de 2026. `[x]` completada y verificada con tests, `[ ]` pendiente.

- [x] 1. Migración `add_id_desguace_to_registro_sistema_table`: columna nullable con FK a `desguaces`, rellenada desde `users.id_desguace`.
  - Verificación: `RegistrosSistemaTest` (17 pruebas, incluida `test_al_cambiar_de_sede_el_historial_se_queda_en_la_sede_donde_ocurrio`) y `AccesoPorDesguaceWebTest` pasan.
  - Pendiente de aplicar en la base de datos local (MySQL no estaba arrancado).
- [x] 2. `RegistroSistema::scopeDelDesguace` filtra por la sede guardada en el registro.
- [x] 3. `RegistroSistemaApiController::store` guarda la sede del usuario autenticado.
- [x] 4. Pruebas de acceso por sede en API y web (`AccesoPorDesguaceTest`, `AccesoPorDesguaceWebTest`): 21 y 5 pruebas en verde.
- [ ] 5. Usar un mensaje genérico en los errores de unicidad de correo, matrícula y número de bastidor, o índices por sede. Requiere decisión: cambia el comportamiento de altas duplicadas.
- [x] 6. Comprobar la sede dentro de `UsuarioApiController::rechazarSiNoGestionable` en lugar de depender de `consulta()`. Defensa en profundidad. Verificación: `AutorizacionApiTest` (22), `AccesoPorDesguaceTest` (21) y `AccesoUsuariosApiTest` (3) en verde. Nota: como `consulta()` filtra antes, la rama nueva no cambia el comportamiento observable.
- [x] 7. Documentar en `DOCUMENTACION_ACCESO_POR_DESGUACE.md` la sede propia de `registro_sistema` (la sección de scopes dice que el historial se filtra por autor). Verificación: revisión del diff; el punto de `RegistroSistema` ya describe `registro_sistema.id_desguace`.
