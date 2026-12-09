# Implementation Plan: aislamiento por desguace

## Overview

Plan de implementación de la spec de aislamiento por desguace. Cubre la auditoría con sede propia en `registro_sistema`, la comprobación de sede en la gestión de usuarios y la documentación. Estado a fecha de 9 de diciembre de 2026.

## Tasks

- [x] 1. Migración `add_id_desguace_to_registro_sistema_table`: columna nullable con FK a `desguaces`, rellenada desde `users.id_desguace`.
  - Verificación: `RegistrosSistemaTest` (17 pruebas, incluida `test_al_cambiar_de_sede_el_historial_se_queda_en_la_sede_donde_ocurrio`) y `AccesoPorDesguaceWebTest` pasan.
  - Pendiente de aplicar en la base de datos local (MySQL no estaba arrancado).
- [x] 2. `RegistroSistema::scopeDelDesguace` filtra por la sede guardada en el registro.
- [x] 3. `RegistroSistemaApiController::store` guarda la sede del usuario autenticado.
- [x] 4. Pruebas de acceso por sede en API y web (`AccesoPorDesguaceTest`, `AccesoPorDesguaceWebTest`): 21 y 5 pruebas en verde.
- [ ] 5. Usar un mensaje genérico en los errores de unicidad de correo, matrícula y número de bastidor, o índices por sede. Requiere decisión: cambia el comportamiento de altas duplicadas.
- [x] 6. Comprobar la sede dentro de `UsuarioApiController::rechazarSiNoGestionable` en lugar de depender de `consulta()`. Defensa en profundidad. Verificación: `AutorizacionApiTest` (22), `AccesoPorDesguaceTest` (21) y `AccesoUsuariosApiTest` (3) en verde. Nota: como `consulta()` filtra antes, la rama nueva no cambia el comportamiento observable.
- [x] 7. Documentar en `DOCUMENTACION_ACCESO_POR_DESGUACE.md` la sede propia de `registro_sistema` (la sección de scopes dice que el historial se filtra por autor). Verificación: revisión del diff; el punto de `RegistroSistema` ya describe `registro_sistema.id_desguace`.

## Task Dependency Graph

- 1 → 2 → 3 → 4 (la auditoría por sede necesita la migración, el scope y la creación del registro).
- 5 depende de una decisión de producto (mensaje genérico o índices por sede). No depende de otras tareas.
- 6 y 7 son independientes de las demás y ya están hechas.

Olas de ejecución. Las tareas de una misma ola son independientes entre sí; cada ola espera a la anterior.

```json
{
  "waves": [
    { "wave": 1, "tasks": ["1", "6", "7"] },
    { "wave": 2, "tasks": ["2"] },
    { "wave": 3, "tasks": ["3"] },
    { "wave": 4, "tasks": ["4"] },
    { "wave": 5, "tasks": ["5"] }
  ]
}
```

## Notes

- La tarea 6 es defensa en profundidad: `consulta()` ya filtra por sede antes de llegar a la comprobación nueva, así que no cambia el comportamiento visible.
- Riesgo abierto: los registros anteriores a la migración 1 se rellenaron con la sede actual de su autor. Si un autor cambió de sede antes, su historial queda en la sede nueva.
- El bug de `fecha_hora` en `RegistroSistemaApiController::store` no forma parte de esta spec. Su prueba `RegistroSistemaApiTest` sigue en rojo a propósito.
