<?php

namespace App\Support;

use App\Models\Desguace;
use App\Models\Scopes\AlcanceDesguaceScope;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Punto único que decide a qué desguace y a qué cuentas puede acceder un usuario.
 *
 * Un usuario puede tener varias sedes asignadas (tabla desguace_user) pero trabaja con UNA sede activa:
 * - Web: la elige en la pantalla "Elige desguace" y se guarda en la sesión.
 * - API: la indica con la cabecera X-Sede. Sin cabecera se usa la sede por defecto (users.id_desguace).
 * - Con una sola sede asignada se elige sola.
 *
 * La sede activa solo es válida si está entre las asignadas y no está eliminada. Se calcula en cada
 * petición, de modo que un cambio de sedes o de rol se aplica en la siguiente petición.
 */
final class Acceso
{
    public const AVISO_SIN_DESGUACE = 'Tu cuenta no tiene un desguace asignado. Contacta con administración.';

    public const AVISO_ELEGIR_SEDE_API = 'Indica una sede asignada a tu cuenta en la cabecera X-Sede.';

    /** Clave de sesión (web) con la sede activa. */
    public const SESION_SEDE = 'sede_activa';

    /** Cabecera (API) con la sede activa. */
    public const CABECERA_SEDE = 'X-Sede';

    /**
     * Roles de administración: nadie los concede desde la gestión de equipos de una sede.
     */
    public const ROLES_ADMINISTRACION = [
        RoleSeeder::PLATAFORMA,
        RoleSeeder::ADMIN_DESGUACE,
        RoleSeeder::ADMINISTRADOR,
    ];

    /**
     * La plataforma opera cualquier sede; el resto de roles de desguace, solo las suyas.
     */
    private static function opera(?User $usuario): bool
    {
        return $usuario !== null && ($usuario->tieneRolDeDesguace() || $usuario->esAdministradorPlataforma());
    }

