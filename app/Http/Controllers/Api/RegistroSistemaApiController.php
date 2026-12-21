<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RegistroSistema;
use App\Support\Acceso;
use Illuminate\Http\Request;

// Registro de auditoria: solo lectura y alta. No se modifica ni se borra.
class RegistroSistemaApiController extends Controller
{
    // GET /api/registro-sistema
    public function index()
    {
        $registros = RegistroSistema::with('usuario')->paginate($this->porPagina())->items();

        return response()->json([
            'data' => $registros,
            'success' => 1,
        ], 200);
    }

    // GET /api/registro-sistema/1
    public function show(string $id)
    {
        $registro = RegistroSistema::with('usuario')->findOrFail($id);

        return response()->json([
            'data' => $registro,
            'success' => 1,
        ], 200);
    }

    // POST /api/registro-sistema
    public function store(Request $request)
    {
        // El autor, la sede y la fecha los fija siempre el servidor, nunca el cliente:
        // si el cliente envía fecha_hora o id_usuario, se ignoran.
        $registro = new RegistroSistema;
        $registro->fecha_hora = now();
        $registro->id_usuario = $request->user()->id;
        $registro->id_desguace = Acceso::desguaceId($request->user());
        $registro->save();

        return response()->json([
            'data' => $registro,
            'success' => 1,
        ], 201);
    }
}
