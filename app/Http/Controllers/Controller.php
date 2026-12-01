<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** Tamano de pagina de los listados de la API: ?per_page=N (por defecto 50, maximo 100). */
    protected function porPagina(): int
    {
        return max(1, min(100, (int) request()->query('per_page', 50)));
    }
}
