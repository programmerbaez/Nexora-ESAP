<?php

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Auditoria\ResultadoAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Core\Empresas\Trabajo\ExportarOrganizacion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function crearEmpresaAuditada(string $nombre): Empresa
{
    return Empresa::create([
        'nombre' => $nombre, 'razon_social' => $nombre, 'identificacion_tributaria' => Str::upper(Str::random(15)),
        'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
        'configuracion_documental' => ['prefijo' => 'DOC', 'retencion_dias' => 365, 'carpetas' => ['Registros']],
    ]);
}

function crearActorAuditoria(): User
{
    $usuario = User::create(['name' => 'Cuenta ficticia', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $usuario->markEmailAsVerified();

    return $usuario;
}

beforeEach(function () {
    $this->empresa = crearEmpresaAuditada('Empresa auditada');
    $this->otra = crearEmpresaAuditada('Otra empresa');
    $this->administrador = crearActorAuditoria();
    $this->empresa->membresias()->create(['user_id' => $this->administrador->id, 'rol' => 'administrador']);
    $this->sede = $this->empresa->sedes()->create(['codigo' => 'NORTE', 'nombre' => 'Sede ficticia', 'ciudad' => 'Ciudad de ejemplo']);
    $this->planta = $this->empresa->plantas()->create(['codigo' => 'PLANTA', 'nombre' => 'Planta ficticia', 'sede_id' => $this->sede->id]);
    $this->departamento = $this->empresa->departamentos()->create(['codigo' => 'CALIDAD', 'nombre' => 'Calidad ficticia', 'planta_id' => $this->planta->id]);
    $this->registro = app(RegistroAuditoria::class);
    $this->contexto = new ContextoAuditoria($this->empresa->id, $this->administrador->id, $this->sede->id, $this->departamento->id, (string) Str::uuid(), 'consola');
    $this->url = "/empresas/{$this->empresa->id}/auditoria";
    $this->withoutVite();
});

it('minimiza secretos y contexto arbitrario y protege las filas contra cambios o reemplazos', function () {
    $secreto = Str::random(48);
    $this->registro->registrar($this->contexto, 'organizacion', AccionAuditoria::CambioPermisos, 'membresia', 8,
        'asignacion', ['rol' => 'integrante', 'password' => $secreto],
        ['rol' => 'administrador', 'cargo_id' => ['token' => $secreto], 'token' => $secreto, 'correo' => 'ficticio@nexora.test']);
    $fila = $this->registro->eventos($this->empresa->id)->sole();
    expect($fila->datos)->not->toContain($secreto, 'ficticio@nexora.test', 'password', 'token');
    expect(json_decode($fila->datos, true))->toBe([
        'antes' => ['rol' => 'integrante'], 'despues' => ['rol' => 'administrador'], 'contexto' => ['origen' => 'consola'],
    ]);
    expect($fila->correlacion)->toBe($this->contexto->correlacion);
    expect($fila->departamento_id)->toBe($this->departamento->id);
    expect($this->registro->verificar($this->empresa->id))->toBeTrue();
    expect(fn () => DB::transaction(fn () => $this->registro->eventos($this->empresa->id)->update(['motivo' => 'correccion'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $this->registro->eventos($this->empresa->id)->delete()))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('auditoria_eventos')->upsert(
        [[...(array) $fila, 'motivo' => 'correccion']], ['empresa_id', 'secuencia'], ['motivo'],
    )))->toThrow(QueryException::class);
});

it('detecta y comunica manipulaciones y pérdidas del final de la cadena', function () {
    $this->registro->registrar($this->contexto, 'calidad', AccionAuditoria::Aprobacion, 'solicitud', 17, 'aprobacion');
    $this->registro->registrar($this->contexto, 'calidad', AccionAuditoria::Restauracion, 'solicitud', 17, 'restauracion');
    DB::table('auditoria_cabeceras')->where('empresa_id', $this->empresa->id)->update(['secuencia' => 1]);
    expect($this->registro->verificar($this->empresa->id))->toBeFalse();
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id])
        ->getJson($this->url.'/integridad')->assertStatus(409)->assertJsonPath('integra', false);
    $this->artisan('nexora:auditoria', ['empresa' => (string) $this->empresa->id])->assertFailed();
});

it('revierte un cambio crítico cuando no puede firmar su evento', function () {
    config(['auditoria.clave' => 'demasiado-corta']);
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->postJson("/empresas/{$this->empresa->id}/catalogos/sedes", [
        'codigo' => 'FALLA', 'nombre' => 'Registro que debe revertirse', 'ciudad' => 'Ciudad ficticia',
    ])->assertServerError();
    $this->assertDatabaseMissing('sedes', ['empresa_id' => $this->empresa->id, 'codigo' => 'FALLA']);
    $this->assertDatabaseCount('auditoria_eventos', 0);
    $this->assertDatabaseCount('auditoria_cabeceras', 0);
});

it('mantiene la historia por identificador tras el movimiento y el cambio de nombre', function () {
    $destino = $this->empresa->sedes()->create(['codigo' => 'SUR', 'nombre' => 'Otra sede ficticia', 'ciudad' => 'Ciudad de ejemplo']);
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->put("/empresas/{$this->empresa->id}/catalogos/plantas/{$this->planta->id}", [
        'codigo' => 'RENOMBRADA', 'nombre' => 'Planta renombrada', 'sede_id' => $this->sede->id,
    ])->assertRedirect();
    $this->put("/empresas/{$this->empresa->id}/catalogos/plantas/{$this->planta->id}", [
        'codigo' => 'MOVIDA', 'nombre' => 'Planta trasladada', 'sede_id' => $destino->id,
    ])->assertRedirect();
    $parametros = http_build_query(['entidad' => 'planta', 'recurso_id' => $this->planta->id, 'usuario_id' => $this->administrador->id]);
    $this->get($this->url.'?'.$parametros)->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('auditoria/index')->has('eventos.data', 2)
        ->where('eventos.data.0.accion', 'movimiento')->where('eventos.data.1.accion', 'modificacion')
        ->where('eventos.data.0.datos.antes.sede_id', $this->sede->id)
        ->where('eventos.data.0.datos.despues.sede_id', $destino->id));
});

