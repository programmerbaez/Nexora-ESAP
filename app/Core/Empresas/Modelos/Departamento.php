<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Departamento extends Model
{
    protected $table = 'departamentos';

    protected $fillable = ['codigo', 'nombre', 'planta_id'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function planta(): BelongsTo
    {
        return $this->belongsTo(Planta::class);
    }

    public function cargos(): HasMany
    {
        return $this->hasMany(Cargo::class);
    }

    public function centrosCostos(): HasMany
    {
        return $this->hasMany(CentroCosto::class);
    }
}
