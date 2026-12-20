<?php

namespace App\Core\Empresas\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Empresa extends Model
{
    protected $table = 'empresas';

    protected $fillable = [
        'nombre', 'razon_social', 'identificacion_tributaria', 'pais', 'moneda',
        'zona_horaria', 'idioma', 'correo_institucional', 'configuracion_documental',
    ];

    protected function casts(): array
    {
        return ['configuracion_documental' => 'array', 'es_demostracion' => 'boolean'];
    }

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class);
    }

    public function modulos(): HasMany
    {
        return $this->hasMany(ModuloEmpresa::class);
    }

    public function sedes(): HasMany
    {
        return $this->hasMany(Sede::class);
    }

    public function plantas(): HasMany
    {
        return $this->hasMany(Planta::class);
    }

    public function departamentos(): HasMany
    {
        return $this->hasMany(Departamento::class);
    }

    public function centrosCostos(): HasMany
    {
        return $this->hasMany(CentroCosto::class);
    }

    public function cargos(): HasMany
    {
        return $this->hasMany(Cargo::class);
    }

    public function exportaciones(): HasMany
    {
        return $this->hasMany(ExportacionEmpresa::class);
    }
}
