<?php

use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use App\Modules\Notificaciones\Aplicacion\ComunicacionesActualizadas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function empresaComunicaciones(): Empresa
{
    return Empresa::create([
        'nombre' => 'Empresa ficticia', 'razon_social' => 'Empresa ficticia', 'identificacion_tributaria' => Str::random(15),
        'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => [],
    ]);
}

function cuentaComunicaciones(Empresa $empresa, string $rol, ?int $cargo = null): User
{
    $usuario = User::create(['name' => 'Cuenta de prueba', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(32)]);
    $usuario->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $usuario->id, 'rol' => $rol, 'cargo_id' => $cargo]);

    return $usuario;
}

beforeEach(function () {
    $this->withoutVite();
    $this->empresa = empresaComunicaciones();
    $this->otra = empresaComunicaciones();
    $this->admin = cuentaComunicaciones($this->empresa, 'administrador');
    $this->lector = cuentaComunicaciones($this->empresa, 'integrante');
    $this->aprobador = cuentaComunicaciones($this->empresa, 'administrador');
    $this->ajeno = cuentaComunicaciones($this->otra, 'administrador');
    $this->base = '/empresas/'.$this->empresa->id.'/comunicaciones';
    $this->sesion = function (User $cuenta, ?Empresa $empresa = null) {
        $this->actingAs($cuenta)->withSession([ContextoEmpresa::SESION => ($empresa ?? $this->empresa)->id, 'password_hash_web' => $cuenta->password]);
    };
    ($this->sesion)($this->admin);
});

it('persiste conversaciones directas, controla lecturas y menciones y deduplica entregas y reintentos', function () {
    $this->get($this->base)->assertOk();
    $this->postJson($this->base.'/conversaciones', ['tipo' => 'directa', 'destinatario' => $this->ajeno->id])->assertNotFound();
    $id = $this->postJson($this->base.'/conversaciones', ['tipo' => 'directa', 'destinatario' => $this->lector->id])->assertCreated()->json('id');
    $ruta = $this->base.'/conversaciones/'.$id;
    $datos = ['clave' => (string) Str::uuid(), 'texto' => 'Mensaje de prueba', 'menciones' => [$this->lector->id]];
    $mensaje = $this->postJson($ruta.'/mensajes', $datos)->assertCreated()->json('id');
    $this->postJson($ruta.'/mensajes', $datos)->assertCreated()->assertJsonPath('id', $mensaje);
    $this->assertDatabaseCount('com_mensajes', 1);
    $this->assertDatabaseCount('com_outbox', 1);
    $this->artisan('nexora:comunicaciones-procesar')->assertSuccessful();
    $this->artisan('nexora:comunicaciones-procesar')->assertSuccessful();
    $this->assertDatabaseCount('com_notificaciones', 1);

    ($this->sesion)($this->lector);
    $this->getJson($this->base.'/datos')->assertOk()->assertJsonPath('conversaciones.0.no_leidos', 1)->assertJsonPath('notificaciones.0.tipo', 'mencion');
    $this->getJson($ruta.'/mensajes?despues=0')->assertOk()->assertJsonPath('0.texto', 'Mensaje de prueba');
    $this->patchJson($ruta.'/lectura', ['mensaje_id' => $mensaje])->assertNoContent();
    $this->getJson($this->base.'/datos')->assertJsonPath('conversaciones.0.no_leidos', 0);
    $this->postJson($this->base.'/conversaciones', ['tipo' => 'directa', 'destinatario' => $this->admin->id])->assertCreated()->assertJsonPath('id', $id);

    ($this->sesion)($this->aprobador);
    $this->getJson($ruta.'/mensajes')->assertNotFound();
    ($this->sesion)($this->ajeno, $this->otra);
    $this->getJson($ruta.'/mensajes')->assertNotFound();
    $this->getJson('/empresas/'.$this->otra->id.'/comunicaciones/conversaciones/'.$id.'/mensajes')->assertNotFound();
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});

