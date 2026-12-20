<?php

namespace App\Http\Controllers;

use App\Support\ConsentimientoCookies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CookiesController extends Controller
{
    // POST /cookies (formulario del banner, con CSRF)
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'eleccion' => ['required', Rule::in([ConsentimientoCookies::ACEPTADAS, ConsentimientoCookies::RECHAZADAS])],
        ]);

        return redirect()->back()->cookie(
            ConsentimientoCookies::NOMBRE,
            $datos['eleccion'],
            ConsentimientoCookies::DURACION_MINUTOS,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        );
    }
}
