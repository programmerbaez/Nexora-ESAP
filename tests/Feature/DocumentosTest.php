<?php

use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\AnalizadorDocumental;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function empresaDocumental(string $nombre): Empresa
{
    return Empresa::create([
        'nombre' => $nombre, 'razon_social' => $nombre, 'identificacion_tributaria' => Str::random(15),
        'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO',
        'configuracion_documental' => [],
    ]);
}

function usuarioDocumental(Empresa $empresa, string $rol): User
{
    $usuario = User::create(['name' => 'Cuenta documental ficticia', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(40)]);
    $usuario->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $usuario->id, 'rol' => $rol]);

    return $usuario;
}

function nodoDocumental(Empresa $empresa, string $nombre): object
{
    return DB::table('documentos_nodos')->where(['empresa_id' => $empresa->id, 'nombre' => $nombre])->sole();
}

beforeEach(function () {
    Storage::fake('documentos');
    config(['documentos.disco' => 'documentos', 'documentos.cuarentena' => false]);
    $this->withoutVite();
    $this->empresa = empresaDocumental('Empresa ficticia documental');
    $this->administrador = usuarioDocumental($this->empresa, 'administrador');
    $this->otra = empresaDocumental('Otra empresa ficticia');
    $this->base = "/empresas/{$this->empresa->id}/documentos";
    $this->actingAs($this->administrador)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
});

it('importa jerarquías, entrega contenido privado y conserva la identidad al mover y restaurar', function () {
    $contenido = 'Instructivo controlado de demostración.';
    $this->post($this->base.'/cargas', [
        'archivos' => [UploadedFile::fake()->createWithContent('guia.txt', $contenido), UploadedFile::fake()->createWithContent('otra.txt', 'Otro dato ficticio')],
        'rutas' => ['Calidad/Protocolos/guia.txt', 'Calidad/otra.txt'],
        'directorios' => ['Calidad/Vacia'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $nodo = nodoDocumental($this->empresa, 'guia.txt');
    $destino = nodoDocumental($this->empresa, 'Vacia');
    expect($nodo->padre_id)->toBe(nodoDocumental($this->empresa, 'Protocolos')->id);
    $url = $this->base.'/'.$nodo->id;
    $previa = $this->get($url.'/previa')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($previa->headers->get('Content-Disposition'))->toStartWith('inline');
    expect($previa->streamedContent())->toBe($contenido);
    expect($this->get($url.'/descargar')->assertOk()->assertDownload('guia.txt')->streamedContent())->toBe($contenido);
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->loadDeferredProps(
        fn (AssertableInertia $diferido) => $diferido->where('contenido.documentos.0.titulo', 'guia.txt'),
    ));
    $this->patch($url, ['version' => 1, 'nombre' => 'guia.txt', 'etiquetas' => ['Control'], 'descripcion' => 'Registro de prueba'])
        ->assertSessionHasNoErrors();
    $this->patch($url.'/favorito', ['favorito' => true])->assertRedirect();
    foreach (['favoritos', 'recientes', 'buscar&q=Control'] as $vista) {
        $this->get($this->base.'?vista='.$vista)->assertOk()->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('documentos/explorador')->where('filas.0.id', $nodo->id));
    }
    $this->post($url.'/traslado', ['version' => 2, 'destino' => $destino->id, 'nombre' => 'procedimiento.txt', 'copiar' => false])->assertSessionHasNoErrors();
    expect(nodoDocumental($this->empresa, 'procedimiento.txt')->id)->toBe($nodo->id);
    $this->delete($url)->assertRedirect();
    $this->get($url.'/descargar')->assertNotFound();
    $this->post($url.'/restaurar')->assertRedirect();
    $this->get($url.'/descargar')->assertOk()->assertDownload('procedimiento.txt');
    $registro = app(RegistroAuditoria::class);
    expect($registro->eventos($this->empresa->id)->where('recurso_id', $nodo->id)->pluck('accion')->all())
        ->toContain('creacion', 'descarga', 'movimiento', 'eliminacion', 'restauracion');
    expect($registro->verificar($this->empresa->id))->toBeTrue();
});

it('aísla descargas, búsqueda, destinos y permisos por membresía y empresa', function () {
    $lector = usuarioDocumental($this->empresa, 'integrante');
    $ajeno = usuarioDocumental($this->otra, 'administrador');
    $this->post($this->base.'/cargas', [
        'archivos' => [UploadedFile::fake()->createWithContent('privado.txt', 'Contenido protegido')],
        'rutas' => ['Restringida/privado.txt'],
    ])->assertSessionHasNoErrors();
    $carpeta = nodoDocumental($this->empresa, 'Restringida');
    $nodo = nodoDocumental($this->empresa, 'privado.txt');
    $url = $this->base.'/'.$nodo->id;
    $this->patch($this->base.'/'.$carpeta->id.'/permiso', ['user_id' => $lector->id, 'nivel' => 'lectura'])->assertRedirect();
    $this->patch($url.'/permiso', ['user_id' => $ajeno->id, 'nivel' => 'lectura'])->assertSessionHasErrors('user_id');
    $this->actingAs($lector)->withSession(['password_hash_web' => $lector->password]);
    $this->get($url.'/descargar')->assertOk();
    $this->get($this->base.'?vista=compartidos')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('filas.0.id', $carpeta->id));
    $this->delete($url)->assertForbidden();
    $this->get($this->base.'/destinos')->assertForbidden();
    $this->actingAs($this->administrador)->withSession(['password_hash_web' => $this->administrador->password]);
    $this->patch($url.'/permiso', ['user_id' => $lector->id, 'nivel' => 'ninguno'])->assertRedirect();
    $this->actingAs($lector)->withSession(['password_hash_web' => $lector->password]);
    $this->get($url.'/descargar')->assertNotFound();
    $this->get($this->base.'?vista=buscar&q=privado')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('filas', 0));
    $this->actingAs($ajeno)->withSession(['password_hash_web' => $ajeno->password, ContextoEmpresa::SESION => $this->otra->id]);
    $this->get('/empresas/'.$this->otra->id.'/documentos/'.$nodo->id.'/descargar')->assertNotFound();
    $this->get($url.'/descargar')->assertNotFound();
});

