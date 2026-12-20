<?php

namespace App\Policies;

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;

final class EmpresaPolicy
{
    public function __construct(private readonly ContextoEmpresa $contexto) {}

    public function incorporar(User $usuario): bool
    {
        return $usuario->es_administrador && $usuario->hasVerifiedEmail();
    }

    public function view(User $usuario, Empresa $empresa): bool
    {
        return $this->contexto->membresia($usuario, $empresa->id) !== null;
    }

    public function auditar(User $usuario, Empresa $empresa): bool
    {
        return $this->administrar($usuario, $empresa);
    }

    public function administrar(User $usuario, Empresa $empresa): bool
    {
        return $this->contexto->membresia($usuario, $empresa->id)?->rol === 'administrador';
    }
}
