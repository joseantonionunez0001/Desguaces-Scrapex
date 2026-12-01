<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Web\SedeActivaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

// Solo para invitados (no autenticados).
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    // Límite de intentos para dificultar ataques de fuerza bruta.
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');
});

// Solo para usuarios autenticados.
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    // Sede activa: elegirla y cambiarla. Solo se aceptan sedes asignadas al usuario.
    Route::get('/sede', [SedeActivaController::class, 'elegir'])->name('sede.elegir');
    Route::post('/sede', [SedeActivaController::class, 'seleccionar'])->name('sede.seleccionar');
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
