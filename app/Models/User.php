<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Scopes\AlcanceDesguaceScope;
use App\Support\Acceso;
use Database\Factories\UserFactory;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'id_desguace'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        // users.id_desguace es la sede por defecto y siempre forma parte de las sedes asignadas.
        static::saved(function (User $usuario): void {
            if ($usuario->id_desguace !== null && ($usuario->wasRecentlyCreated || $usuario->wasChanged('id_desguace'))) {
                $usuario->sedesAsignadas()->syncWithoutDetaching([$usuario->id_desguace]);
            }
        });
    }

    // Sedes asignadas al usuario (tabla desguace_user). Solo sedes no eliminadas.
    // Se quita el alcance por sede porque la relacion ya esta limitada por la tabla pivote.
    public function sedesAsignadas(): BelongsToMany
    {
        return $this->belongsToMany(Desguace::class, 'desguace_user', 'user_id', 'id_desguace', 'id', 'id_desguace')
            ->withTimestamps()
            ->withoutGlobalScope(AlcanceDesguaceScope::class);
    }

    public function desguace(): BelongsTo
    {
        return $this->belongsTo(Desguace::class, 'id_desguace', 'id_desguace');
    }

    public function piezas(): HasMany
    {
        return $this->hasMany(Pieza::class, 'id_usuario', 'id');
    }

    public function registros(): HasMany
    {
        return $this->hasMany(RegistroSistema::class, 'id_usuario', 'id');
    }

    public function esAdministradorPlataforma(): bool
    {
        return $this->hasRole(RoleSeeder::PLATAFORMA);
    }

    public function esAdministradorDesguace(): bool
    {
        return $this->hasRole(RoleSeeder::ADMIN_DESGUACE);
    }

    // Gerente, operario o administrador de desguace: roles que dependen de una sede.
    public function tieneRolDeDesguace(): bool
    {
        return $this->hasAnyRole(RoleSeeder::ROLES_DESGUACE);
    }

    // Id de la sede autorizada, o null si no puede acceder a ninguna.
    public function desguaceAutorizadoId(): ?int
    {
        return Acceso::desguaceId($this);
    }

    // true si la sede esta entre las asignadas al usuario (tabla pivote).
    public function perteneceASede(int $idDesguace): bool
    {
        return DB::table('desguace_user')
            ->where('user_id', $this->getKey())
            ->where('id_desguace', $idDesguace)
            ->exists();
    }

    // Cuentas de una sede. No es un scope global: el login debe poder encontrar cualquier cuenta.
    public function scopeDelDesguace(Builder $consulta, int $idDesguace): void
    {
        // Pertenece a la sede si esta en la tabla pivote (la sede por defecto tambien se registra alli).
        $consulta->whereIn(
            $consulta->getModel()->qualifyColumn('id'),
            DB::table('desguace_user')->select('user_id')->where('id_desguace', $idDesguace)
        );
    }
}