it('delimita el reporte, el CSV y la retención y registra denegaciones dentro de la empresa', function () {
    $integrante = crearActorAuditoria();
    $this->empresa->membresias()->create(['user_id' => $integrante->id, 'rol' => 'integrante']);
    $contextoAjeno = new ContextoAuditoria($this->otra->id, null, null, null, (string) Str::uuid(), 'consola');
    $this->registro->registrar($contextoAjeno, 'otro-modulo', AccionAuditoria::Eliminacion, 'recurso', 999, 'eliminacion');
    $this->registro->registrar($this->contexto, 'organizacion', AccionAuditoria::Creacion, 'departamento', $this->departamento->id);
    $this->actingAs($integrante)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->get($this->url)->assertForbidden();
    $this->get($this->url.'/exportar')->assertForbidden();
    $this->patchJson($this->url.'/retencion', ['dias' => 30])->assertForbidden();
    expect($this->registro->eventos($this->empresa->id)->where('resultado', ResultadoAuditoria::Denegado->value)->count())->toBe(3);
    $this->actingAs($this->administrador)->withSession(['password_hash_web' => $this->administrador->password]);
    $this->get("/empresas/{$this->otra->id}/auditoria")->assertNotFound();
    $this->get($this->url.'?departamento_id='.$this->departamento->id.'&accion=creacion')
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('eventos.data', 1));
    $csv = $this->get($this->url.'/exportar')->assertDownload('auditoria-empresa.csv')->streamedContent();
    expect($csv)->toContain('organizacion')->not->toContain('otro-modulo');
    $this->patch($this->url.'/retencion', ['dias' => 92])->assertRedirect();
    expect($this->registro->dias($this->empresa->id))->toBe(92);
    expect($this->registro->dias($this->otra->id))->toBe((int) config('auditoria.retencion_dias'));
});

it('retira únicamente el prefijo vencido y conserva un punto de control verificable', function () {
    config(['auditoria.retencion_dias' => 30]);
    $this->travel(-45)->days();
    $this->registro->registrar($this->contexto, 'calidad', AccionAuditoria::Eliminacion, 'evidencia', 18, 'eliminacion');
    $this->travelBack();
    $this->registro->registrar($this->contexto, 'calidad', AccionAuditoria::Creacion, 'evidencia', 19);
    expect($this->registro->aplicarRetencion($this->empresa->id))->toBe(1);
    expect($this->registro->eventos($this->empresa->id)->orderBy('secuencia')->pluck('secuencia')->all())->toBe([2, 3]);
    expect($this->registro->aplicarRetencion($this->empresa->id))->toBe(0);
    expect($this->registro->verificar($this->empresa->id))->toBeTrue();
    expect(fn () => DB::transaction(fn () => DB::table('auditoria_cortes')->where('empresa_id', $this->empresa->id)->delete()))
        ->toThrow(QueryException::class);
});

it('correlaciona la exportación solicitada con su ejecución en cola y audita la descarga', function () {
    Queue::fake();
    Storage::fake('local');
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $ruta = "/empresas/{$this->empresa->id}/exportaciones";
    $this->post($ruta)->assertRedirect();
    $trabajo = Queue::pushed(ExportarOrganizacion::class)->sole();
    app()->call([$trabajo, 'handle']);
    $this->get($ruta.'/'.$trabajo->exportacionId)->assertDownload();
    $eventos = $this->registro->eventos($this->empresa->id)->where('entidad', 'exportacion')->orderBy('secuencia')->get();
    expect($eventos->pluck('motivo')->all())->toBe(['solicitud', 'procesamiento', 'consulta']);
    expect($eventos[0]->correlacion)->toBe($eventos[1]->correlacion);
    expect($eventos[2]->accion)->toBe('descarga');
});

it('detecta una edición de un evento aunque se retire su protección SQL', function () {
    $this->registro->registrar($this->contexto, 'organizacion', AccionAuditoria::Modificacion, 'membresia', 4, 'asignacion',
        ['rol' => 'integrante'], ['rol' => 'administrador']);
    if (DB::getDriverName() === 'pgsql') {
        DB::unprepared('ALTER TABLE auditoria_eventos DISABLE TRIGGER proteger_eventos');
    } else {
        DB::unprepared('DROP TRIGGER proteger_eventos_actualizar');
    }
    $this->registro->eventos($this->empresa->id)->where('secuencia', 1)->update(['motivo' => 'correccion']);
    expect($this->registro->verificar($this->empresa->id))->toBeFalse();
});

it('aplica cuotas separadas a las consultas, la verificación y las exportaciones', function () {
    Queue::fake();
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    for ($i = 0; $i < 4; $i++) {
        $this->get($this->url)->assertOk();
    }
    for ($i = 0; $i < 4; $i++) {
        $this->getJson($this->url.'/integridad')->assertOk();
    }
    $this->getJson($this->url.'/integridad')->assertTooManyRequests();
    $this->get($this->url.'/exportar')->assertDownload();
    $this->post("/empresas/{$this->empresa->id}/exportaciones")->assertRedirect();
});
