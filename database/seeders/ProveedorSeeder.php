<?php

namespace Database\Seeders;

use App\Models\Desguace;
use App\Models\Proveedor;
use Illuminate\Database\Seeder;

class ProveedorSeeder extends Seeder
{
    /**
     * Crea dos proveedores de ejemplo en cada desguace existente.
     */
    public function run(): void
    {
        Desguace::query()->withoutGlobalScopes()->get()->each(function (Desguace $desguace): void {
            Proveedor::factory(2)->create(['id_desguace' => $desguace->id_desguace]);
        });
    }
}
