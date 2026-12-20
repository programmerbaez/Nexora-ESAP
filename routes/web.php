<?php

use App\Core\Presentation\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

foreach (config('portal.paginas') as $pagina => $contenido) {
    $ruta = Route::get($contenido['ruta'], PortalController::class)->defaults('pagina', $pagina);

    match ($pagina) {
        'inicio' => $ruta->name('inicio'),
        'acceso' => $ruta->name('login'),
        'dashboard' => $ruta->middleware('auth')->name('dashboard'),
        default => $ruta->name('portal.'.$pagina),
    };
}

Route::get('/desarrollo/componentes', function () {
    abort_unless(app()->environment('local'), 404);

    return Inertia::render('componentes');
})->name('desarrollo.componentes');

Route::get('/up', fn () => response()->json(['estado' => 'operativo']))
    ->withoutMiddleware('web')
    ->name('salud');
