<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DosFactoresController extends Controller
{
    // Id del usuario que ya ha pasado la contraseña y falta el segundo factor.
    private const CLAVE_SESION = 'login.dos_factores_id';

    // GET /dos-factores
    public function create(Request $request): View|RedirectResponse
    {
        $usuario = $this->usuarioPendiente($request);

        if (! $usuario) {
            return redirect()->route('login');
        }

        // Primera vez: se crea la clave que el usuario añadirá a Google Authenticator.
        if ($usuario->dos_factores_secreto === null) {
            $usuario->forceFill(['dos_factores_secreto' => Totp::generarSecreto()])->save();
        }

        $configurando = ! $usuario->tieneDosFactoresActivo();

        return view('auth.dos-factores', [
            'configurando' => $configurando,
            'claveAgrupada' => $configurando ? Totp::agrupar($usuario->dos_factores_secreto) : null,
        ]);
    }

    // POST /dos-factores
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'digits:6'],
        ], [
            'codigo.required' => 'Escribe el código de 6 dígitos de la app.',
            'codigo.digits' => 'El código tiene que tener 6 dígitos.',
        ]);

        $usuario = $this->usuarioPendiente($request);

        if (! $usuario) {
            return redirect()->route('login');
        }

        $paso = Totp::verificar($usuario->dos_factores_secreto, $datos['codigo'], $usuario->dos_factores_ultimo_paso);

        if ($paso === null) {
            return back()->withErrors(['codigo' => 'El código no es correcto. Revisa que sea el actual de la app.']);
        }

        $usuario->forceFill(['dos_factores_ultimo_paso' => $paso]);

        if (! $usuario->tieneDosFactoresActivo()) {
            $usuario->dos_factores_activo_en = now();
        }

        $usuario->save();

        $recordar = $request->session()->pull('login.recordar', false);
        $request->session()->forget(self::CLAVE_SESION);

        Auth::login($usuario, $recordar);

        // Evita la fijación de sesión, igual que en el login sin 2FA.
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function usuarioPendiente(Request $request): ?User
    {
        $id = $request->session()->get(self::CLAVE_SESION);

        return $id ? User::find($id) : null;
    }
}
