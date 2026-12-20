<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Aplicacion\IncorporarEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Trabajo\ExportarOrganizacion;
use App\Models\User;
use Database\Seeders\OrganizacionAlimentariaSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function usuarioMultiempresa(bool $plataforma = false): User
{
    $usuario = new User;
    $usuario->forceFill([
        'name' => 'Cuenta ficticia',
        'email' => Str::uuid().'@nexora.test',
        'password' => Str::random(32),
        'email_verified_at' => now(),
        'es_administrador' => $plataforma,
    ])->save();

    return $usuario;
}

function datosMultiempresa(string $identificacion): array
{
    return [
        'empresa' => [
            'nombre' => "Empresa ficticia {$identificacion}", 'razon_social' => "Razón social ficticia {$identificacion}",
            'identificacion_tributaria' => $identificacion, 'pais' => 'CO', 'moneda' => 'COP',
            'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
        ],
        'sedes' => [['codigo' => 'SEDE', 'nombre' => "Sede {$identificacion}", 'ciudad' => 'Ciudad ficticia',
            'plantas' => [['codigo' => 'PLANTA', 'nombre' => 'Planta ficticia']]]],
        'departamentos' => [['codigo' => 'CAL', 'nombre' => 'Calidad ficticia', 'planta_codigo' => 'PLANTA']],
        'modulos' => ['administracion', 'calidad'],
        'documentos' => ['prefijo' => 'DOC', 'retencion_dias' => 365, 'carpetas' => ['Políticas ficticias']],
    ];
}

beforeEach(function () {
    $this->a = usuarioMultiempresa();
    $this->b = usuarioMultiempresa();
    $incorporar = app(IncorporarEmpresa::class);
    $this->empresaA = $incorporar->ejecutar(datosMultiempresa('FICTICIA-A'), $this->a);
    $this->empresaB = $incorporar->ejecutar(datosMultiempresa('FICTICIA-B'), $this->b);
    $this->withoutVite();
});

it('lista solo membresías activas y exige seleccionarlas antes de consultar datos empresariales', function () {
    $this->get('/empresas')->assertRedirect(route('login'));
    $this->actingAs($this->a)->get('/empresas')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('empresas/indice')->has('empresas', 1)->where('empresas.0.id', $this->empresaA->id));
    $this->get("/empresas/{$this->empresaA->id}")->assertNotFound();
    $this->post('/empresas/contexto', ['empresa_id' => $this->empresaB->id])->assertNotFound();
    $this->post('/empresas/contexto', ['empresa_id' => $this->empresaA->id])->assertRedirect("/empresas/{$this->empresaA->id}");
    $this->get("/empresas/{$this->empresaB->id}")->assertNotFound();
    $this->get("/empresas/{$this->empresaA->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('empresa.id', $this->empresaA->id)->where('catalogos.sedes.filas.0.nombre', 'Sede FICTICIA-A'));
});

it('permite cambiar de empresa y desconoce el contexto en cuanto se revoca la membresía', function () {
    $this->empresaB->membresias()->create(['user_id' => $this->a->id, 'rol' => 'integrante']);
    $this->actingAs($this->a)->withSession([ContextoEmpresa::SESION => $this->empresaA->id]);
    $this->post('/empresas/contexto', ['empresa_id' => $this->empresaB->id])->assertRedirect();
    $this->get("/empresas/{$this->empresaA->id}")->assertNotFound();
    $this->get("/empresas/{$this->empresaB->id}")->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('empresa.id', $this->empresaB->id)->where('administrar', false)->has('membresias', 0));
    $this->post("/empresas/{$this->empresaB->id}/catalogos/sedes", ['codigo' => 'X', 'nombre' => 'X', 'ciudad' => 'X'])->assertForbidden();
    $this->empresaB->membresias()->where('user_id', $this->a->id)->update(['revocada_en' => now()]);
    $this->get("/empresas/{$this->empresaB->id}")->assertNotFound()->assertSessionMissing(ContextoEmpresa::SESION);
});

it('rechaza referencias cruzadas tanto en el servidor como en las restricciones SQL', function () {
    $sedeAjena = $this->empresaB->sedes()->sole();
    $plantaAjena = $this->empresaB->plantas()->sole();
    $base = "/empresas/{$this->empresaA->id}/catalogos/plantas";
    $this->actingAs($this->a)->withSession([ContextoEmpresa::SESION => $this->empresaA->id]);
    $this->postJson($base, ['codigo' => 'NUEVA', 'nombre' => 'En otro contexto', 'sede_id' => $sedeAjena->id])->assertUnprocessable()->assertJsonValidationErrors('sede_id');
    $this->putJson("{$base}/{$plantaAjena->id}", ['codigo' => 'OTRA', 'nombre' => 'Otra', 'sede_id' => $sedeAjena->id])->assertNotFound();
    $this->postJson($base, ['codigo' => 'NUEVA', 'nombre' => 'Planta propia', 'sede_id' => $this->empresaA->sedes()->sole()->id])->assertRedirect();
    expect($this->empresaA->plantas()->count())->toBe(2);
    expect(fn () => DB::transaction(fn () => $this->empresaA->plantas()->create([
        'codigo' => 'CRUZADA', 'nombre' => 'Inválida', 'sede_id' => $sedeAjena->id,
    ])))->toThrow(QueryException::class);
});

