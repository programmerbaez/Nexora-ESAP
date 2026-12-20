<?php

use App\Core\Presentation\Http\Controllers\CuentaController;
use App\Core\Presentation\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

foreach (collect(config('portal.paginas'))->except('acceso') as $pagina => $contenido) {
    $ruta = Route::get($contenido['ruta'], PortalController::class)->defaults('pagina', $pagina);

    match ($pagina) {
        'inicio' => $ruta->name('inicio'),
        'dashboard' => $ruta->middleware(['auth', 'auth.session', 'verified', 'inertia.encrypt'])->name('dashboard'),
        default => $ruta->name('portal.'.$pagina),
    };
}

Route::middleware(['auth', 'auth.session', 'verified', 'inertia.encrypt'])->prefix('cuenta')->group(function () {
    Route::get('/', [CuentaController::class, 'perfil'])->name('cuenta.perfil');
    Route::patch('/', [CuentaController::class, 'actualizar'])->name('cuenta.actualizar');
    Route::patch('/tema', [CuentaController::class, 'tema'])->name('cuenta.tema');
    Route::get('/foto', [CuentaController::class, 'foto'])->name('cuenta.foto');
    Route::post('/foto', [CuentaController::class, 'guardarFoto'])->name('cuenta.guardar-foto');
    Route::delete('/foto', [CuentaController::class, 'quitarFoto'])->name('cuenta.quitar-foto');
    Route::middleware('password.confirm')->group(function () {
        Route::get('/seguridad', [CuentaController::class, 'seguridad'])->name('cuenta.seguridad');
        Route::delete('/sesiones/{clave}', [CuentaController::class, 'revocar'])->where('clave', '[a-f0-9]{64}')->name('cuenta.revocar');
        Route::post('/invitaciones', [CuentaController::class, 'invitar'])->middleware('throttle:10,1')->name('cuenta.invitar');
    });
});

Route::get('/desarrollo/componentes', function () {
    abort_unless(app()->environment('local'), 404);

    return Inertia::render('componentes');
})->name('desarrollo.componentes');

Route::get('/up', fn () => response()->json(['estado' => 'operativo']))
    ->withoutMiddleware('web')
    ->name('salud');
