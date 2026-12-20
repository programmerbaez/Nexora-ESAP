<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Aplicacion\IncorporarEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Trabajo\ExportarOrganizacion;
use App\Models\User;
use Database\Seeders\DashboardDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function cuentaTablero(): User
{
    $usuario = User::create(['name' => 'Persona de prueba', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $usuario->markEmailAsVerified();

    return $usuario;
}

function empresaTablero(User $administrador): Empresa
{
    return app(IncorporarEmpresa::class)->ejecutar([
        'empresa' => [
            'nombre' => 'Empresa de prueba', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::upper(Str::random(20)),
            'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
        ],
        'sedes' => [[
            'codigo' => 'NORTE', 'nombre' => 'Sede Norte', 'ciudad' => 'Ciudad ficticia',
            'plantas' => [['codigo' => 'N-PLANTA', 'nombre' => 'Planta Norte']],
        ], [
            'codigo' => 'SUR', 'nombre' => 'Sede Sur restringida', 'ciudad' => 'Otra ciudad ficticia',
            'plantas' => [['codigo' => 'S-PLANTA', 'nombre' => 'Planta Sur restringida']],
        ]],
        'departamentos' => [
            ['codigo' => 'N-CALIDAD', 'nombre' => 'Calidad Norte', 'planta_codigo' => 'N-PLANTA'],
            ['codigo' => 'S-PROCESOS', 'nombre' => 'Procesos Sur restringido', 'planta_codigo' => 'S-PLANTA'],
        ],
        'modulos' => ['administracion', 'calidad'],
        'documentos' => ['prefijo' => 'DOC', 'retencion_dias' => 365, 'carpetas' => ['Registros']],
    ], $administrador);
}

beforeEach(function () {
    $this->administrador = cuentaTablero();
    $this->usuario = cuentaTablero();
    $this->empresa = empresaTablero($this->administrador);
    $this->alternativa = empresaTablero(cuentaTablero());
    $this->norte = $this->empresa->departamentos()->where('codigo', 'N-CALIDAD')->sole();
    $this->sur = $this->empresa->departamentos()->where('codigo', 'S-PROCESOS')->sole();
    $this->cargo = $this->empresa->cargos()->create(['codigo' => 'INS', 'nombre' => 'Inspector', 'departamento_id' => $this->norte->id]);
    $this->membresia = $this->empresa->membresias()->create(['user_id' => $this->usuario->id, 'rol' => 'integrante', 'cargo_id' => $this->cargo->id]);
    $this->withoutVite();
});

it('protege el dashboard privado y resuelve solo empresas y sedes autorizadas', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->actingAs($this->usuario)->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->has('empresas', 1)->where('empresaActiva', null)->missing('widgets.indicadores'));
    $this->postJson('/dashboard/contexto', ['empresa_id' => $this->alternativa->id])->assertNotFound();
    $this->postJson('/dashboard/contexto', ['empresa_id' => $this->empresa->id, 'sede_id' => $this->sur->planta->sede_id])->assertNotFound();
    $this->post('/dashboard/contexto', ['empresa_id' => $this->empresa->id, 'sede_id' => $this->norte->planta->sede_id])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('empresaActiva.id', $this->empresa->id)->where('sedeActiva', $this->norte->planta->sede_id)
        ->has('sedes', 1)->where('cargo', 'Inspector')->where('departamento', 'Calidad Norte'));
});

it('aplica la autorización de cargo antes de diferir datos y cuenta la organización visible', function () {
    $this->actingAs($this->usuario)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->has('widgets.tareas')->missing('widgets.aprobaciones')->missing('contenido')
        ->loadDeferredProps(fn (AssertableInertia $diferido) => $diferido
            ->where('contenido.indicadores.0.valor', 1)->where('contenido.indicadores.1.valor', 1)
            ->where('contenido.indicadores.2.valor', 1)->missing('contenido.aprobaciones')));
    $this->cargo->update(['dashboard_aprueba' => true]);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('widgets.aprobaciones'));
    $this->membresia->update(['cargo_id' => null]);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->missing('widgets.tareas')->missing('widgets.aprobaciones')->has('sedes', 0));
});

