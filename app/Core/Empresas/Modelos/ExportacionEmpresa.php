<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ExportacionEmpresa extends Model
{
    use HasUuids;

    protected $table = 'exportaciones_empresa';

    protected $fillable = ['user_id', 'estado', 'alcance_datos'];
}
