<?php

/**
 * Copia los datos de una base SQLite de Desguaces Scrapex a la base MySQL o MariaDB configurada en el .env.
 *
 * Uso, desde la raíz del proyecto y con las migraciones ya ejecutadas en el destino:
 *
 *   php .kiro/powers/scrapex-base-de-datos/skills/copiar-sqlite-a-mysql/scripts/copiar-sqlite-a-mysql.php [ruta.sqlite] [--incluir-temporales] [--forzar]
 *
 * Garantías:
 * - Abre la SQLite en solo lectura: el archivo de origen no cambia.
 * - Solo escribe en tablas vacías del destino. Si alguna ya tiene filas, se detiene sin copiar nada.
 * - Copia todo en una única transacción, en el orden de las claves foráneas. Ante cualquier error, deshace la copia.
 * - No copia `migrations` (el destino tiene la suya) ni, salvo --incluir-temporales, `cache` y `cache_locks`.
 * - Si una columna del origen no existe en el destino y tiene datos, se detiene (salvo --forzar).
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

$raiz = getcwd();

if (! is_file($raiz.'/artisan')) {
    fwrite(STDERR, "Ejecuta el script desde la raíz del proyecto (la carpeta que contiene artisan).\n");
    exit(2);
}

$argumentos = array_slice($argv, 1);
$opciones = array_values(array_filter($argumentos, fn (string $argumento): bool => str_starts_with($argumento, '--')));
$posicionales = array_values(array_diff($argumentos, $opciones));
$rutaOrigen = $posicionales[0] ?? 'database/database.sqlite';
$incluirTemporales = in_array('--incluir-temporales', $opciones, true);
$forzar = in_array('--forzar', $opciones, true);

require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$rutaAbsoluta = realpath($rutaOrigen);

if ($rutaAbsoluta === false || ! is_file($rutaAbsoluta)) {
    fwrite(STDERR, "No existe la base de origen: {$rutaOrigen}\n");
    exit(2);
}

$destino = DB::connection();

if (! in_array($destino->getDriverName(), ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "El destino debe ser MySQL o MariaDB. DB_CONNECTION apunta a {$destino->getDriverName()}.\n");
    exit(2);
}

$soloLectura = class_exists(\Pdo\Sqlite::class)
    ? [\Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY]
    : [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY];

config(['database.connections.origen_sqlite' => [
    'driver' => 'sqlite',
    'database' => $rutaAbsoluta,
    'prefix' => '',
    'foreign_key_constraints' => false,
    'options' => $soloLectura,
]]);

$origen = DB::connection('origen_sqlite');
$esquemaOrigen = Schema::connection('origen_sqlite');
$esquemaDestino = Schema::connection($destino->getName());

echo "Origen:  {$rutaAbsoluta} (solo lectura)\n";
echo "Destino: {$destino->getDriverName()} {$destino->getDatabaseName()}\n\n";

$temporales = ['cache', 'cache_locks'];
$tablas = collect($esquemaOrigen->getTables())
    ->pluck('name')
    ->reject(fn (string $tabla): bool => str_starts_with($tabla, 'sqlite_') || $tabla === 'migrations')
    ->values();
$omitidas = $incluirTemporales ? [] : $tablas->intersect($temporales)->values()->all();
$tablas = $tablas->diff($omitidas)->values();

$problemas = [];
$avisos = [];

$migracionesSinAplicar = $origen->table('migrations')->pluck('migration')
    ->diff($destino->table('migrations')->pluck('migration'));

foreach ($migracionesSinAplicar as $migracion) {
    $avisos[] = "El origen ejecutó {$migracion}, que no figura en el destino.";
}

/** @var array<string, list<string>> $columnasPorTabla */
$columnasPorTabla = [];
/** @var array<string, int> $filasEnOrigen */
$filasEnOrigen = [];