it('delimita canales y anuncios por departamento y revoca el acceso cuando cambia el alcance', function () {
    $sede = $this->empresa->sedes()->create(['codigo' => 'S', 'nombre' => 'Sede', 'ciudad' => 'Ciudad']);
    $planta = $this->empresa->plantas()->create(['codigo' => 'P', 'nombre' => 'Planta', 'sede_id' => $sede->id]);
    $area = $this->empresa->departamentos()->create(['codigo' => 'A', 'nombre' => 'Área', 'planta_id' => $planta->id]);
    $cargo = $this->empresa->cargos()->create(['codigo' => 'C', 'nombre' => 'Cargo', 'departamento_id' => $area->id]);
    $membresia = $this->empresa->membresias()->where('user_id', $this->lector->id)->firstOrFail();
    $membresia->update(['cargo_id' => $cargo->id]);
    $fuera = cuentaComunicaciones($this->empresa, 'integrante');
    $id = $this->postJson($this->base.'/conversaciones', ['tipo' => 'canal', 'titulo' => 'Área', 'departamento_id' => $area->id])->assertCreated()->json('id');
    $anuncio = $this->postJson($this->base.'/anuncios', ['titulo' => 'Comunicado de prueba', 'texto' => 'Actualización', 'prioridad' => 'alta', 'confirmar' => true, 'departamento_id' => $area->id])->assertCreated()->json('id');
    ($this->sesion)($fuera);
    $this->getJson($this->base.'/datos')->assertJsonCount(0, 'conversaciones')->assertJsonCount(0, 'anuncios');
    $this->patchJson($this->base.'/anuncios/'.$anuncio.'/lectura')->assertNotFound();
    ($this->sesion)($this->lector);
    $this->getJson($this->base.'/datos')->assertJsonCount(1, 'conversaciones')->assertJsonCount(1, 'anuncios');
    $this->patchJson($this->base.'/anuncios/'.$anuncio.'/lectura')->assertNoContent();
    $this->patchJson($this->base.'/anuncios/'.$anuncio.'/lectura')->assertNoContent();
    $this->getJson($this->base.'/datos')->assertJsonPath('anuncios.0.leido', true);
    $membresia->update(['cargo_id' => null]);
    $this->getJson($this->base.'/conversaciones/'.$id.'/mensajes')->assertNotFound();
    $this->getJson($this->base.'/datos')->assertJsonCount(0, 'anuncios')->assertJsonCount(0, 'notificaciones');
});

it('conserva la ACL documental del adjunto y no concede acceso por participar en el chat', function () {
    Storage::fake('documentos');
    $documentos = '/empresas/'.$this->empresa->id.'/documentos';
    $this->post($documentos.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('prueba.txt', 'Contenido de prueba')]])->assertSessionHasNoErrors();
    $nodo = DB::table('documentos_nodos')->where('empresa_id', $this->empresa->id)->sole();
    $id = $this->postJson($this->base.'/conversaciones', ['tipo' => 'directa', 'destinatario' => $this->lector->id])->assertCreated()->json('id');
    $ruta = $this->base.'/conversaciones/'.$id.'/mensajes';
    $this->postJson($ruta, ['clave' => (string) Str::uuid(), 'texto' => 'Adjunto de prueba', 'documento_id' => $nodo->id])->assertCreated();
    ($this->sesion)($this->lector);
    $this->getJson($ruta)->assertJsonPath('0.adjunto', null);
    $this->get($documentos.'/'.$nodo->id.'/descargar')->assertNotFound();
    $this->postJson($ruta, ['clave' => (string) Str::uuid(), 'texto' => 'Intento', 'documento_id' => $nodo->id])->assertNotFound();
    $this->assertDatabaseCount('com_mensajes', 1);
    ($this->sesion)($this->admin);
    $this->patch($documentos.'/'.$nodo->id.'/permiso', ['user_id' => $this->lector->id, 'nivel' => 'lectura'])->assertRedirect();
    ($this->sesion)($this->lector);
    $this->getJson($ruta)->assertJsonPath('0.adjunto.nombre', 'prueba.txt');
    $this->get($documentos.'/'.$nodo->id.'/descargar')->assertOk();
});

