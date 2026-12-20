<?php

namespace App\Providers;

use App\Core\Empresas\Modelos\Empresa;
use App\Modules\Documentos\Aplicacion\AlmacenDocumental;
use App\Modules\Documentos\Aplicacion\AnalizadorDocumental;
use App\Modules\Documentos\Infraestructura\AlmacenEnrutado;
use App\Modules\Documentos\Infraestructura\AnalizadorClamav;
use App\Policies\EmpresaPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AlmacenDocumental::class, AlmacenEnrutado::class);
        $this->app->bind(AnalizadorDocumental::class, AnalizadorClamav::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Empresa::class, EmpresaPolicy::class);

        foreach (['auditoria-consulta' => 60, 'auditoria-exportar' => 6, 'auditoria-integridad' => 4] as $nombre => $maximo) {
            RateLimiter::for($nombre, fn (Request $request) => Limit::perMinute($maximo)
                ->by(($request->user()?->id ?? $request->ip()).':'.$request->route('empresa')));
        }
    }
}
