<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Acceso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea a quien tiene un rol de desguace y no tiene una sede activa válida.
 *
 * - Sin ninguna sede asignada: 403 con aviso.
 * - Con sedes pero sin sede activa: la web redirige a "Elige desguace"; la API responde 403.
 *
 * Se aplica a todas las rutas web (y a las de la API). Solo quedan fuera las pantallas
 * que necesita esa cuenta para ver el aviso, elegir sede o salir.
 */
class ExigeDesguaceAsignado
{
    /**
     * Rutas que una cuenta sin sede puede seguir usando.
     */
    private const RUTAS_PERMITIDAS = ['home', 'dashboard', 'logout', 'login', 'register'];

    /**
     * Rutas que una cuenta que aún no ha elegido sede puede usar (el dashboard no).
     */
    private const RUTAS_ELEGIR_SEDE = ['home', 'logout', 'login', 'register', 'sede.elegir', 'sede.seleccionar'];

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            return $next($request);
        }

        $api = $request->expectsJson() || $request->is('api/*');

        if (Acceso::sinDesguaceAsignado($usuario)) {
            if ($request->routeIs(...self::RUTAS_PERMITIDAS)) {
                return $next($request);
            }

            return $api
                ? response()->json(['data' => Acceso::AVISO_SIN_DESGUACE, 'success' => 0], 403)
                : abort(403, Acceso::AVISO_SIN_DESGUACE);
        }

        if (Acceso::debeElegirSede($usuario) && ! $request->routeIs(...self::RUTAS_ELEGIR_SEDE)) {
            if ($request->is('api/*')) {
                return response()->json(['data' => Acceso::AVISO_ELEGIR_SEDE_API, 'success' => 0], 403);
            }

            return $request->expectsJson()
                ? response()->json(['data' => 'Elige un desguace.', 'success' => 0], 403)
                : redirect()->route('sede.elegir');
        }

        return $next($request);
    }
}
