<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda la sede del registro en el momento de crearlo.
     *
     * Antes la sede se leía del autor, así que al cambiar a alguien de sede su historial
     * aparecía en la sede nueva. Los registros anteriores se rellenan con la sede actual de
     * su autor: es la mejor aproximación disponible y la única que hay.
     */
    public function up(): void
    {
        Schema::table('registro_sistema', function (Blueprint $table) {
            $table->foreignId('id_desguace')
                ->nullable()
                ->after('id_usuario')
                ->constrained('desguaces', 'id_desguace')
                ->nullOnDelete();
        });

        DB::table('registro_sistema')->update([
            'id_desguace' => DB::table('users')
                ->select('id_desguace')
                ->whereColumn('users.id', 'registro_sistema.id_usuario')
                ->limit(1),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('registro_sistema', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_desguace');
        });
    }
};
