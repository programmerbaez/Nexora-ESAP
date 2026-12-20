<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('permite consultar la demostración en desarrollo local', function () {
    $this->app->instance('env', 'local');

    $this->withoutVite()->get(route('desarrollo.componentes'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('componentes')->where('demostracion', true));
});

it('oculta la demostración y su acceso en otros entornos', function (string $entorno) {
    $this->app->instance('env', $entorno);

    $this->withoutVite()->get(route('desarrollo.componentes'))->assertNotFound();
    $this->get(route('inicio'))->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('inicio')->where('demostracion', false));
})->with(['production', 'staging', 'testing']);
