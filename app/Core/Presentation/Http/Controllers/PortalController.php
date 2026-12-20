<?php

namespace App\Core\Presentation\Http\Controllers;

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PortalController
{
    public function __invoke(Request $request, string $pagina): Response
    {
        $portal = config('portal');
        $contenido = $portal['paginas'][$pagina];
        $imagen = $portal['hero']['imagen'];
        $base = rtrim(config('app.url'), '/');
        $metadatos = [
            'titulo' => $contenido['seo'] ?? $contenido['titulo'],
            'descripcion' => $contenido['descripcion'],
            'url' => $base.$contenido['ruta'],
            'imagen' => $base.$imagen['ruta'],
            'noindex' => $contenido['noindex'] ?? false,
        ];

        return Inertia::render(match ($pagina) {
            'inicio' => 'inicio',
            'dashboard' => 'dashboard',
            default => 'informacion',
        }, [
            'portal' => $portal,
            'pagina' => $pagina,
            'metadatos' => $metadatos,
            'autenticado' => $request->user() !== null,
            'empresaActiva' => $pagina === 'dashboard'
                ? app(ContextoEmpresa::class)->activa($request)?->empresa?->only('id', 'nombre')
                : null,
        ])->withViewData('portalSeo', [
            ...$metadatos,
            'titulo' => $metadatos['titulo'].' · '.$portal['nombre'],
            'precarga' => $pagina === 'inicio' ? $imagen : null,
        ]);
    }
}
