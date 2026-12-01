<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Web\Concerns\MensajesDeValidacion;
use App\Models\User;
use App\Support\Acceso;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Alta y edición de cuentas del equipo de un desguace (gerentes y operarios).
 *
 * El rol se elige en el formulario, pero solo entre los que el usuario puede conceder.
 * El desguace solo lo elige la plataforma; para un administrador de desguace lo asigna el servidor (su sede activa).
 */
class GuardarUsuarioRequest extends FormRequest
{
    use MensajesDeValidacion;

    public function authorize(): bool
    {
        $permiso = $this->isMethod('POST') ? 'usuarios.crear' : 'usuarios.editar';

        return $this->user()?->can($permiso) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $usuario = $this->route('user');
        $usuario = $usuario instanceof User ? $usuario : null;
        $esAlta = $usuario === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($usuario?->getKey()),
            ],
            'password' => [$esAlta ? 'required' : 'nullable', 'confirmed', Password::defaults()],
            'rol' => ['required', 'string', Rule::in(Acceso::rolesConcedibles($this->user()))],
            // Solo la plataforma elige la sede (en el alta). Para el administrador de desguace la fija el servidor.
            'id_desguace' => ! $esAlta || ! ($this->user()?->esAdministradorPlataforma() ?? false)
                ? ['prohibited']
                : [
                    Rule::requiredIf(fn () => in_array($this->input('rol'), RoleSeeder::ROLES_DESGUACE, true)),
                    'prohibited_if:rol,'.RoleSeeder::PLATAFORMA,
                    'nullable',
                    'integer',
                    Rule::exists('desguaces', 'id_desguace')->whereNull('deleted_at'),
                ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'password' => 'contraseña',
            'rol' => 'rol',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->mensajesEnEspanol(['name', 'email', 'password', 'rol']),
            'email.unique' => 'Ya existe una cuenta con ese correo electrónico.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.lowercase' => 'El correo electrónico debe estar en minúsculas.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'rol.in' => 'No puedes asignar ese rol.',
            'id_desguace.required' => 'Selecciona el desguace de la cuenta.',
            'id_desguace.exists' => 'El desguace seleccionado no es válido.',
            'id_desguace.prohibited' => 'El desguace lo asigna Scrapex automáticamente.',
        ];
    }
}
