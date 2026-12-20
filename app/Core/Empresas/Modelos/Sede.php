<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Sede extends Model
{
    protected $table = 'sedes';

    protected $fillable = ['codigo', 'nombre', 'ciudad', 'direccion'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function plantas(): HasMany
    {
        return $this->hasMany(Planta::class);
    }
}
