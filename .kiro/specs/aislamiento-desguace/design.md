# Diseño: aislamiento por desguace

## Piezas existentes

- `App\Models\Concerns\RestringidoPorDesguace`: registra el scope global `AlcanceDesguaceScope` y decide qué ve cada usuario (sin usuario no restringe, sin sede devuelve `1 = 0`, la plataforma solo ve `Desguace`).
- `App\Models\Scopes\AlcanceDesguaceScope`: aplica `scopeDelDesguace` del modelo con la sede de `App\Support\Acceso`.
- `App\Support\Acceso`: calcula la sede del usuario (`desguaceId`).
- `App\Http\Middleware\ExigeDesguaceAsignado`: 403 con aviso a quien no tiene sede válida. Se aplica al grupo `web` y a la API.
- `App\Rules\ExisteEnMiSede`: sustituye a `exists:` en las claves foráneas de los formularios.

## Cambios de esta sesión

### Auditoría con sede propia

`registro_sistema` pasa a guardar `id_desguace` en el momento de crear el registro (migración `2026_12_09_152431_add_id_desguace_to_registro_sistema_table`).

- Antes, el scope de `RegistroSistema` filtraba por la sede actual del autor. Al cambiar a alguien de sede, su historial aparecía en la sede nueva.
- Ahora `RegistroSistema::scopeDelDesguace` filtra por `registro_sistema.id_desguace`.
- Los registros anteriores se rellenan con la sede actual de su autor. Es una aproximación: no hay forma de saber en qué sede estaba el autor en ese momento.
- `RegistroSistemaApiController::store` toma la sede del usuario autenticado.

### Consultas internas

`InventarioPiezas` ya comprueba la sede de cada hueco (`exigirHuecoDeLaSede`) en todas sus operaciones. No hay cambios en esta sesión.

## Decisiones

- La sede del registro de auditoría es un dato propio y no se deriva del autor. Así el historial no cambia de sede cuando cambia la persona.
- Las unicidades de `matricula`, `numero_bastidor` y `users.email` siguen siendo globales. Cambiarlas exige índices compuestos y revisar los mensajes de error. Ver tareas.
