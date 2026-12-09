# Tareas: roles y permisos

Estado a fecha de 9 de diciembre de 2026.

- [x] 1. Revocar sesiones y tokens al cambiar la contraseña desde la web (`Web\UsuarioController::update`).
  - Verificación: `UsuariosAdminWebTest` (30 pruebas) pasa, incluida `test_cambiar_la_contrasena_desde_la_web_revoca_los_tokens_de_la_cuenta`.
- [x] 2. Autoedición y escalada ya bloqueadas en web y API (comprobado en `AutorizacionApiTest` y `UsuariosAdminWebTest`). Sin cambios.
- [x] 3. Usar `Password::defaults()` en `DesguaceApiController` (prioridad alta, cambio pequeño). Verificación: `DesguaceApiTest` (10) y `AccesoPorDesguaceTest` (21) en verde.
- [ ] 4. Envolver alta y cambio de rol de `UsuarioController` en `DB::transaction`.
- [ ] 5. Comprobar la sede dentro de `UsuarioApiController::rechazarSiNoGestionable`.
- [ ] 6. Pruebas de la historia 3 (rol `administrador` anterior sin permisos, cuenta sin sede bloqueada) en un archivo dedicado si no existen ya.
