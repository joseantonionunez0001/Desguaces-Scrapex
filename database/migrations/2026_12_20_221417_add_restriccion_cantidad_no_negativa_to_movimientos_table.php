<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Impide en base de datos que movimientos.cantidad sea negativa, con la restricción
 * movimientos_cantidad_no_negativa: CHECK (cantidad >= 0). Acepta 0 porque retirarFicha() registra una
 * baja de 0 unidades cuando la pieza ya no tiene stock.
 *
 * Por qué CHECK y no unsigned:
 * - unsigned solo existe en MySQL y MariaDB. En PostgreSQL y SQLite, Laravel crea un integer normal y la
 *   columna seguiría admitiendo negativos.
 * - En MySQL, que un negativo en una columna unsigned dé error depende del modo estricto ('strict' en
 *   config/database.php). Sin él se guarda 0 con un aviso y el movimiento queda con una cantidad falsa.
 *   Un CHECK incumplido da error con cualquier modo SQL.
 *
 * Por motor:
 * - mysql, mariadb y pgsql: ALTER TABLE ... ADD CONSTRAINT ... CHECK. MySQL aplica los CHECK desde la
 *   8.0.16 y admite DROP CONSTRAINT desde la 8.0.19; MariaDB, ambos desde la 10.2. Al añadirla se
 *   comprueban las filas existentes: si algún movimiento ya tiene cantidad negativa, la migración falla
 *   sin cambiar nada.
 * - sqlite (lo usan las pruebas): no permite añadir un CHECK con ALTER TABLE. Dos triggers abortan la
 *   inserción o el cambio de cantidad cuando el valor nuevo es negativo. Solo vigilan escrituras nuevas.
 *   Si una migración posterior altera movimientos en SQLite, Laravel recrea la tabla y los triggers se
 *   pierden: esa migración tiene que volver a crearlos.
 */
return new class extends Migration
{
    private const RESTRICCION = 'movimientos_cantidad_no_negativa';

    private const TRIGGER_AL_INSERTAR = 'movimientos_cantidad_no_negativa_al_insertar';

    private const TRIGGER_AL_ACTUALIZAR = 'movimientos_cantidad_no_negativa_al_actualizar';

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->crearTriggerDeSqlite(self::TRIGGER_AL_INSERTAR, 'insert');
            $this->crearTriggerDeSqlite(self::TRIGGER_AL_ACTUALIZAR, 'update of cantidad');

            return;
        }

        DB::statement('alter table movimientos add constraint '.self::RESTRICCION.' check (cantidad >= 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('drop trigger if exists '.self::TRIGGER_AL_INSERTAR);
            DB::statement('drop trigger if exists '.self::TRIGGER_AL_ACTUALIZAR);

            return;
        }

        DB::statement('alter table movimientos drop constraint '.self::RESTRICCION);
    }

    /**
     * Trigger que sustituye al CHECK en SQLite: aborta la escritura si la cantidad nueva es negativa.
     */
    private function crearTriggerDeSqlite(string $nombre, string $evento): void
    {
        $mensaje = self::RESTRICCION.': la cantidad no puede ser negativa';

        DB::statement(<<<SQL
            create trigger {$nombre} before {$evento} on movimientos
            for each row when new.cantidad < 0
            begin
                select raise(abort, '{$mensaje}');
            end
            SQL);
    }
};
