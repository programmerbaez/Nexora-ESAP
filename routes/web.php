<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'inicio')->name('inicio');

Route::get('/desarrollo/componentes', function () {
    abort_unless(app()->environment('local'), 404);

    return Inertia::render('componentes');
})->name('desarrollo.componentes');

Route::get('/up', fn () => response()->json(['estado' => 'operativo']))
    ->withoutMiddleware('web')
    ->name('salud');
