<?php

namespace App\Core\Empresas\Aplicacion;

use App\Core\Empresas\Modelos\Membresia;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AlcanceOrganizacion
{
    public function __construct(public readonly Membresia $membresia)
    {
        $this->membresia->loadMissing('cargo.departamento.planta');
    }

    public function administrador(): bool
    {
        return $this->membresia->rol === 'administrador';
    }

    public function departamentoId(): ?int
    {
        return $this->membresia->cargo?->departamento_id;
    }

    public function firmaExportacion(): string
    {
        if ($this->administrador()) {
            return 'empresa';
        }
        $departamento = $this->membresia->cargo?->departamento;

        return implode(':', ['departamento', $departamento?->id, $departamento?->planta_id, $departamento?->planta?->sede_id]);
    }

    public function consulta(string $relacion, ?int $sedeId = null): HasMany
    {
        $empresa = $this->membresia->empresa;
        $departamento = $this->membresia->cargo?->departamento;
        $consulta = $empresa->{$relacion}();

        if (! $this->administrador()) {
            match ($relacion) {
                'sedes' => $consulta->whereKey($departamento?->planta?->sede_id),
                'plantas' => $consulta->whereKey($departamento?->planta_id),
                'departamentos' => $consulta->whereKey($departamento?->id),
                'centrosCostos', 'cargos' => $departamento
                    ? $consulta->where('departamento_id', $departamento->id)
                    : $consulta->whereRaw('1 = 0'),
            };
        }

        if ($sedeId !== null) {
            $plantas = $empresa->plantas()->where('sede_id', $sedeId)->select('id');
            match ($relacion) {
                'sedes' => $consulta->whereKey($sedeId),
                'plantas' => $consulta->where('sede_id', $sedeId),
                'departamentos' => $consulta->whereIn('planta_id', $plantas),
                'centrosCostos', 'cargos' => $consulta->whereIn('departamento_id', $empresa->departamentos()->whereIn('planta_id', $plantas)->select('id')),
            };
        }

        return $consulta;
    }
}
