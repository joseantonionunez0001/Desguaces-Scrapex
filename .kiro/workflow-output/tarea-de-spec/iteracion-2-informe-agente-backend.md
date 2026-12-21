# Iteración 2: informe original del agente backend (corrección de B1 e I1)

Copia literal, sin cambios. Fuente: línea 1947 de messages.jsonl (2026-12-21T00:32:48.916Z UTC), resultado de invoke_sub_agent.

---

Herramientas disponibles: list_directory, delete_file, fs_append, control_pwsh_process, list_processes, get_process_output, execute_pwsh, read_file, fs_write, str_replace, file_search, grep_search, read_code, create_artifact, load_resource, tool_call, report_progress, user_input. Con load_resource se pueden cargar tool::context7::query-docs, tool::context7::resolve-library-id, tool::laravel-boost::browser-logs, tool::laravel-boost::database-connections, tool::laravel-boost::database-query, tool::laravel-boost::database-schema, tool::laravel-boost::get-absolute-url, tool::laravel-boost::last-error, tool::laravel-boost::read-log-entries y tool::laravel-boost::search-docs, además de las skills crud-completo, deploying-to-cloud, infer-conventions, laravel-best-practices, tailwindcss-development y testing-best-practices.

B1 e I1 quedan corregidos en `app/Services/InventarioPiezas.php`. Pint y las cinco suites pasan.

## El cambio

Solo he cambiado `app/Services/InventarioPiezas.php`. El código de `darDeAlta()` y de `registrar()` es el mismo. Las dos siguen pasando por `reenvioDeLaMismaOperacion()`: en la comprobación previa (líneas 47 y 97) y en los dos `catch` (líneas 68 y 132).

- **Línea 12:** `use App\Support\Acceso;`.
- **Líneas 37-38:** el PHPDoc de `darDeAlta()` explica cuándo se acepta un reenvío.
- **Líneas 350-358 y 372-374, `reenvioDeLaMismaOperacion()`:**
  - Sin pieza, que es el caso del alta, ya no basta con una `entrada` del mismo usuario: también tiene que cumplirse `esLaEntradaInicialDeSuAlta()`.
  - Con pieza, sigue comparando el `id_pieza` como antes (línea 373).
  - La excepción y su mensaje siguen en un único sitio (líneas 376-380).
- **Líneas 385-405, método nuevo `esLaEntradaInicialDeSuAlta(Movimiento, User): bool`.** Lo de que sea una `entrada` del mismo usuario ya lo comprueban las líneas 370-371. El método añade tres comprobaciones:
  - `Acceso::desguaceId($usuario)` no es null y la categoría del movimiento es de esa sede (línea 399, con `delDesguace()` de `Categoria`).
  - La pieza la registró ese usuario, según `piezas.id_usuario` (línea 400).
  - La pieza no tiene ningún movimiento con un `id_movimiento` menor (líneas 401-404).

  Las consultas no usan los scopes globales, así que una pieza o una categoría archivada sigue contando, igual que en el `findOrFail` del reenvío. Solo se ejecutan cuando la clave ya existe, de modo que un alta normal no hace ninguna consulta más.

## Por qué cierra B1 e I1

- **B1:** si la plataforma pasa a un usuario de la sede A a la B y este reenvía una clave de un alta hecha en A, la categoría del movimiento es de A y `Acceso::desguaceId()` devuelve B.
  - Se lanza la `ValidationException` de `clave_envio` antes de llegar al `findOrFail`, así que la respuesta no lleva datos de la pieza.
  - No se registra nada: en la comprobación previa la transacción aún no ha empezado y en el `catch` ya se ha deshecho.
- **I1:** una `entrada` de `POST /api/movimientos` sobre una pieza existente nunca es el primer movimiento de esa pieza, porque el alta o un movimiento anterior tienen un `id_movimiento` menor. Por eso responde 422. Si la pieza no tuviera movimientos previos, también responde 422 cuando la registró otro usuario.
- **`registrar()` no necesita cambios:** siempre recibe una pieza que ya está dentro de la sede actual del usuario.
  - `POST /api/movimientos` valida `id_pieza` con `ExisteEnMiSede(Pieza::class)` (`MovimientoApiController.php:56`) y carga la pieza con el scope global (`:75`).
  - En la web, la pieza llega por route binding con `AlcanceDesguaceScope`, que da 404 si es de otra sede (`AccesoPorDesguaceWebTest.php:88-90`).
  - `DELETE /api/piezas/{id}` carga la pieza con el scope (`PiezaApiController.php:114`) y genera la clave en el servidor (`:117`).

  Además, el reenvío exige el mismo `id_pieza` (línea 373). Un usuario que ha cambiado de sede y reutiliza una clave antigua solo tiene dos opciones. Si pide una pieza de la sede anterior, recibe un 422 de `ExisteEnMiSede` o un 404 antes de llegar al servicio. Si pide una pieza distinta, recibe el 422 de clave ya usada.

## Comandos ejecutados

