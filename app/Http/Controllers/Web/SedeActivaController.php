<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Acceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Elección de la sede activa de la sesión. Solo se ofrecen (y se aceptan) las sedes asignadas al usuario.
 */
class SedeActivaController extends Controller
{
    // GET /sede
    public function elegir(Request $request): View|RedirectResponse
    {
        $usuario = $request->user();

        // Plataforma y cuentas sin rol de desguace no tienen sede que elegir.
        if (! $usuario instanceof User || ! $usuario->tieneRolDeDesguace()) {
            return redirect()->route('dashboard');
        }

        $sedes = Acceso::sedesDisponibles($usuario);

        // Una sola sede: se elige sola.
        if ($sedes->count() === 1) {
            Acceso::elegirSede($usuario, $request, (int) $sedes->first()->id_desguace);

            return redirect()->route('dashboard');
        }

        return view('sede.elegir', [
            'sedes' => $sedes,
            'activa' => Acceso::desguaceId($usuario),
        ]);
    }

    // POST /sede
    public function seleccionar(Request $request): RedirectResponse
    {
        $datos = $request->validate(['id_desguace' => ['required', 'integer']]);

        // Se valida en el servidor. Mismo 403 si la sede no existe o es de otro: no se revela nada.
        abort_unless(Acceso::elegirSede($request->user(), $request, (int) $datos['id_desguace']), 403, 'No tienes acceso a ese desguace.');

        return redirect()->route('dashboard')->with('success', 'Desguace activo cambiado.');
    }
}
