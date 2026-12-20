<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('empresas.{empresa}.usuarios.{usuario}', function (User $cuenta, string $empresa, string $usuario): bool {
    $membresia = app(ContextoEmpresa::class)->activa(request());

    return ctype_digit($empresa) && ctype_digit($usuario)
        && $membresia !== null && $membresia->empresa_id === (int) $empresa
        && $cuenta->id === (int) $usuario;
});
