<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Planta extends Model
{
    protected $table = 'plantas';

    protected $fillable = ['codigo', 'nombre', 'sede_id'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function departamentos(): HasMany
    {
        return $this->hasMany(Departamento::class);
    }
}