    /**
     * Ids de las sedes asignadas al usuario que siguen activas (no eliminadas). Vacío si no tiene rol de desguace.
     *
     * @return list<int>
     */
    public static function sedesAsignadasIds(?User $usuario): array
    {
        if (! $usuario) {
            return [];
        }

        // La plataforma elige entre todas las sedes activas.
        if ($usuario->esAdministradorPlataforma()) {
            return DB::table('desguaces')
                ->whereNull('deleted_at')
                ->orderBy('id_desguace')
                ->pluck('id_desguace')
                ->map(fn ($id): int => (int) $id)
                ->all();
        }

        if (! $usuario->tieneRolDeDesguace()) {
            return [];
        }

        // Consulta directa: no pasa por el scope global de Desguace (evita recursión).
        return DB::table('desguace_user')
            ->join('desguaces', 'desguaces.id_desguace', '=', 'desguace_user.id_desguace')
            ->where('desguace_user.user_id', $usuario->getKey())
            ->whereNull('desguaces.deleted_at')
            ->orderBy('desguaces.id_desguace')
            ->pluck('desguaces.id_desguace')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Sedes entre las que puede elegir el usuario (solo las suyas).
     *
     * @return Collection<int, Desguace>
     */
    public static function sedesDisponibles(?User $usuario): Collection
    {
        $ids = self::sedesAsignadasIds($usuario);

        if ($ids === []) {
            return new Collection;
        }

        // Sin el alcance por sede: la lista ya está limitada a las sedes asignadas al propio usuario.
        return Desguace::query()
            ->withoutGlobalScope(AlcanceDesguaceScope::class)
            ->whereIn('id_desguace', $ids)
            ->orderBy('nombre')
            ->orderBy('id_desguace')
            ->get();
    }

    /**
     * Id de la sede activa, o null si el usuario no puede acceder a datos de ninguna sede
     * (sin rol de desguace, sin sedes, sede activa no asignada o eliminada, o sin elegir todavía).
     */
    public static function desguaceId(?User $usuario): ?int
    {
        if (! self::opera($usuario)) {
            return null;
        }

        $peticion = app()->bound('request') ? request() : null;
        $solicitada = self::sedeSolicitada($usuario, $peticion);
        $clave = "acceso.sede.{$usuario->getKey()}.".($solicitada ?? 'ninguna');

        // Se memoriza solo durante la petición actual: el scope global consulta la sede en cada query.
        if ($peticion !== null && $peticion->attributes->has($clave)) {
            return $peticion->attributes->get($clave);
        }

        $asignadas = self::sedesAsignadasIds($usuario);

        if ($solicitada !== null) {
            // Una sede pedida que no está asignada NO cae en otra: se rechaza.
            $resultado = in_array($solicitada, $asignadas, true) ? $solicitada : null;
        } else {
            $resultado = count($asignadas) === 1 ? $asignadas[0] : null;
        }

        $peticion?->attributes->set($clave, $resultado);

        return $resultado;
    }

    /**
     * Sede que pide la petición actual: sesión en la web, cabecera en la API (o la sede por defecto).
     */
    private static function sedeSolicitada(User $usuario, ?Request $peticion): ?int
    {
        if ($peticion === null) {
            return null;
        }

        if ($peticion->is('api/*')) {
            $cabecera = $peticion->header(self::CABECERA_SEDE);

            if ($cabecera !== null && $cabecera !== '') {
                return ctype_digit((string) $cabecera) ? (int) $cabecera : 0;
            }

            return $usuario->id_desguace !== null ? (int) $usuario->id_desguace : null;
        }

        if (! $peticion->hasSession()) {
            return null;
        }

        $valor = $peticion->session()->get(self::SESION_SEDE);

        return is_int($valor) || (is_string($valor) && ctype_digit($valor)) ? (int) $valor : null;
    }

    /**
     * Fija la sede activa en la sesión web. Devuelve false si no está entre las asignadas.
     */
    public static function elegirSede(User $usuario, Request $peticion, int $idDesguace): bool
    {
        if (! in_array($idDesguace, self::sedesAsignadasIds($usuario), true)) {
            return false;
        }

        $peticion->session()->put(self::SESION_SEDE, $idDesguace);

        return true;
    }

    /**
     * true si el usuario tiene un rol de desguace pero ninguna sede válida (acceso bloqueado).
     */
    public static function sinDesguaceAsignado(?User $usuario): bool
    {
        return $usuario !== null
            && $usuario->tieneRolDeDesguace()
            && self::sedesAsignadasIds($usuario) === [];
    }

    /**
     * true si tiene sedes asignadas pero todavía no hay una sede activa válida (debe elegirla).
     */
    public static function debeElegirSede(?User $usuario): bool
    {
        return $usuario !== null
            && $usuario->tieneRolDeDesguace()
            && ! self::sinDesguaceAsignado($usuario)
            && self::desguaceId($usuario) === null;
    }

    /**
     * Cuentas que el usuario puede consultar: todas para la plataforma, las de su sede activa para
     * el administrador de desguace y ninguna en cualquier otro caso.
     *
     * @return Builder<User>
     */
    public static function usuariosVisibles(User $actor): Builder
    {
        if ($actor->esAdministradorPlataforma()) {
            return User::query();
        }

        $idDesguace = $actor->esAdministradorDesguace() ? self::desguaceId($actor) : null;

        return $idDesguace === null
            ? User::query()->whereRaw('1 = 0')
            : User::query()->delDesguace($idDesguace);
    }

    /**
     * La plataforma gestiona cualquier cuenta menos la propia. El administrador de desguace solo gestiona
     * gerentes, operarios y cuentas sin rol de su sede activa, y nunca su propia cuenta.
     */
    public static function puedeGestionarEquipo(User $actor, User $objetivo): bool
    {
        if ($objetivo->is($actor)) {
            return false;
        }

        if ($actor->esAdministradorPlataforma()) {
            return true;
        }

        $idDesguace = $actor->esAdministradorDesguace() ? self::desguaceId($actor) : null;

        return $idDesguace !== null
            && $objetivo->perteneceASede($idDesguace)
            && ! $objetivo->hasAnyRole(self::ROLES_ADMINISTRACION)
            // Una cuenta con sedes ajenas al administrador no se edita ni se borra desde otra sede.
            && array_diff($objetivo->sedesAsignadas()->pluck('desguaces.id_desguace')->map(fn ($id): int => (int) $id)->all(), self::sedesAsignadasIds($actor)) === [];
    }

    /**
     * Roles que puede conceder el usuario: la plataforma cualquier rol vigente; el administrador de
     * desguace solo gerente y operario (nunca un rol de plataforma ni de administración).
     *
     * @return list<string>
     */
    public static function rolesConcedibles(User $actor): array
    {
        if ($actor->esAdministradorPlataforma()) {
            return [RoleSeeder::PLATAFORMA, RoleSeeder::ADMIN_DESGUACE, ...RoleSeeder::ROLES_GESTIONABLES];
        }

        return $actor->esAdministradorDesguace() && self::desguaceId($actor) !== null
            ? RoleSeeder::ROLES_GESTIONABLES
            : [];
    }

    /**
     * Sedes que el actor puede asignar a otros: todas las existentes para la plataforma;
     * solo las suyas para el administrador de desguace; ninguna para el resto.
     *
     * @return list<int>
     */
    public static function sedesAsignablesIds(User $actor): array
    {
        if ($actor->esAdministradorPlataforma()) {
            return Desguace::query()->pluck('id_desguace')->map(fn ($id): int => (int) $id)->all();
        }

        return $actor->esAdministradorDesguace() ? self::sedesAsignadasIds($actor) : [];
    }
}
