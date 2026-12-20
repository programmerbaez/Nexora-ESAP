<?php

use App\Core\Presentation\Console\CrearAdministrador;
use App\Core\Presentation\Console\EmpresaDemo;
use App\Core\Presentation\Http\HandleInertiaRequests;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Inertia\EncryptHistoryMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth', 'auth.session', 'verified', 'throttle:60,1']])
    ->withCommands([CrearAdministrador::class, EmpresaDemo::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['inertia.encrypt' => EncryptHistoryMiddleware::class]);
        $middleware->redirectUsersTo('/dashboard');
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ErrorAlmacen $error) {
            return $error->motivo === 'conflicto'
                ? response('El contenido almacenado presenta un conflicto de integridad.', 409)
                : response('El almacenamiento documental no está disponible.', 503, $error->espera > 0 ? ['Retry-After' => $error->espera] : []);
        });
        $exceptions->dontFlash(['code', 'recovery_code', 'token', 'clave', 'secreto']);
    })->create();
