<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ModuloEmpresa extends Model
{
    public $timestamps = false;

    protected $table = 'modulos_empresa';

    protected $fillable = ['clave'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
