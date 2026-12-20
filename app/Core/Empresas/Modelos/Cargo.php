<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Cargo extends Model
{
    protected $table = 'cargos';

    protected $fillable = ['codigo', 'nombre', 'departamento_id', 'dashboard_aprueba'];

    protected function casts(): array
    {
        return ['dashboard_aprueba' => 'boolean'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }
}
