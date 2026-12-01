<?php

namespace App\Services;

use App\Models\Desguace;
use App\Models\User;
use App\Support\Acceso;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Operaciones de administración de sedes y cuentas. Las usan la web, la API y los comandos artisan,
 * de modo que las mismas reglas valen en todos los sitios.
 */
class AdministracionDesguaces
{
    /**
     * Designa (o sustituye) al administrador de una sede con una cuenta existente.
     * El administrador anterior pierde el rol y sus sesiones, pero conserva su cuenta.
     *
     * @throws DomainException
     */
    public function designarAdministrador(Desguace $desguace, User $nuevo): User
    {
        if ($nuevo->esAdministradorPlataforma()) {
            throw new DomainException('Una cuenta de administrador de plataforma no puede administrar un desguace.');
        }

        if ($nuevo->esAdministradorDesguace()
            && $nuevo->sedesAsignadas()->exists()
            && ! $nuevo->perteneceASede((int) $desguace->id_desguace)) {
            throw new DomainException('Esa cuenta ya administra otro desguace. Sustitúyela allí antes de reasignarla.');
        }

        return DB::transaction(function () use ($desguace, $nuevo): User {
            $anteriores = User::role(RoleSeeder::ADMIN_DESGUACE)
                ->delDesguace($desguace->id_desguace)
                ->whereKeyNot($nuevo->getKey())
                ->get();

            foreach ($anteriores as $anterior) {
                // Deja de administrar ESTA sede. Si administraba otras, conserva el rol y esas sedes.
                $anterior->sedesAsignadas()->detach($desguace->id_desguace);
                $this->reajustarSedePorDefecto($anterior);

                if ($anterior->sedesAsignadas()->doesntExist()) {
                    $anterior->removeRole(RoleSeeder::ADMIN_DESGUACE);
                }

                $this->revocarAccesos($anterior);
            }

            if ($nuevo->esAdministradorDesguace()) {
                // Ya administra esta sede y quizá otras: se añade sin quitar las demás.
                $cambiaDeSede = ! $nuevo->perteneceASede((int) $desguace->id_desguace);
                $nuevo->sedesAsignadas()->syncWithoutDetaching([$desguace->id_desguace]);
            } else {
                // El rol no es por sede: una cuenta que pasa a administrar esta sede no conserva otras sedes.
                $cambiaDeSede = true;
                $nuevo->id_desguace = $desguace->id_desguace;
                $nuevo->save();
                $nuevo->sedesAsignadas()->sync([$desguace->id_desguace]);
            }
            $nuevo->syncRoles([RoleSeeder::ADMIN_DESGUACE]);

            if ($cambiaDeSede) {
                $this->revocarAccesos($nuevo);
            }

            return $nuevo->refresh();
        });
    }

    /**
     * Da de alta una cuenta nueva y la designa administradora de la sede.
     *
     * @param  array{name: string, email: string, password: string}  $datos
     */
    public function altaAdministrador(Desguace $desguace, array $datos): User
    {
        return DB::transaction(function () use ($desguace, $datos): User {
            $usuario = new User;
            $usuario->name = $datos['name'];
            $usuario->email = $datos['email'];
            // El cast "hashed" del modelo cifra la contraseña.
            $usuario->password = $datos['password'];
            $usuario->save();

            return $this->designarAdministrador($desguace, $usuario);
        });
    }

    /**
     * Cambia la sede de una cuenta de gerente, operario o sin rol.
     * El acceso a la sede anterior se revoca: el alcance se calcula en cada petición y además
     * se cierran sus sesiones y tokens.
     *
     * @throws DomainException
     */
    public function asignarDesguace(User $usuario, Desguace $desguace): User
    {
        if ($usuario->esAdministradorPlataforma()) {
            throw new DomainException('Las cuentas de plataforma no pertenecen a ningún desguace.');
        }

        if ($usuario->esAdministradorDesguace()) {
            throw new DomainException('Para cambiar al administrador de un desguace usa la designación de administrador.');
        }

        $usuario->id_desguace = $desguace->id_desguace;
        $usuario->save();
        // Cambiar de sede sustituye todas las sedes anteriores.
        $usuario->sedesAsignadas()->sync([$desguace->id_desguace]);
        $this->revocarAccesos($usuario);

        return $usuario->refresh();
    }

    /**
     * Habilita una cuenta existente como administrador de plataforma.
     *
     * @throws DomainException
     */
    public function habilitarPlataforma(User $usuario): User
    {
        if ($usuario->id_desguace !== null || $usuario->sedesAsignadas()->exists() || $usuario->tieneRolDeDesguace()) {
            throw new DomainException('La cuenta pertenece a un desguace. Usa una cuenta independiente para la plataforma.');
        }

        $usuario->assignRole(RoleSeeder::PLATAFORMA);
        $this->revocarAccesos($usuario);

        return $usuario->refresh();
    }

    /**
     * Sincroniza las sedes de una cuenta. La plataforma puede dejar cualquier conjunto; el administrador
     * de desguace solo toca sus propias sedes: las demás sedes de la cuenta se conservan.
     *
     * @param  list<int>  $ids  sedes que debe tener la cuenta dentro del ámbito del actor
     *
     * @throws DomainException
     */
    public function sincronizarSedes(User $actor, User $usuario, array $ids): User
    {
        if ($usuario->esAdministradorPlataforma()) {
            throw new DomainException('Las cuentas de plataforma no pertenecen a ningún desguace.');
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $permitidas = Acceso::sedesAsignablesIds($actor);

        if (array_diff($ids, $permitidas) !== []) {
            throw new DomainException('Solo puedes asignar sedes a las que tienes acceso.');
        }

        // Sedes de la cuenta fuera del ámbito del actor: no se tocan.
        $actuales = $usuario->sedesAsignadas()->pluck('desguaces.id_desguace')->map(fn ($id): int => (int) $id)->all();
        $ajenas = $actor->esAdministradorPlataforma() ? [] : array_values(array_diff($actuales, $permitidas));
        $resultado = array_values(array_unique([...$ids, ...$ajenas]));

        DB::transaction(function () use ($usuario, $resultado): void {
            $usuario->sedesAsignadas()->sync($resultado);
            $this->reajustarSedePorDefecto($usuario);
        });

        $this->revocarAccesos($usuario);

        return $usuario->refresh();
    }

    /**
     * Mantiene users.id_desguace (sede por defecto) dentro de las sedes asignadas.
     */
    private function reajustarSedePorDefecto(User $usuario): void
    {
        $sedes = DB::table('desguace_user')->where('user_id', $usuario->getKey())->orderBy('id_desguace')->pluck('id_desguace');

        if ($sedes->isEmpty()) {
            $nueva = null;
        } elseif ($usuario->id_desguace !== null && $sedes->contains($usuario->id_desguace)) {
            return;
        } else {
            $nueva = $sedes->first();
        }

        $usuario->id_desguace = $nueva;
        $usuario->saveQuietly();
    }

    /**
     * Cierra las sesiones guardadas en base de datos y elimina los tokens de API:
     * el siguiente acceso exige iniciar sesión de nuevo.
     */
    public function revocarAccesos(User $usuario): void
    {
        $usuario->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $usuario->getKey())->delete();
        }
    }
}
