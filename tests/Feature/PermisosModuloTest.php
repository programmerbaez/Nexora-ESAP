<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('restringe roles operativos por módulo, empresa y departamento y audita su modificación', function () {
    $cuenta = function (): User {
        $usuario = User::create(['name' => 'Cuenta de prueba', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
        $usuario->markEmailAsVerified();

        return $usuario;
    };
    $admin = $cuenta();
    $lector = $cuenta();
    $empresa = Empresa::create([
        'nombre' => 'Prueba', 'razon_social' => 'Prueba', 'identificacion_tributaria' => Str::random(15),
        'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
        'configuracion_documental' => [],
    ]);
    $sede = $empresa->sedes()->create(['codigo' => 'S', 'nombre' => 'Sede', 'ciudad' => 'Ciudad']);
    $planta = $empresa->plantas()->create(['codigo' => 'P', 'nombre' => 'Planta', 'sede_id' => $sede->id]);
    $area = $empresa->departamentos()->create(['codigo' => 'A', 'nombre' => 'Área', 'planta_id' => $planta->id]);
    $otra = $empresa->departamentos()->create(['codigo' => 'B', 'nombre' => 'Otra', 'planta_id' => $planta->id]);
    $cargo = $empresa->cargos()->create(['codigo' => 'C', 'nombre' => 'Cargo', 'departamento_id' => $area->id]);
    $empresa->modulos()->create(['clave' => 'calidad']);
    $empresa->membresias()->create(['user_id' => $admin->id, 'rol' => 'administrador']);
    $vinculo = $empresa->membresias()->create(['user_id' => $lector->id, 'rol' => 'integrante', 'cargo_id' => $cargo->id]);
    $url = "/empresas/{$empresa->id}/membresias/{$vinculo->id}/permisos-modulo";
    $this->withoutVite();
    $this->actingAs($admin)->withSession([ContextoEmpresa::SESION => $empresa->id, 'auth.password_confirmed_at' => time()]);
    $this->patchJson($url, ['modulo' => 'produccion', 'rol' => 'operador'])->assertNotFound();
    $this->patchJson($url, ['modulo' => 'calidad', 'rol' => 'administrador'])->assertUnprocessable();
    $this->patch($url, ['modulo' => 'calidad', 'rol' => 'operador'])->assertRedirect()->assertSessionHasNoErrors();
    expect($lector->can('operarModulo', [$empresa, 'calidad', 'crear', $area->id]))->toBeTrue()
        ->and($lector->can('operarModulo', [$empresa, 'calidad', 'aprobar', $area->id]))->toBeFalse()
        ->and($lector->can('operarModulo', [$empresa, 'calidad', 'consultar', $otra->id]))->toBeFalse()
        ->and($lector->can('operarModulo', [$empresa, 'calidad', 'consultar']))->toBeFalse();
    $this->assertDatabaseHas('auditoria_eventos', ['empresa_id' => $empresa->id, 'entidad' => 'permiso-modulo']);
    $this->actingAs($lector)->withSession(['password_hash_web' => $lector->password]);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->loadDeferredProps(
        fn (AssertableInertia $datos) => $datos->where('contenido.modulos.0.titulo', 'Calidad'),
    ));
    $this->patchJson($url, ['modulo' => 'calidad', 'rol' => 'supervisor'])->assertForbidden();
    $this->actingAs($admin)->withSession(['password_hash_web' => $admin->password]);
    $this->patch($url, ['modulo' => 'calidad', 'rol' => 'ninguno'])->assertSessionHasNoErrors();
    expect($lector->can('operarModulo', [$empresa, 'calidad', 'consultar', $area->id]))->toBeFalse();
    $this->patch($url, ['modulo' => 'calidad', 'rol' => 'auditor'])->assertSessionHasNoErrors();
    $vinculo->update(['revocada_en' => now()]);
    expect($lector->can('operarModulo', [$empresa, 'calidad', 'auditar', $area->id]))->toBeFalse();
});
