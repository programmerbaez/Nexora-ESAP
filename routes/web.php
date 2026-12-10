<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'inicio')->name('inicio');

Route::get('/up', fn () => response()->json(['estado' => 'operativo']))
    ->withoutMiddleware('web')
    ->name('salud');
