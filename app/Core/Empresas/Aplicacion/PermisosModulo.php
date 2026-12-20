<?php

namespace App\Core\Empresas\Aplicacion;

use App\Core\Empresas\Modelos\Membresia;

final class PermisosModulo
{
    public const ROLES = [
        'lector' => ['consultar'],
        'operador' => ['consultar', 'crear', 'editar'],
        'supervisor' => ['consultar', 'crear', 'editar', 'aprobar', 'exportar'],
        'auditor' => ['consultar', 'auditar', 'exportar'],
    ];

    public function __construct(private readonly Membresia $membresia) {}

    public function rol(string $modulo): ?string
    {
        if ($this->membresia->revocada_en !== null || ! array_key_exists($modulo, config('empresas.modulos'))
            || ! $this->membresia->empresa->modulos()->where('clave', $modulo)->exists()) {
            return null;
        }
        if ($this->membresia->rol === 'administrador') {
            return 'administrador';
        }

        $rol = ($this->membresia->roles_modulos ?? [])[$modulo] ?? null;

        return is_string($rol) && isset(self::ROLES[$rol]) ? $rol : null;
    }

    public function permite(string $modulo, string $accion, ?int $departamento = null): bool
    {
        $rol = $this->rol($modulo);
        if (! in_array($accion, ['consultar', 'crear', 'editar', 'aprobar', 'auditar', 'exportar'], true)) {
            return false;
        }
        if ($rol === 'administrador') {
            return $departamento === null || $this->membresia->empresa->departamentos()->whereKey($departamento)->exists();
        }
        $propio = $this->membresia->cargo?->departamento_id;

        return $rol !== null && $propio !== null && $departamento === $propio
            && in_array($accion, self::ROLES[$rol], true);
    }
}