it('protege la búsqueda y los catálogos contra consultas a departamentos restringidos', function () {
    $this->actingAs($this->usuario)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $url = '/dashboard/buscar?empresa_id='.$this->empresa->id.'&q=';
    $this->getJson($url.'Calidad')->assertOk()->assertJsonCount(1)->assertJsonPath('0.titulo', 'Calidad Norte');
    $this->getJson($url.'restringid')->assertOk()->assertExactJson([]);
    $this->getJson('/dashboard/buscar?empresa_id='.$this->alternativa->id.'&q=Calidad')->assertNotFound();
    $this->get('/empresas/'.$this->empresa->id)->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->has('catalogos.departamentos.filas', 1)->where('catalogos.departamentos.filas.0.nombre', 'Calidad Norte')
        ->has('catalogos.plantas.filas', 1));
});

it('guarda el orden y la visibilidad por membresía y rechaza escrituras para otro contexto', function () {
    $datos = ['empresa_id' => $this->empresa->id, 'orden' => ['actividad', 'indicadores'], 'ocultos' => ['calendario']];
    $this->alternativa->membresias()->create(['user_id' => $this->usuario->id, 'rol' => 'integrante']);
    $this->actingAs($this->usuario)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->patchJson('/dashboard/preferencias', [...$datos, 'orden' => ['favorito' => 'actividad']])->assertUnprocessable();
    $this->patchJson('/dashboard/preferencias', [...$datos, 'ocultos' => ['aprobaciones']])->assertUnprocessable();
    $this->patch('/dashboard/preferencias', $datos)->assertRedirect('/dashboard');
    expect($this->membresia->fresh()->preferencias_dashboard)->toBe(['orden' => $datos['orden'], 'ocultos' => $datos['ocultos']]);
    $this->post('/dashboard/contexto', ['empresa_id' => $this->alternativa->id])->assertRedirect();
    $this->patchJson('/dashboard/preferencias', $datos)->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('preferencias', null));
});

it('delimita los datos ficticios por departamento y permite seeders sin duplicar ni crear usuarios', function () {
    $usuarios = User::count();
    $this->seed(DashboardDemoSeeder::class);
    $this->seed(DashboardDemoSeeder::class);
    $demo = Empresa::where('identificacion_tributaria', 'DEMOALIMENTOS001')->sole();
    $cargo = $demo->cargos()->sole();
    $demo->membresias()->create(['user_id' => $this->usuario->id, 'rol' => 'integrante', 'cargo_id' => $cargo->id]);
    $this->actingAs($this->usuario)->withSession([ContextoEmpresa::SESION => $demo->id]);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('empresaActiva.es_demostracion', true)
        ->loadDeferredProps(fn (AssertableInertia $diferido) => $diferido->has('contenido.calendario', 1)
            ->where('contenido.calendario.0.titulo', 'Revisión de calidad')->where('contenido.calendario.0.ficticio', true)
            ->missing('contenido.aprobaciones')->has('contenido.alertas', 0)));
    expect(User::count())->toBe($usuarios);
    $this->assertDatabaseCount('eventos_dashboard_demo', 10);
});

it('rechaza cargos de otra empresa y bloquea CSV de un departamento anterior tras cambiar la asignación', function () {
    Storage::fake('local');
    $departamentoAjeno = $this->alternativa->departamentos()->firstOrFail();
    $cargoAjeno = $this->alternativa->cargos()->create(['codigo' => 'EXT', 'nombre' => 'Cargo ajeno', 'departamento_id' => $departamentoAjeno->id]);
    expect(fn () => DB::transaction(fn () => $this->membresia->update(['cargo_id' => $cargoAjeno->id])))->toThrow(QueryException::class);
    $exportacion = $this->empresa->exportaciones()->create(['user_id' => $this->usuario->id]);
    app()->call([new ExportarOrganizacion($this->empresa->id, $this->usuario->id, $exportacion->id), 'handle']);
    $archivo = Storage::disk('local')->get("empresas/{$this->empresa->id}/exportaciones/{$exportacion->id}.csv");
    expect($archivo)->toContain('Calidad Norte')->not->toContain('Procesos Sur restringido');
    $ruta = "/empresas/{$this->empresa->id}/exportaciones/{$exportacion->id}";
    $this->actingAs($this->usuario)->withSession([ContextoEmpresa::SESION => $this->empresa->id])->get($ruta)->assertDownload();
    $cargoSur = $this->empresa->cargos()->create(['codigo' => 'SUR', 'nombre' => 'Operador sur', 'departamento_id' => $this->sur->id]);
    $this->membresia->update(['cargo_id' => $cargoSur->id]);
    $this->get($ruta)->assertNotFound();
});
