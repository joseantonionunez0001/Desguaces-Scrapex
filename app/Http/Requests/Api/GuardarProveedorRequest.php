<?php

namespace App\Http\Requests\Api;

use App\Models\Desguace;
use App\Rules\ExisteEnMiSede;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de altas y ediciones de proveedores en la API.
 * El permiso lo comprueba la ruta (proveedores.crear / proveedores.editar), por eso authorize() devuelve true.
 */
class GuardarProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'id_desguace' => ['required', 'integer', new ExisteEnMiSede(Desguace::class)],
        ];
    }
}
