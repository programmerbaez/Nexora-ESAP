<?php

namespace App\Core\Empresas\Modelos;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Membresia extends Model
{
    protected $table = 'membresias';

    protected $fillable = ['user_id', 'rol', 'revocada_en'];

    protected function casts(): array
    {
        return ['revocada_en' => 'datetime'];
    }

    public function scopeActiva(Builder $consulta): Builder
    {
        return $consulta->whereNull('revocada_en');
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