- `vendor/bin/pint --format agent app/Services/InventarioPiezas.php`: `{"tool":"pint","result":"passed"}`. Lo ejecuté dos veces, por lo que explico en el punto siguiente.
- `php artisan test --compact tests/Feature/Api/MovimientoApiTest.php`:
  - **Primera vez: failed, 26/28.** Hice tres ediciones a la vez y se perdió la línea `use`. Fallaron `test_reenviar_un_alta_con_la_misma_clave…` y `test_un_alta_reenviada_de_forma_intercalada…` con un 500: `Class "App\Services\Acceso" not found`.
  - Volví a añadir la línea y repetí Pint.
  - **Segunda vez: passed, 28/28, 269 aserciones.** Esas dos pruebas son los reenvíos válidos del alta y pasan por el código nuevo.
- `php artisan test --compact tests/Feature/Web/InventarioPiezasWebTest.php`: passed, 11/11, 131 aserciones.
- `php artisan test --compact tests/Feature/Web/PiezasWebTest.php`: passed, 23/23, 144 aserciones.
- `php artisan test --compact tests/Feature/Web/MovimientosWebTest.php`: passed, 15/15, 73 aserciones.
- `php artisan test --compact tests/Feature/Api/AccesoPorDesguaceTest.php`: passed, 21/21, 294 aserciones.

## Pruebas que debe añadir QA

Van en `tests/Feature/Api/MovimientoApiTest.php`, con sus helpers.

1. **B1, comprobación previa:**
   - El gerente da de alta una pieza en la sede A con la clave K y recibe 201.
   - La plataforma lo cambia a la sede B con `PUT /api/usuarios/{id}/desguace`. Esa ruta revoca los tokens, así que hay que volver a autenticarse con `Sanctum::actingAs($gerente->fresh())`.
   - El gerente reenvía `POST /api/piezas` con K y un tipo y un hueco de B.
   - Resultado esperado: `assertClaveYaUsada` y ninguna fila nueva (1 pieza, 1 movimiento, 1 `registro_sistema` y nada en el hueco de B).
2. **B1, `catch`:**
   - Se parte de `test_un_alta_intercalada_de_otro_usuario…`, con un cambio: el ganador es el mismo usuario con una copia del modelo que tiene `id_desguace` de A, y la petición la hace ese usuario ya en B.
   - Resultado esperado: 422 sin datos de la pieza y ninguna fila de la petición perdedora.
3. **I1, entrada posterior:**
   - Se da de alta la pieza P con K1.
   - Se registra una `entrada` sobre P con `POST /api/movimientos` y K2 (201).
   - `POST /api/piezas` con K2 debe dar `assertClaveYaUsada`, con 1 pieza, 2 movimientos, 2 `registro_sistema` y el stock de P sin cambios.
4. **I1, quién registró la pieza:**
   - Se crea la pieza con `piezaConCincoPendientes()`, que la asigna a un usuario de factory.
   - Su primer movimiento es `movimientoRegistrado($clave, $pieza, $gerente, Movimiento::ENTRADA)`.
   - El alta del gerente con esa clave debe dar 422. Así se prueba sola la condición de `piezas.id_usuario`.

Los reenvíos válidos ya los cubren las dos pruebas de antes y `InventarioPiezasWebTest::test_un_doble_envio_no_duplica_el_alta_ni_el_movimiento`.

Un aviso: si QA crea la pieza con `'id_usuario' => $gerente->id` y sin movimientos, su primera `entrada` cumple las tres condiciones y el reenvío se acepta. Es el caso (a) del apartado siguiente, no un error de la corrección.

## Casos que siguen abiertos (no los he cambiado)

- **(a) Piezas antiguas sin movimientos.** Si la pieza la registró el mismo usuario, su primera `entrada` por `registrar()` cumple las tres condiciones, y el alta con esa clave respondería 201 con esa pieza.
  - No expone datos de otro usuario ni de otra sede.
  - En producción hay piezas así, porque `2026_11_23_191645_create_existencias_pieza_table.php` pasó el stock antiguo a «Pendiente de ubicar» sin crear movimientos.
  - Exigir también `saldo_anterior === 0`, que siempre es 0 en un alta, lo cierra para las piezas con stock, pero no para las que tienen stock 0. Cerrarlo del todo obliga a marcar el movimiento del alta, y eso necesita una migración.
- **(b) El caso contrario a I1, en `registrar()`.** Si se reutiliza la clave de un alta en `POST /api/movimientos` con `accion=entrada` sobre esa misma pieza, se trata como reenvío: responde 201 con la entrada del alta y no registra otra.
  - Es el mismo usuario, con la misma pieza y en la misma sede.
  - No lo he cambiado porque la tarea pide no tocar `registrar()`, y separar este caso entraría en conflicto con (a).

`search-docs` respondió «Not connected», así que comprobé `whereKey()` y `doesntExist()` en el framework instalado (`vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:282` y `Query/Builder.php:4035`). En el repositorio no existe `.ai/rules`. No he tocado `tests/`, la migración nueva, `RegistroSistemaApiController`, `UsuarioApiController` ni las specs.
