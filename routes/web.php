<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\DosFactoresController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CookiesController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

// Elección del banner de cookies (aceptar o rechazar todas). Es pública y protegida por CSRF.
Route::post('/cookies', [CookiesController::class, 'store'])->name('cookies.consentimiento');

// Solo para invitados (no autenticados).
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    // Límite de intentos para dificultar ataques de fuerza bruta.
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');

    // Segundo factor: el usuario ya ha pasado la contraseña y tiene el código pendiente.
    Route::get('/dos-factores', [DosFactoresController::class, 'create'])->name('dos-factores.create');
    Route::post('/dos-factores', [DosFactoresController::class, 'store'])->middleware('throttle:5,1')->name('dos-factores.store');
});

// Solo para usuarios autenticados.
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    // El logout solo acepta POST (protegido por CSRF).
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

/*
 * Rutas por módulo.
 *
 * Cada pantalla vive en su propio archivo dentro de routes/web/ (por ejemplo routes/web/vehiculos.php).
 * Se cargan todos automáticamente, de modo que añadir un módulo nuevo no obliga a editar este archivo
 * y las ramas de desarrollo no entran en conflicto entre sí.
 */
foreach (glob(__DIR__.'/web/*.php') ?: [] as $archivoDeRutas) {
    require $archivoDeRutas;
}