it('rechaza travesía y tipos inválidos, conserva la cuota y reutiliza contenido al copiar y vincular', function () {
    $repositorio = app(RepositorioDocumental::class);
    $this->post($this->base.'/cargas', ['directorios' => ['Calidad/../Salida']])->assertSessionHasErrors('nombre');
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('script.html', '<script>alert(1)</script>')]])
        ->assertSessionHasErrors('archivos.0');
    config(['documentos.cuota_bytes' => 29]);
    $contenido = 'Contenido único de prueba.';
    $this->post($this->base.'/cargas', [
        'archivos' => [UploadedFile::fake()->createWithContent('primero.txt', $contenido),
            UploadedFile::fake()->createWithContent('segundo.txt', 'Archivo falso que excede la cuota.')],
    ])->assertSessionHasErrors('archivos');
    expect($repositorio->ocupado($this->empresa->id))->toBe(0);
    expect(Storage::disk('documentos')->allFiles())->toBe([]);
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('guia.txt', $contenido)]])
        ->assertSessionHasNoErrors();
    $nodo = nodoDocumental($this->empresa, 'guia.txt');
    $url = $this->base.'/'.$nodo->id;
    $this->post($url.'/traslado', ['version' => 1, 'nombre' => 'copia.txt', 'copiar' => true])->assertSessionHasNoErrors();
    expect(nodoDocumental($this->empresa, 'copia.txt')->blob_id)->toBe($nodo->blob_id);
    $contexto = new ContextoAuditoria($this->empresa->id, $this->administrador->id, null, null, (string) Str::uuid(), 'consola');
    $acceso = new AccesoDocumental($this->empresa->membresias()->sole());
    $repositorio->vincular($acceso, $contexto, $nodo->id, 'calidad', '1');
    $repositorio->vincular($acceso, $contexto, $nodo->id, 'produccion', '1');
    expect($repositorio->ocupado($this->empresa->id))->toBe(strlen($contenido));
    expect(Storage::disk('documentos')->allFiles())->toHaveCount(1);
    $this->delete($url)->assertRedirect();
    $this->delete($url.'/purga')->assertSessionHasErrors();
    $repositorio->desvincular($acceso, $contexto, $nodo->id, 'calidad', '1');
    $repositorio->desvincular($acceso, $contexto, $nodo->id, 'produccion', '1');
    $this->delete($url.'/purga')->assertRedirect();
    expect($repositorio->ocupado($this->empresa->id))->toBe(strlen($contenido));
});