foreach ($tablas as $tabla) {
    if (! $esquemaDestino->hasTable($tabla)) {
        $problemas[] = "La tabla {$tabla} no existe en el destino. Ejecuta antes php artisan migrate.";

        continue;
    }

    $columnasOrigen = $esquemaOrigen->getColumnListing($tabla);
    $columnasDestino = $esquemaDestino->getColumnListing($tabla);
    $filasEnOrigen[$tabla] = $origen->table($tabla)->count();

    foreach (array_diff($columnasOrigen, $columnasDestino) as $columna) {
        $conValor = $origen->table($tabla)->whereNotNull($columna)->count();
        $mensaje = "{$tabla}.{$columna} no existe en el destino ({$conValor} filas con valor).";

        if ($conValor > 0 && ! $forzar) {
            $problemas[] = $mensaje.' Usa --forzar para copiar sin esa columna.';
        } else {
            $avisos[] = $mensaje;
        }
    }

    foreach (array_diff($columnasDestino, $columnasOrigen) as $columna) {
        $avisos[] = "{$tabla}.{$columna} solo existe en el destino: las filas copiadas tendrán su valor por defecto.";
    }

    $filasEnDestino = $destino->table($tabla)->count();

    if ($filasEnOrigen[$tabla] > 0 && $filasEnDestino > 0) {
        $problemas[] = "La tabla {$tabla} del destino ya tiene {$filasEnDestino} filas. El script solo escribe en tablas vacías.";
    }

    $columnasPorTabla[$tabla] = array_values(array_intersect($columnasOrigen, $columnasDestino));
}

// Orden de inserción: cada tabla después de las tablas a las que apuntan sus claves foráneas.
$dependencias = [];

foreach (array_keys($columnasPorTabla) as $tabla) {
    $dependencias[$tabla] = collect($esquemaDestino->getForeignKeys($tabla))
        ->pluck('foreign_table')
        ->filter(fn (string $padre): bool => $padre !== $tabla && array_key_exists($padre, $columnasPorTabla))
        ->unique()
        ->values()
        ->all();
}

$orden = [];

while (count($orden) < count($dependencias)) {
    $preparadas = array_values(array_filter(
        array_keys($dependencias),
        fn (string $tabla): bool => ! in_array($tabla, $orden, true) && array_diff($dependencias[$tabla], $orden) === [],
    ));

    if ($preparadas === []) {
        $problemas[] = 'Dependencias circulares entre: '.implode(', ', array_diff(array_keys($dependencias), $orden)).'.';

        break;
    }

    sort($preparadas);
    array_push($orden, ...$preparadas);
}

foreach ($avisos as $aviso) {
    echo "Aviso: {$aviso}\n";
}

if ($problemas !== []) {
    foreach ($problemas as $problema) {
        fwrite(STDERR, "Problema: {$problema}\n");
    }

    fwrite(STDERR, "\nNo se ha copiado nada.\n");
    exit(1);
}

$aCopiar = array_values(array_filter($orden, fn (string $tabla): bool => $filasEnOrigen[$tabla] > 0));

try {
    $destino->transaction(function () use ($origen, $destino, $columnasPorTabla, $aCopiar): void {
        foreach ($aCopiar as $tabla) {
            $lote = [];

            foreach ($origen->table($tabla)->select($columnasPorTabla[$tabla])->cursor() as $fila) {
                $lote[] = (array) $fila;

                if (count($lote) === 200) {
                    $destino->table($tabla)->insert($lote);
                    $lote = [];
                }
            }

            if ($lote !== []) {
                $destino->table($tabla)->insert($lote);
            }
        }
    });
} catch (Throwable $error) {
    fwrite(STDERR, 'Error al copiar: '.$error->getMessage()."\nSe ha deshecho la transacción: no se ha copiado nada.\n");
    exit(1);
}

if (class_exists(PermissionRegistrar::class)) {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

$todoIgual = true;
echo "\nTabla                         Origen  Destino\n";

foreach ($orden as $tabla) {
    $enDestino = $destino->table($tabla)->count();
    $igual = $enDestino === $filasEnOrigen[$tabla];
    $todoIgual = $todoIgual && $igual;
    printf("%-28s %7d %8d  %s\n", $tabla, $filasEnOrigen[$tabla], $enDestino, $igual ? 'OK' : 'DISTINTO');
}

if ($omitidas !== []) {
    echo "\nNo copiadas (datos temporales que Laravel regenera): ".implode(', ', $omitidas)."\n";
}

echo $todoIgual ? "\nCopia completa.\n" : "\nHay tablas con recuentos distintos. Revisa la salida.\n";
exit($todoIgual ? 0 : 1);
