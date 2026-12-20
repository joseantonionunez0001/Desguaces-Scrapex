<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\GuardarProveedorRequest;
use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;

class ProveedorApiController extends Controller
{
    // GET /api/proveedores
    public function index(): JsonResponse
    {
        $proveedores = Proveedor::with('desguace')->paginate($this->porPagina())->items();

        return response()->json([
            'data' => $proveedores,
            'success' => 1,
        ], 200);
    }

    // GET /api/proveedores/1
    public function show(string $id): JsonResponse
    {
        $proveedor = Proveedor::with('desguace')->findOrFail($id);

        return response()->json([
            'data' => $proveedor,
            'success' => 1,
        ], 200);
    }

    // POST /api/proveedores
    public function store(GuardarProveedorRequest $request): JsonResponse
    {
        $proveedor = Proveedor::create($request->validated());

        return response()->json([
            'data' => $proveedor,
            'success' => 1,
        ], 201);
    }

    // PUT /api/proveedores/1
    public function update(GuardarProveedorRequest $request, string $id): JsonResponse
    {
        $proveedor = Proveedor::findOrFail($id);
        $proveedor->update($request->validated());

        return response()->json([
            'data' => $proveedor,
            'success' => 1,
        ], 200);
    }

    // DELETE /api/proveedores/1 (borrado lógico)
    public function destroy(string $id): JsonResponse
    {
        Proveedor::findOrFail($id)->delete();

        return response()->json([
            'data' => 'Proveedor eliminado',
            'success' => 1,
        ], 200);
    }
}