it('mantiene la cuarentena hasta un dictamen autorizado con la huella almacenada', function () {
    config(['documentos.cuarentena' => true]);
    $contenido = 'Documento ficticio pendiente de revisión';
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('revision.txt', $contenido)]])
        ->assertSessionHasNoErrors();
    $nodo = nodoDocumental($this->empresa, 'revision.txt');
    $url = $this->base.'/'.$nodo->id;
    $this->get($url.'/descargar')->assertStatus(423);
    $this->get($url.'/previa')->assertStatus(423);
    $argumentos = ['empresa' => (string) $this->empresa->id, 'blob' => $nodo->blob_id, '--veredicto' => 'limpio'];
    $this->artisan('nexora:documentos-seguridad', [...$argumentos, '--sha256' => str_repeat('a', 64)])->assertExitCode(1);
    $this->artisan('nexora:documentos-seguridad', [...$argumentos, '--sha256' => hash('sha256', $contenido)])->assertExitCode(0);
    $this->get($url.'/descargar')->assertOk();
});

it('oculta el contenido de carpetas eliminadas y bloquea relaciones físicas entre empresas', function () {
    $this->post($this->base.'/cargas', [
        'archivos' => [UploadedFile::fake()->createWithContent('lote_01.txt', 'Primer lote ficticio')],
        'rutas' => ['Archivo/lote_01.txt'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $carpeta = nodoDocumental($this->empresa, 'Archivo');
    $nodo = nodoDocumental($this->empresa, 'lote_01.txt');
    $this->get($this->base.'?vista=buscar&q=lote_01')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('filas.0.id', $nodo->id));

    foreach ([['padre_id' => $carpeta->id], ['blob_id' => $nodo->blob_id]] as $cruce) {
        expect(fn () => DB::transaction(fn () => DB::table('documentos_nodos')->insert([
            'id' => (string) Str::uuid(), 'empresa_id' => $this->otra->id,
            'nombre' => 'Inyección de prueba', 'nombre_clave' => 'inyección de prueba',
            'creador_id' => $this->administrador->id, ...$cruce,
        ])))->toThrow(QueryException::class);
    }

    $url = $this->base.'/'.$carpeta->id;
    $this->delete($url)->assertRedirect();
    $this->get($this->base.'/'.$nodo->id.'/descargar')->assertNotFound();
    $this->get($this->base.'?vista=buscar&q=lote_01')->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('filas', 0));
    $this->post($url.'/restaurar')->assertRedirect();
    $this->get($this->base.'/'.$nodo->id.'/descargar')->assertOk();
    $this->delete($url)->assertRedirect();
    $this->delete($url.'/purga')->assertRedirect();
    $this->assertDatabaseMissing('documentos_nodos', ['id' => $nodo->id]);
    $this->assertDatabaseMissing('documentos_blobs', ['id' => $nodo->blob_id]);
});

it('bloquea descargas locales manipuladas y registra la versión y el resultado sin entregar bytes', function () {
    $contenido = 'Documento privado verificable.';
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('seguro.txt', $contenido)]])
        ->assertSessionHasNoErrors();
    $nodo = nodoDocumental($this->empresa, 'seguro.txt');
    $disco = Storage::disk('documentos');
    $disco->put($disco->allFiles()[0], str_repeat('x', strlen($contenido)));
    $this->get($this->base.'/'.$nodo->id.'/descargar')->assertConflict();

    $evento = app(RegistroAuditoria::class)->eventos($this->empresa->id)->where('recurso_id', $nodo->id)
        ->where('accion', 'descarga')->sole();
    expect($evento->resultado)->toBe('error')
        ->and(json_decode($evento->datos, true)['despues']['version'])->toBe(1)
        ->and(json_decode($evento->datos, true)['despues']['sha256'])->toBe(hash('sha256', $contenido));
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('duplicado.txt', $contenido)]])
        ->assertConflict();
    $this->assertDatabaseMissing('documentos_nodos', ['empresa_id' => $this->empresa->id, 'nombre' => 'duplicado.txt']);
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});

