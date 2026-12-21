# Implementation Plan: roles y permisos

## Overview

Plan de implementación de la spec de roles y permisos: revocación de accesos al cambiar contraseña, bloqueo de autoedición y escalada, política de contraseñas unificada y pruebas del rol anterior y de cuentas sin sede. Estado a fecha de 21 de diciembre de 2026.

## Tasks

- [x] 1. Revocar sesiones y tokens al cambiar la contraseña desde la web (`Web\UsuarioController::update`).
  - Verificación: `UsuariosAdminWebTest` (30 pruebas) pasa, incluida `test_cambiar_la_contrasena_desde_la_web_revoca_los_tokens_de_la_cuenta`.
- [x] 2. Autoedición y escalada ya bloqueadas en web y API (comprobado en `AutorizacionApiTest` y `UsuariosAdminWebTest`). Sin cambios.
- [x] 3. Usar `Password::defaults()` en `DesguaceApiController` (prioridad alta, cambio pequeño). Verificación: `DesguaceApiTest` (10) y `AccesoPorDesguaceTest` (21) en verde.
- [x] 4. Envolver alta y cambio de rol de `UsuarioController` en `DB::transaction`.
  - Verificación (21-12-2026, SQLite en memoria): `UsuariosAdminWebTest` 33/33, con `test_un_fallo_al_asignar_el_rol_deshace_el_alta_de_la_cuenta`, `test_un_fallo_al_asignar_el_rol_deshace_la_edicion_de_la_cuenta` y `test_un_fallo_al_revocar_los_accesos_deshace_la_edicion_y_restaura_token_y_sesion`. En SQLite la transacción del controlador es un savepoint dentro de la de la prueba.
- [x] 5. Comprobar la sede dentro de `UsuarioApiController::rechazarSiNoGestionable`.
  - Resuelta por `aislamiento-desguace` tarea 6 (`UsuarioApiController::rechazarSiNoGestionable`), sin código nuevo.
  - Verificación (21-12-2026, SQLite en memoria): `AccesoUsuariosApiTest` 3/3, `AutorizacionApiTest` 22/22, `AccesoPorDesguaceTest` 21/21.
- [x] 6. Pruebas de la historia 3 (rol `administrador` anterior sin permisos, cuenta sin sede bloqueada) en un archivo dedicado si no existen ya.
  - Ya existían `SpatieSeedersTest::test_el_rol_anterior_administrador_queda_sin_permisos`, `AutorizacionApiTest::test_el_rol_anterior_administrador_no_conserva_permisos_ni_sede` y `AutorizacionApiTest::test_rol_de_desguace_sin_sede_queda_bloqueado_con_aviso`.
  - Añadidas: `SpatieSeedersTest::test_sincronizar_permisos_retira_al_rol_anterior_administrador_los_permisos_que_tuviera` y la ampliación de `UsuariosAdminWebTest::test_una_cuenta_sin_sede_ve_el_aviso_y_queda_bloqueada` a los tres roles de sede.
  - Verificación (21-12-2026, SQLite en memoria): `SpatieSeedersTest` 15/15, `UsuariosAdminWebTest` 33/33.

## Task Dependency Graph

- 1, 2, 3 y 4 son independientes entre sí.
- 5 se beneficia de 2, porque reutiliza la misma comprobación de autoedición.
- 6 es independiente y solo añade pruebas.

Olas de ejecución. Las tareas de una misma ola son independientes entre sí; cada ola espera a la anterior.

```json
{
  "waves": [
    { "wave": 1, "tasks": ["1", "2", "3", "4", "6"] },
    { "wave": 2, "tasks": ["5"] }
  ]
}
```

## Notes

- La tarea 5 de esta spec coincide en contenido con la tarea 6 de `aislamiento-desguace`, que ya está hecha. Conviene decidir si se cierra aquí también. Decidido el 21-12-2026: se cierra aquí sin código nuevo, con las pruebas de la tarea 5.
- La tarea 4 no tiene riesgo alto: una cuenta sin rol no tiene acceso. Es una mejora de consistencia.

### Pendiente tras el workflow tarea-de-spec (21-12-2026)

- P6: `UsuarioApiController::store` y `UsuarioRolController.php:31` y `:49-51` no usan transacción. Fuera de alcance.
- P5: `UsuarioController.php:168` valida antes de `gestionable()`. Fuera de alcance.
