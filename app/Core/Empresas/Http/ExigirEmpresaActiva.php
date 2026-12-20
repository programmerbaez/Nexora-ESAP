<?php

namespace App\Core\Empresas\Http;

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigirEmpresaActiva
{
    public function __construct(private readonly ContextoEmpresa $contexto) {}

    public function handle(Request $request, Closure $next): Response
    {
        $membresia = $this->contexto->activa($request);
        abort_unless($membresia && $membresia->empresa_id === (int) $request->route('empresa'), 404);
        $request->attributes->set('membresiaValidada', $membresia);
        $request->attributes->set('empresaValidada', $membresia->empresa);

        $respuesta = $next($request);
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }
}