it('incorpora la estructura en una operación y autoriza solo al administrador de plataforma', function () {
    $actor = usuarioMultiempresa(true);
    $datos = ['administrador' => strtoupper($this->b->email), ...datosMultiempresa('FICTICIA-C')];
    $this->actingAs($this->a)->get('/empresas/incorporar')->assertForbidden();
    $this->postJson('/empresas/incorporar', $datos)->assertForbidden();
    $this->actingAs($actor)->withSession(['password_hash_web' => $actor->password])->get('/empresas/incorporar')->assertOk();
    $incorrectos = $datos;
    $incorrectos['departamentos'][0]['planta_codigo'] = 'INEXISTENTE';
    $this->postJson('/empresas/incorporar', $incorrectos)->assertUnprocessable();
    $this->assertDatabaseCount('empresas', 2);
    $this->post('/empresas/incorporar', $datos)->assertRedirect(route('empresas.indice'));
    $empresa = Empresa::where('identificacion_tributaria', 'FICTICIAC')->sole();
    expect($empresa->departamentos()->sole()->planta->empresa_id)->toBe($empresa->id);
    expect($empresa->membresias()->sole()->user_id)->toBe($this->b->id);
    $this->get("/empresas/{$empresa->id}")->assertNotFound();
    $this->postJson('/empresas/incorporar', $datos)->assertUnprocessable();
});

it('impide modificar membresías ajenas o eliminar al último administrador', function () {
    $this->actingAs($this->a)->withSession([ContextoEmpresa::SESION => $this->empresaA->id]);
    $url = "/empresas/{$this->empresaA->id}/membresias";
    $this->deleteJson($url.'/'.$this->empresaB->membresias()->sole()->id)->assertNotFound();
    $this->deleteJson($url.'/'.$this->empresaA->membresias()->sole()->id)->assertUnprocessable();
    $this->postJson($url, ['correo' => $this->a->email, 'rol' => 'integrante'])->assertUnprocessable();
    $this->post($url, ['correo' => $this->b->email, 'rol' => 'integrante'])->assertRedirect();
    $vinculo = $this->empresaA->membresias()->where('user_id', $this->b->id)->sole();
    $this->delete($url.'/'.$vinculo->id)->assertRedirect();
    expect($vinculo->fresh()->revocada_en)->not->toBeNull();
});

it('mantiene los archivos privados y evita descargar o ejecutar exportaciones de otra empresa', function () {
    Storage::fake('local');
    Queue::fake();
    $this->actingAs($this->a)->withSession([ContextoEmpresa::SESION => $this->empresaA->id]);
    $logo = UploadedFile::fake()->createWithContent('marca.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aAzsAAAAASUVORK5CYII='));
    $this->post("/empresas/{$this->empresaA->id}/logo", ['logo' => $logo])->assertRedirect();
    $this->get("/empresas/{$this->empresaA->id}/logo")->assertOk();
    $this->get("/empresas/{$this->empresaB->id}/logo")->assertNotFound();

    $archivoAjeno = $this->empresaB->exportaciones()->create(['user_id' => $this->b->id]);
    app()->call([new ExportarOrganizacion($this->empresaA->id, $this->a->id, $archivoAjeno->id), 'handle']);
    expect($archivoAjeno->fresh()->estado)->toBe('pendiente');

    $this->post("/empresas/{$this->empresaA->id}/exportaciones")->assertRedirect();
    $archivo = $this->empresaA->exportaciones()->sole();
    Queue::assertPushed(ExportarOrganizacion::class, fn ($job) => $job->empresaId === $this->empresaA->id && $job->usuarioId === $this->a->id);
    app()->call([new ExportarOrganizacion($this->empresaA->id, $this->a->id, $archivo->id), 'handle']);
    $contenido = Storage::disk('local')->get("empresas/{$this->empresaA->id}/exportaciones/{$archivo->id}.csv");
    expect($contenido)->toContain('Sede FICTICIA-A')->not->toContain('Sede FICTICIA-B');
    $this->get("/empresas/{$this->empresaA->id}/exportaciones/{$archivo->id}")->assertDownload('organizacion.csv');
    $this->get("/empresas/{$this->empresaA->id}/exportaciones/{$archivoAjeno->id}")->assertNotFound();

    $this->actingAs($this->b)->withSession([ContextoEmpresa::SESION => $this->empresaB->id, 'password_hash_web' => $this->b->password]);
    $this->get("/empresas/{$this->empresaA->id}/logo")->assertNotFound();
    $this->get("/empresas/{$this->empresaA->id}/exportaciones/{$archivo->id}")->assertNotFound();
    $this->empresaB->membresias()->where('user_id', $this->b->id)->update(['revocada_en' => now()]);
    app()->call([new ExportarOrganizacion($this->empresaB->id, $this->b->id, $archivoAjeno->id), 'handle']);
    expect($archivoAjeno->fresh()->estado)->toBe('rechazada');
    Storage::disk('local')->assertMissing("empresas/{$this->empresaB->id}/exportaciones/{$archivoAjeno->id}.csv");
});

it('carga la demostración de forma separada e idempotente sin cuentas de prueba', function () {
    $usuarios = User::count();
    $this->seed(OrganizacionAlimentariaSeeder::class);
    $this->seed(OrganizacionAlimentariaSeeder::class);
    $demo = Empresa::where('identificacion_tributaria', 'DEMOALIMENTOS001')->sole();
    expect($demo->nombre)->toContain('Empresa ficticia');
    expect($demo->plantas()->count())->toBe(2);
    expect($demo->cargos()->count())->toBe(1);
    expect($demo->centrosCostos()->count())->toBe(1);
    expect($demo->membresias()->count())->toBe(0);
    expect(User::count())->toBe($usuarios);
});
