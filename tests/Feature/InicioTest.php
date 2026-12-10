<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('sirve la portada de Nexora con el idioma de Colombia', function () {
    $this->withoutVite()
        ->get(route('inicio'))
        ->assertOk()
        ->assertSee('lang="es-CO"', escape: false)
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('inicio'));

    expect(app()->getLocale())->toBe('es');
});

it('aplica las migraciones de infraestructura en SQLite', function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(Schema::hasTable('sessions'))->toBeTrue();
    expect(Schema::hasTable('cache'))->toBeTrue();
    expect(Schema::hasTable('jobs'))->toBeTrue();
});

it('informa la salud del proceso sin iniciar una sesión', function () {
    $this->getJson(route('salud'))
        ->assertOk()
        ->assertCookieMissing(config('session.cookie'))
        ->assertExactJson(['estado' => 'operativo']);
});

it('presenta las páginas inexistentes en español', function () {
    $this->get('/ruta-inexistente')
        ->assertNotFound()
        ->assertSee('Página no encontrada');
});
