<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Doble factor con TOTP (Google Authenticator).
     * - dos_factores_secreto: clave base32 cifrada con APP_KEY.
     * - dos_factores_activo_en: fecha en la que el usuario confirmó su primer código.
     * - dos_factores_ultimo_paso: último intervalo de 30 s aceptado, para impedir reutilizar un código.
     */
    public function up(): void
    {
        // Versión anterior por correo: se retira si existe en la base de datos local.
        if (Schema::hasColumn('users', 'codigo_dos_factores')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['codigo_dos_factores', 'codigo_dos_factores_expira_en']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->text('dos_factores_secreto')->nullable()->after('password');
            $table->timestamp('dos_factores_activo_en')->nullable()->after('dos_factores_secreto');
            $table->unsignedBigInteger('dos_factores_ultimo_paso')->nullable()->after('dos_factores_activo_en');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['dos_factores_secreto', 'dos_factores_activo_en', 'dos_factores_ultimo_paso']);
        });
    }
};