it('analiza contenidos únicos en cuarentena con aislamiento, rechazo y reintento ante errores', function () {
    config(['documentos.analizador.activo' => true]);
    $this->freezeTime();
    $contenidos = ['claro.txt' => 'Documento limpio de prueba.', 'bloqueado.txt' => 'Contenido marcado por el analizador.', 'pendiente.txt' => 'Contenido sin dictamen disponible.'];
    foreach ($contenidos as $nombre => $contenido) {
        $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent($nombre, $contenido)]])
            ->assertSessionHasNoErrors();
    }
    $limpio = nodoDocumental($this->empresa, 'claro.txt');
    $rechazado = nodoDocumental($this->empresa, 'bloqueado.txt');
    $pendiente = nodoDocumental($this->empresa, 'pendiente.txt');
    $this->get($this->base.'/'.$limpio->id.'/descargar')->assertStatus(423);
    $this->postJson($this->base.'/'.$limpio->id.'/versiones', [
        'version' => 1, 'cambio' => 'Publicar', 'control' => ['estado' => 'vigente'],
    ])->assertUnprocessable()->assertJsonValidationErrors('control.estado');

    $analizador = $this->mock(AnalizadorDocumental::class);
    $analizador->shouldReceive('analizar')->times(3)->andReturnUsing(fn ($flujo) => match (stream_get_contents($flujo)) {
        $contenidos['claro.txt'] => 'limpio',
        $contenidos['bloqueado.txt'] => 'rechazado',
        default => 'error',
    });
    $this->artisan('nexora:documentos-escanear', ['empresa' => (string) $this->otra->id])->assertExitCode(0);
    $this->artisan('nexora:documentos-escanear', ['empresa' => (string) $this->empresa->id])->assertExitCode(1);
    $this->assertDatabaseHas('documentos_blobs', ['id' => $limpio->blob_id, 'estado' => 'limpio']);
    $this->assertDatabaseHas('documentos_blobs', ['id' => $rechazado->blob_id, 'estado' => 'rechazado']);
    $this->assertDatabaseHas('documentos_blobs', ['id' => $pendiente->blob_id, 'estado' => 'cuarentena']);
    $this->get($this->base.'/'.$limpio->id.'/descargar')->assertOk();
    $this->get($this->base.'/'.$rechazado->id.'/descargar')->assertStatus(423);
    $this->get($this->base.'/'.$pendiente->id.'/descargar')->assertStatus(423);
    $this->artisan('nexora:documentos-escanear', ['empresa' => (string) $this->empresa->id])->assertExitCode(0);
    $this->assertDatabaseHas('auditoria_eventos', ['empresa_id' => $this->empresa->id, 'recurso_id' => $pendiente->blob_id, 'resultado' => 'error']);
    $this->assertDatabaseHas('auditoria_eventos', ['empresa_id' => $this->empresa->id, 'recurso_id' => $limpio->id, 'resultado' => 'denegado', 'accion' => 'descarga']);
    expect(app(RegistroAuditoria::class)->verificar($this->empresa->id))->toBeTrue();
});
