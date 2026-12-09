<?php

namespace Database\Factories;

use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Proveedor>
 */
class ProveedorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->company(),
            'telefono' => fake()->numerify('6########'),
            'email' => fake()->unique()->companyEmail(),
            'direccion' => fake()->streetAddress(),
            'id_desguace' => fn (): int => DesguaceFactory::idPorDefecto(),
        ];
    }
}
