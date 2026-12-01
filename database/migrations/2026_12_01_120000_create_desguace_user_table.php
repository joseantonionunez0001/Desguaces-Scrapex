<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sedes asignadas a cada usuario. users.id_desguace se conserva como sede por defecto.
 * Migracion aditiva: copia la sede actual de cada usuario a la tabla pivote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desguace_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('id_desguace');
            $table->foreign('id_desguace')->references('id_desguace')->on('desguaces')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'id_desguace']);
        });

        $ahora = now();

        DB::table('users')
            ->whereNotNull('id_desguace')
            ->orderBy('id')
            ->select(['id', 'id_desguace'])
            ->chunkById(500, function ($usuarios) use ($ahora): void {
                DB::table('desguace_user')->insert(
                    $usuarios->map(fn ($u): array => [
                        'user_id' => $u->id,
                        'id_desguace' => $u->id_desguace,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('desguace_user');
    }
};
