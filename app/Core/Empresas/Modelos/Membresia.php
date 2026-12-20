<?php

namespace App\Core\Empresas\Modelos;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Membresia extends Model
{
    protected $table = 'membresias';

    protected $fillable = ['user_id', 'rol', 'revocada_en', 'cargo_id', 'preferencias_dashboard', 'roles_modulos'];

    protected function casts(): array
    {
        return ['revocada_en' => 'datetime', 'preferencias_dashboard' => 'array', 'roles_modulos' => 'array'];
    }

    public function scopeActiva(Builder $consulta): Builder
    {
        return $consulta->whereNull('revocada_en');
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
