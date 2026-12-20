<?php

use App\Core\Presentation\Console\CrearAdministrador;
use App\Core\Presentation\Console\EmpresaDemo;
use App\Core\Presentation\Http\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Inertia\EncryptHistoryMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withCommands([CrearAdministrador::class, EmpresaDemo::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['inertia.encrypt' => EncryptHistoryMiddleware::class]);
        $middleware->redirectUsersTo('/dashboard');
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'recovery_code', 'token']);
    })->create();