it('versiona plantillas, segrega solicitante y aprobadores, preserva decisiones e impide reintentos inconsistentes', function () {
    $segundo = cuentaComunicaciones($this->empresa, 'administrador');
    $plantilla = $this->postJson($this->base.'/plantillas', ['nombre' => 'Revisión', 'pasos' => [$this->aprobador->id, $segundo->id]])->assertCreated()->json('id');
    $this->postJson($this->base.'/plantillas', ['nombre' => 'Revisión', 'pasos' => [$segundo->id]])->assertCreated();
    $this->assertDatabaseHas('apr_plantillas', ['nombre' => 'Revisión', 'version' => 2]);
    $id = $this->postJson($this->base.'/solicitudes', ['plantilla_id' => $plantilla, 'titulo' => 'Revisión de prueba', 'dias' => 5])->assertCreated()->json('id');
    $ruta = $this->base.'/solicitudes/'.$id.'/decision';
    $primera = ['paso' => 1, 'decision' => 'aprobar', 'motivo' => 'Revisado'];
    $this->postJson($ruta, $primera)->assertForbidden();
    ($this->sesion)($segundo);
    $this->postJson($ruta, ['paso' => 2, 'decision' => 'aprobar', 'motivo' => 'Fuera de orden'])->assertConflict();
    ($this->sesion)($this->aprobador);
    $this->postJson($ruta, $primera)->assertNoContent();
    $this->postJson($ruta, $primera)->assertNoContent();
    $this->postJson($ruta, [...$primera, 'motivo' => 'Alterado'])->assertConflict();
    ($this->sesion)($segundo);
    $this->postJson($ruta, ['paso' => 2, 'decision' => 'rechazar', 'motivo' => 'Observación técnica'])->assertNoContent();
    $this->getJson($this->base.'/datos')->assertJsonPath('solicitudes.0.estado', 'rechazada')->assertJsonCount(2, 'solicitudes.0.historial');
    $this->assertDatabaseCount('apr_decisiones', 2);
    $this->assertDatabaseCount('com_outbox', 4);
    ($this->sesion)($this->ajeno, $this->otra);
    $this->postJson('/empresas/'.$this->otra->id.'/comunicaciones/solicitudes/'.$id.'/decision', $primera)->assertNotFound();
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});

it('aplica preferencias personales y vence solicitudes sin duplicar eventos', function () {
    ($this->sesion)($this->lector);
    $this->patchJson($this->base.'/preferencias', ['silenciados' => ['mensaje']])->assertNoContent();
    ($this->sesion)($this->admin);
    $id = $this->postJson($this->base.'/conversaciones', ['tipo' => 'directa', 'destinatario' => $this->lector->id])->assertCreated()->json('id');
    $this->postJson($this->base.'/conversaciones/'.$id.'/mensajes', ['clave' => (string) Str::uuid(), 'texto' => 'Aviso silenciado'])->assertCreated();
    $plantilla = $this->postJson($this->base.'/plantillas', ['nombre' => 'Vencimiento', 'pasos' => [$this->aprobador->id]])->assertCreated()->json('id');
    $id = $this->postJson($this->base.'/solicitudes', ['plantilla_id' => $plantilla, 'titulo' => 'Vence', 'dias' => 1])->assertCreated()->json('id');
    $this->travel(2)->days();
    $this->artisan('nexora:comunicaciones-procesar')->assertSuccessful();
    $this->artisan('nexora:comunicaciones-procesar')->assertSuccessful();
    $this->assertDatabaseHas('apr_solicitudes', ['id' => $id, 'estado' => 'vencida']);
    $this->assertDatabaseCount('com_notificaciones', 2);
    ($this->sesion)($this->lector);
    $this->getJson($this->base.'/datos')->assertJsonCount(0, 'notificaciones')->assertJsonPath('conversaciones.0.no_leidos', 1);
});

it('autoriza el canal privado Reverb solo para la cuenta y empresa activa', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'clave-prueba',
        'broadcasting.connections.reverb.secret' => 'secreto-prueba',
        'broadcasting.connections.reverb.app_id' => 'prueba',
    ]);
    require base_path('routes/channels.php');
    $canal = 'private-empresas.'.$this->empresa->id.'.usuarios.'.$this->admin->id;
    $datos = ['channel_name' => $canal, 'socket_id' => '123.456'];
    $this->postJson('/broadcasting/auth', $datos)->assertOk()->assertJsonStructure(['auth']);
    ($this->sesion)($this->lector);
    $this->postJson('/broadcasting/auth', $datos)->assertForbidden();
    ($this->sesion)($this->ajeno, $this->otra);
    $this->postJson('/broadcasting/auth', $datos)->assertForbidden();
    $evento = new ComunicacionesActualizadas($this->empresa->id, $this->admin->id);
    expect($evento->broadcastOn()->name)->toBe($canal)
        ->and($evento->broadcastWith())->toBe(['actualizar' => true]);
});
