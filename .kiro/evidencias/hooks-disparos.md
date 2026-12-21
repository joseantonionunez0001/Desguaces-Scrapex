# Evidencia de los hooks: disparos reales

Copia saneada de `storage/logs/kiro-hooks.log`, que git ignora. Solo se han acortado las rutas absolutas del proyecto a rutas relativas. Las líneas se conservan en su orden original y sin otros cambios.

- **pint-al-guardar** (`.kiro/hooks/pint-al-guardar.json`, PostFileSave en app/, routes/ y database/): 22 disparos.
- **tests-api-al-guardar** (`.kiro/hooks/tests-api-al-guardar.json`, PostFileSave en controladores API y routes/api.php): 6 disparos.

Los hooks los disparó Kiro automáticamente cuando los agentes guardaron archivos durante el workflow `tarea-de-spec`, los días 20 y 21 de diciembre de 2026. La línea «1 failed» es la prueba preexistente de `fecha_hora`, que Antonio dejó en rojo a propósito.

```text
[2026-12-20 23:12:26] pint-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php salida_pint=0
[2026-12-20 23:12:28] pint-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php salida_pint=0
[2026-12-20 23:12:28] pint-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php salida_pint=0
[2026-12-20 23:12:28] tests-api-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php   [90mTests:[39m    [31;1m3 failed[39;22m[90m,[39m[39m [39m[32;1m68 passed[39;22m[90m (466 assertions)[39m
[2026-12-20 23:12:29] tests-api-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php   [90mTests:[39m    [31;1m3 failed[39;22m[90m,[39m[39m [39m[32;1m68 passed[39;22m[90m (466 assertions)[39m
[2026-12-20 23:12:29] tests-api-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php   [90mTests:[39m    [31;1m3 failed[39;22m[90m,[39m[39m [39m[32;1m68 passed[39;22m[90m (466 assertions)[39m
[2026-12-20 23:12:52] pint-al-guardar archivo=app\Http\Controllers\Api\PiezaApiController.php salida_pint=0
[2026-12-20 23:12:53] tests-api-al-guardar archivo=app\Http\Controllers\Api\PiezaApiController.php   [90mTests:[39m    [31;1m3 failed[39;22m[90m,[39m[39m [39m[32;1m68 passed[39;22m[90m (464 assertions)[39m
[2026-12-20 23:13:18] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:22] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:24] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:33] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:35] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:46] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:13:58] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-20 23:14:07] pint-al-guardar archivo=app\Http\Controllers\Web\UsuarioController.php salida_pint=0
[2026-12-20 23:14:12] pint-al-guardar archivo=app\Http\Controllers\Web\UsuarioController.php salida_pint=0
[2026-12-20 23:14:13] pint-al-guardar archivo=app\Http\Controllers\Web\UsuarioController.php salida_pint=0
[2026-12-20 23:15:18] pint-al-guardar archivo=database\migrations\2026_12_20_221417_add_restriccion_cantidad_no_negativa_to_movimientos_table.php salida_pint=0
[2026-12-20 23:19:18] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-21 01:27:56] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-21 01:27:58] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-21 01:28:09] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-21 01:28:44] pint-al-guardar archivo=app\Services\InventarioPiezas.php salida_pint=0
[2026-12-21 02:27:47] pint-al-guardar archivo=app\Http\Controllers\Api\PiezaApiController.php salida_pint=0
[2026-12-21 02:27:49] pint-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php salida_pint=0
[2026-12-21 02:27:50] tests-api-al-guardar archivo=app\Http\Controllers\Api\PiezaApiController.php   [90mTests:[39m    [31;1m1 failed[39;22m[90m,[39m[39m [39m[32;1m102 passed[39;22m[90m (782 assertions)[39m
[2026-12-21 02:27:50] tests-api-al-guardar archivo=app\Http\Controllers\Api\MovimientoApiController.php   [90mTests:[39m    [31;1m1 failed[39;22m[90m,[39m[39m [39m[32;1m102 passed[39;22m[90m (782 assertions)[39m
```
