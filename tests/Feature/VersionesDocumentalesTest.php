<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use App\Modules\Documentos\Aplicacion\RepositorioDocumental;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function cuentaVersiones(Empresa $empresa, string $rol): User
{
    $usuario = User::create(['name' => 'Cuenta de versiones', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(40)]);
    $usuario->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $usuario->id, 'rol' => $rol]);

    return $usuario;
}

beforeEach(function () {
    Storage::fake('documentos');
    config(['documentos.disco' => 'documentos', 'documentos.cuarentena' => false]);
    $this->withoutVite();
    $this->empresa = Empresa::create([
        'nombre' => 'Empresa de versiones', 'razon_social' => 'Empresa de versiones', 'identificacion_tributaria' => Str::random(15),
        'pais' => 'CO', 'moneda' => 'COP', 'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => [],
    ]);
    $this->admin = cuentaVersiones($this->empresa, 'administrador');
    $this->actingAs($this->admin)->withSession([ContextoEmpresa::SESION => $this->empresa->id]);
    $this->base = "/empresas/{$this->empresa->id}/documentos";
    $this->original = 'Procedimiento inicial.';
    $this->post($this->base.'/cargas', [
        'archivos' => [UploadedFile::fake()->createWithContent('guia.txt', $this->original)],
        'rutas' => ['Calidad/Protocolos/guia.txt'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->nodos = DB::table('documentos_nodos')->where('empresa_id', $this->empresa->id)->pluck('id', 'nombre');
    $this->url = $this->base.'/'.$this->nodos['guia.txt'];
    $this->versiones = $this->url.'/versiones';
    $this->segunda = [
        'version' => 1, 'cambio' => 'Actualizar el procedimiento',
        'archivo' => UploadedFile::fake()->createWithContent('guia.txt', 'Procedimiento actualizado.'),
    ];
});

it('acepta solo al primer cliente que publica sobre la misma versión y rechaza ediciones y traslados obsoletos', function () {
    $segundo = cuentaVersiones($this->empresa, 'administrador');
    $base = $this->getJson($this->versiones)->assertOk()->json('versiones.0.numero');
    $this->actingAs($segundo)->withSession(['password_hash_web' => $segundo->password]);
    $this->getJson($this->versiones)->assertOk()->assertJsonPath('versiones.0.numero', $base);
    $this->post($this->versiones, $this->segunda)->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->withSession(['password_hash_web' => $this->admin->password]);
    $this->postJson($this->versiones, [
        'version' => $base, 'cambio' => 'Cambio en conflicto',
        'archivo' => UploadedFile::fake()->createWithContent('guia.txt', 'Contenido en conflicto.'),
    ])->assertUnprocessable()->assertJsonValidationErrors('version');
    $datos = ['version' => $base, 'nombre' => 'conflicto.txt'];
    $this->patchJson($this->url, $datos)->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->postJson($this->url.'/traslado', $datos + ['copiar' => false])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->getJson($this->versiones)->assertOk()->assertJsonCount(2, 'versiones')
        ->assertJsonPath('versiones.0.numero', 2)->assertJsonPath('versiones.0.nombre', 'guia.txt')
        ->assertJsonPath('versiones.0.cambio', $this->segunda['cambio']);
    expect($this->get($this->url.'/descargar')->assertOk()->streamedContent())->toBe('Procedimiento actualizado.')
        ->and(Storage::disk('documentos')->allFiles())->toHaveCount(2);
});

it('conserva nombres, metadatos y rutas históricas aunque se renombre un ancestro y se mueva el archivo', function () {
    $this->patch($this->url, [
        'version' => 1, 'nombre' => 'manual.txt', 'descripcion' => 'Manual interno', 'etiquetas' => ['Calidad'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->patch($this->base.'/'.$this->nodos['Calidad'], ['version' => 0, 'nombre' => 'Procesos'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $actual = $this->getJson($this->versiones)->assertOk()->json('versiones.0.numero');
    $this->post($this->url.'/traslado', [
        'version' => $actual, 'destino' => $this->nodos['Calidad'], 'nombre' => 'final.txt', 'copiar' => false,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $historial = $this->getJson($this->versiones)->assertOk()->assertJsonStructure([
        'estados', 'personas', 'versiones' => [['numero', 'autor', 'fecha', 'cambio', 'ruta', 'nombre', 'descripcion', 'etiquetas', 'sha256', 'control']],
    ])->json('versiones');
    $porNumero = collect($historial)->keyBy('numero');
    expect(array_column($historial, 'numero'))->toBe(range($actual + 1, 1))
        ->and($porNumero[1]['nombre'])->toBe('guia.txt')
        ->and($porNumero[1]['ruta'])->toEndWith('Calidad/Protocolos/guia.txt')
        ->and($porNumero[2]['nombre'])->toBe('manual.txt')
        ->and($porNumero[2]['ruta'])->toEndWith('Calidad/Protocolos/manual.txt')
        ->and($porNumero[2]['descripcion'])->toBe('Manual interno')
        ->and($porNumero[2]['etiquetas'])->toBe(['Calidad'])
        ->and($historial[0]['ruta'])->toEndWith('Procesos/final.txt');
});

it('restaura solo el contenido como nueva versión sin perder el historial ni el control vigente', function () {
    $this->post($this->versiones, $this->segunda + ['control' => [
        'estado' => 'vigente', 'codigo' => 'CAL-01', 'responsable' => $this->admin->id,
        'desde' => now()->subMonth()->toDateString(), 'hasta' => now()->addYear()->toDateString(),
        'revision' => now()->subDay()->toDateString(), 'periodo' => 30,
        'aprobadores' => [$this->admin->id], 'referencias' => ['CAL-02'],
    ]])->assertSessionHasNoErrors();
    $this->get($this->base)->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('avisos.0.id', $this->nodos['guia.txt'])->where('avisos.0.nombre', 'guia.txt')->has('avisos.0.mensaje'));
    $this->post($this->versiones, ['version' => 2, 'cambio' => 'Recuperar el original', 'restaurar' => 1])
        ->assertSessionHasNoErrors();
    $versiones = $this->getJson($this->versiones)->assertOk()->assertJsonCount(3, 'versiones')
        ->assertJsonPath('versiones.0.control.codigo', 'CAL-01')->assertJsonPath('versiones.0.control.estado', 'vigente')
        ->assertJsonPath('versiones.0.sha256', hash('sha256', $this->original))->json('versiones');
    expect(array_column($versiones, 'numero'))->toBe([3, 2, 1])
        ->and($versiones[0]['control'])->toBe($versiones[1]['control'])
        ->and($this->get($this->url.'/descargar')->assertOk()->streamedContent())->toBe($this->original)
        ->and(Storage::disk('documentos')->allFiles())->toHaveCount(2);
    foreach ([1 => $this->original, 2 => 'Procedimiento actualizado.', 3 => $this->original] as $numero => $texto) {
        $this->getJson($this->versiones."/$numero/texto")->assertOk()->assertJsonPath('texto', $texto);
    }
});

it('notifica el vencimiento y la revisión en el dashboard y reprograma la revisión sin alterar el resto del control', function () {
    $this->freezeTime();
    $this->post($this->versiones, [
        'version' => 1, 'cambio' => 'Programar revisión mensual',
        'control' => [
            'estado' => 'vigente', 'codigo' => 'CAL-01', 'responsable' => $this->admin->id,
            'revision' => today()->toDateString(), 'periodo' => 30, 'hasta' => today()->subDay()->toDateString(),
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->loadDeferredProps(
        fn (AssertableInertia $diferido) => $diferido->where('contenido.notificaciones.0.titulo', 'guia.txt')
            ->where('contenido.notificaciones.0.detalle', fn (string $detalle) => str_contains($detalle, 'Venció') && str_contains($detalle, 'Revisión')),
    ));

    $control = $this->getJson($this->versiones)->assertOk()->json('versiones.0.control');
    $this->post($this->versiones, ['version' => 2, 'cambio' => 'Revisión realizada', 'revisado' => true])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson($this->versiones)->assertOk()->assertJsonPath('versiones.0.numero', 3)
        ->assertJsonPath('versiones.0.control', [...$control, 'revision' => today()->addDays(30)->toDateString()])
        ->assertJsonPath('versiones.1.control', $control);
});

it('rechaza restaurar bytes alterados aunque conserven el tamaño original', function () {
    $disco = Storage::disk('documentos');
    $ruta = $disco->allFiles()[0];
    $this->post($this->versiones, $this->segunda)->assertSessionHasNoErrors();
    $disco->put($ruta, str_repeat('x', strlen($this->original)));
    $this->postJson($this->versiones, ['version' => 2, 'cambio' => 'Recuperar el original', 'restaurar' => 1])
        ->assertUnprocessable()->assertJsonStructure(['errors']);
    $this->getJson($this->versiones)->assertOk()->assertJsonCount(2, 'versiones')->assertJsonPath('versiones.0.numero', 2);
    expect($this->get($this->url.'/descargar')->assertOk()->streamedContent())->toBe('Procedimiento actualizado.');
});

it('aplica el permiso actual al historial y al texto y no permite publicar con solo lectura', function () {
    $lector = cuentaVersiones($this->empresa, 'integrante');
    $this->post($this->versiones, $this->segunda + ['control' => ['estado' => 'en revisión']])->assertSessionHasNoErrors();
    $this->patch($this->url.'/permiso', ['user_id' => $lector->id, 'nivel' => 'lectura'])->assertSessionHasNoErrors();
    $this->actingAs($lector)->withSession(['password_hash_web' => $lector->password]);
    $this->getJson($this->versiones)->assertOk()->assertJsonCount(2, 'versiones');
    $this->get($this->base)->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('avisos.0.id', $this->nodos['guia.txt']));
    $this->getJson($this->versiones.'/1/texto')->assertOk()->assertJsonPath('texto', $this->original);
    $this->postJson($this->versiones, ['version' => 2, 'cambio' => 'Restaurar', 'restaurar' => 1])->assertForbidden();
    $this->actingAs($this->admin)->withSession(['password_hash_web' => $this->admin->password]);
    $this->patch($this->url.'/permiso', ['user_id' => $lector->id, 'nivel' => 'ninguno'])->assertSessionHasNoErrors();
    $this->actingAs($lector)->withSession(['password_hash_web' => $lector->password]);
    $this->getJson($this->versiones)->assertNotFound();
    $this->getJson($this->versiones.'/1/texto')->assertNotFound();
    $this->get($this->base)->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('avisos', 0));
});

it('impide acceder a versiones ajenas o asignar responsables de otra empresa', function () {
    $otra = $this->empresa->replicate();
    $otra->identificacion_tributaria = Str::random(15);
    $otra->nombre = 'Otra empresa de versiones';
    $otra->save();
    $ajeno = cuentaVersiones($otra, 'administrador');
    $this->postJson($this->versiones, [
        'version' => 1, 'cambio' => 'Asignar responsable',
        'control' => ['estado' => 'vigente', 'codigo' => 'CAL-01', 'responsable' => $ajeno->id],
    ])->assertUnprocessable()->assertJsonStructure(['errors']);
    $this->getJson($this->versiones)->assertOk()->assertJsonCount(1, 'versiones');
    $this->actingAs($ajeno)->withSession(['password_hash_web' => $ajeno->password, ContextoEmpresa::SESION => $otra->id]);
    foreach ([$this->versiones, "/empresas/{$otra->id}/documentos/{$this->nodos['guia.txt']}/versiones"] as $url) {
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/1/texto')->assertNotFound();
        $this->postJson($url, $this->segunda)->assertNotFound();
    }
});

it('libera al purgar los contenidos históricos huérfanos y conserva los compartidos con una copia', function () {
    $this->post($this->url.'/traslado', ['version' => 1, 'nombre' => 'copia.txt', 'copiar' => true])->assertSessionHasNoErrors();
    $this->post($this->versiones, $this->segunda)->assertSessionHasNoErrors();
    $this->post($this->versiones, [
        'version' => 2, 'cambio' => 'Tercera edición', 'archivo' => UploadedFile::fake()->createWithContent('guia.txt', 'Edición final.'),
    ])->assertSessionHasNoErrors();
    expect(Storage::disk('documentos')->allFiles())->toHaveCount(3);
    $this->delete($this->url)->assertRedirect();
    $this->getJson($this->versiones)->assertNotFound();
    $this->delete($this->url.'/purga')->assertRedirect()->assertSessionHasNoErrors();
    $copia = DB::table('documentos_nodos')->where(['empresa_id' => $this->empresa->id, 'nombre' => 'copia.txt'])->sole();
    expect(app(RepositorioDocumental::class)->ocupado($this->empresa->id))->toBe(strlen($this->original))
        ->and(Storage::disk('documentos')->allFiles())->toHaveCount(1)
        ->and($this->get($this->base.'/'.$copia->id.'/descargar')->assertOk()->streamedContent())->toBe($this->original);
});

it('impide la modificación SQL de una revisión y conserva el historial al editar por la vía autorizada', function () {
    $consulta = DB::table('documentos_versiones')->where(['empresa_id' => $this->empresa->id, 'nodo_id' => $this->nodos['guia.txt'], 'numero' => 1]);
    expect(fn () => DB::transaction(fn () => (clone $consulta)->update(['cambio' => 'Manipulación'])))->toThrow(QueryException::class);
    $this->post($this->versiones, $this->segunda)->assertSessionHasNoErrors();
    $this->getJson($this->versiones)->assertOk()->assertJsonCount(2, 'versiones')
        ->assertJsonPath('versiones.1.cambio', 'Carga inicial');
});

it('registra la aprobación y requiere un nuevo control cuando cambian los bytes de una versión vigente', function () {
    $this->post($this->versiones, [
        'version' => 1, 'cambio' => 'Aprobar procedimiento',
        'control' => ['estado' => 'vigente'],
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('auditoria_eventos', ['empresa_id' => $this->empresa->id, 'recurso_id' => $this->nodos['guia.txt'], 'accion' => 'aprobacion']);
    $this->post($this->versiones, [...$this->segunda, 'version' => 2])->assertSessionHasNoErrors();
    $this->getJson($this->versiones)->assertOk()->assertJsonPath('versiones.0.control.estado', 'borrador')
        ->assertJsonPath('versiones.1.control.estado', 'vigente');
});
