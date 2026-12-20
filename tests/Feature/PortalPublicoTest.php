<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('sirve el portal público con metadatos y contenido de la configuración', function () {
    config(['app.url' => 'https://nexora.test']);

    $this->withoutVite()->get('/')
        ->assertOk()
        ->assertSee('name="description"', escape: false)
        ->assertSee('rel="canonical" href="https://nexora.test/"', escape: false)
        ->assertSee('rel="preload" as="image"', escape: false)
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('inicio')
            ->where('autenticado', false)
            ->where('portal.hero.titulo', config('portal.hero.titulo'))
            ->where('portal.demostracion.aviso', 'Demostración · Datos ficticios')
            ->has('portal.secciones.modulos.elementos', 10)
            ->has('portal.secciones.industrias.elementos', 6));
});

it('sirve las páginas informativas sin autenticación', function (string $ruta, string $clave) {
    $this->withoutVite()->get($ruta)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('informacion')->where('pagina', $clave));
})->with([
    ['/soluciones', 'soluciones'],
    ['/modulos', 'modulos'],
    ['/industrias', 'industrias'],
    ['/acerca-de', 'acerca'],
    ['/documentacion', 'documentacion'],
    ['/privacidad', 'privacidad'],
    ['/terminos-de-uso', 'terminos'],
]);

it('informa del estado del inicio de sesión y protege el dashboard para visitantes', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->withoutVite()->get(route('login'))
        ->assertOk()
        ->assertSee('noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('informacion')
            ->where('pagina', 'acceso')
            ->where('portal.paginas.acceso.pendiente', true));
});

it('mantiene el portal como inicio y permite abrir el dashboard desde una sesión autenticada', function () {
    $this->actingAs(new GenericUser(['id' => 1]))->withoutVite();

    $this->get('/')->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('inicio')->where('autenticado', true));
    $this->get('/dashboard')->assertOk()
        ->assertSee('noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('dashboard')->where('autenticado', true));
});
