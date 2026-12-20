<?php

use App\Core\Empresas\Aplicacion\ContextoEmpresa;
use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use App\Modules\Documentos\Aplicacion\GestionAlmacenes;
use App\Modules\Documentos\Aplicacion\ProveedorDocumental;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use App\Modules\Documentos\Infraestructura\FabricaAlmacenes;
use App\Modules\Documentos\Infraestructura\ProveedorDropbox;
use App\Modules\Documentos\Infraestructura\ProveedorMinio;
use App\Modules\Documentos\Infraestructura\ProveedorS3;
use App\Modules\Documentos\Trabajo\SincronizarAlmacen;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function empresaAlmacenamiento(): Empresa
{
    return Empresa::create([
        'nombre' => 'Empresa de almacenamiento', 'razon_social' => 'Empresa de almacenamiento',
        'identificacion_tributaria' => Str::random(15), 'pais' => 'CO', 'moneda' => 'COP',
        'zona_horaria' => 'America/Bogota', 'idioma' => 'es-CO', 'configuracion_documental' => [],
    ]);
}

function usuarioAlmacenamiento(Empresa $empresa, string $rol): User
{
    $usuario = User::create(['name' => 'Cuenta ficticia', 'email' => Str::uuid().'@nexora.test', 'password' => Str::random(40)]);
    $usuario->markEmailAsVerified();
    $empresa->membresias()->create(['user_id' => $usuario->id, 'rol' => $rol]);

    return $usuario;
}

beforeEach(function () {
    Storage::fake('documentos');
    config(['documentos.disco' => 'documentos', 'documentos.cuarentena' => false]);
    $this->withoutVite();
    $this->empresa = empresaAlmacenamiento();
    $this->otra = empresaAlmacenamiento();
    $this->admin = usuarioAlmacenamiento($this->empresa, 'administrador');
    $this->base = "/empresas/{$this->empresa->id}/documentos";
    $this->panel = $this->base.'/almacenamiento';
    $this->actingAs($this->admin)->withSession([
        ContextoEmpresa::SESION => $this->empresa->id,
        'auth.password_confirmed_at' => now()->timestamp,
    ]);
});

it('aísla el panel y verifica un webhook antes de encolar por cuenta corporativa', function () {
    $this->get($this->panel)->assertOk()->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('principal', 'local')->where('conectados', []));
    $this->get("/empresas/{$this->otra->id}/documentos/almacenamiento")->assertNotFound();
    $integrante = usuarioAlmacenamiento($this->empresa, 'integrante');
    $this->actingAs($integrante)->withSession(['password_hash_web' => $integrante->password])->get($this->panel)->assertForbidden();
    $this->post($this->panel.'/operar', ['tipo' => 'local', 'operacion' => 'validar'])->assertForbidden();

    $secreto = Str::random(32);
    config(['documentos.dropbox.secreto' => $secreto]);
    Queue::fake();
    DB::table('documentos_almacenes')->insert(['empresa_id' => $this->empresa->id, 'tipo' => 'dropbox', 'credenciales' => encrypt([]), 'cuenta' => 'dbid:empresa-a']);
    DB::table('documentos_almacenes')->insert(['empresa_id' => $this->otra->id, 'tipo' => 'dropbox', 'credenciales' => encrypt([]), 'cuenta' => 'dbid:empresa-b']);
    $ruta = '/integraciones/dropbox/webhook';
    $this->get($ruta.'?challenge=prueba_123')->assertOk()->assertContent('prueba_123')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->postJson($ruta, ['list_folder' => ['accounts' => ['dbid:empresa-a']]])->assertForbidden();
    Queue::assertNothingPushed();
    $cuerpo = json_encode(['list_folder' => ['accounts' => ['dbid:empresa-a']]]);
    $this->call('POST', $ruta, [], [], [], ['HTTP_X_DROPBOX_SIGNATURE' => hash_hmac('sha256', $cuerpo, $secreto)], $cuerpo)->assertNoContent();
    Queue::assertPushed(SincronizarAlmacen::class, 1);
    Queue::assertPushed(SincronizarAlmacen::class, fn ($trabajo) => $trabajo->empresa === $this->empresa->id);
});

it('completa OAuth corporativo con estado y PKCE, cifra la renovación y revoca al desconectar', function () {
    $renovacion = Str::random(32);
    $acceso = Str::random(32);
    config(['documentos.dropbox.clave' => Str::random(15), 'documentos.dropbox.secreto' => Str::random(30)]);
    $archivos = [];
    Http::preventStrayRequests();
    Http::fake(function (Request $peticion) use ($renovacion, $acceso, &$archivos) {
        $url = $peticion->url();
        if (str_ends_with($url, '/oauth2/token')) {
            return Http::response($peticion['grant_type'] === 'authorization_code'
                ? ['refresh_token' => $renovacion, 'account_id' => 'dbid:prueba']
                : ['access_token' => $acceso, 'expires_in' => 3600]);
        }
        if (str_ends_with($url, '/list_folder')) {
            return Http::response(['entries' => [], 'cursor' => 'cursor-inicial', 'has_more' => false]);
        }
        if (str_ends_with($url, '/upload')) {
            $ruta = json_decode($peticion->header('Dropbox-API-Arg')[0], true)['path'];
            $archivos[$ruta] = $peticion->body();

            return Http::response(['.tag' => 'file']);
        }
        if (str_ends_with($url, '/download')) {
            $ruta = json_decode($peticion->header('Dropbox-API-Arg')[0], true)['path'];

            return Http::response($archivos[$ruta]);
        }
        if (str_ends_with($url, '/get_metadata')) {
            return Http::response(['.tag' => 'file', 'id' => 'id:sonda', 'rev' => '0123456789abc']);
        }
        if (str_ends_with($url, '/delete_v2') || str_ends_with($url, '/token/revoke')) {
            return Http::response(null, 204);
        }
        throw new LogicException('Ruta inesperada en el mock.');
    });
    $inicio = $this->post($this->panel.'/dropbox')->assertRedirect();
    parse_str(parse_url($inicio->headers->get('Location'), PHP_URL_QUERY), $consulta);
    expect($consulta['token_access_type'])->toBe('offline')->and($consulta['code_challenge_method'])->toBe('S256');
    $regreso = $this->panel.'/dropbox/regreso?code='.Str::random(20).'&state='.$consulta['state'];
    $this->get($regreso)->assertRedirect($this->panel)->assertSessionHasNoErrors();
    $this->get($regreso)->assertForbidden();
    Http::assertSent(fn (Request $peticion) => str_ends_with($peticion->url(), '/oauth2/token')
        && $peticion['grant_type'] === 'authorization_code'
        && rtrim(strtr(base64_encode(hash('sha256', $peticion['code_verifier'], true)), '+/', '-_'), '=') === $consulta['code_challenge']);
    $conexion = DB::table('documentos_almacenes')->where('empresa_id', $this->empresa->id)->sole();
    expect($conexion->credenciales)->not->toContain($renovacion)->and(decrypt($conexion->credenciales))->toBe(['renovacion' => $renovacion]);
    $this->post($this->panel.'/operar', ['tipo' => 'dropbox', 'operacion' => 'desconectar'])->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $peticion) => str_ends_with($peticion->url(), '/token/revoke') && $peticion->hasHeader('Authorization', 'Bearer '.$acceso));
    $this->assertDatabaseMissing('documentos_almacenes', ['empresa_id' => $this->empresa->id, 'tipo' => 'dropbox']);
});

it('aplica el límite de Dropbox y continúa un cursor sin repetir llamadas durante Retry-After', function () {
    config(['documentos.dropbox.clave' => Str::random(15), 'documentos.dropbox.secreto' => Str::random(30)]);
    $prefijo = "empresas/{$this->empresa->id}/documentos/blobs";
    Http::preventStrayRequests();
    Http::fake([
        'api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => Str::random(24), 'expires_in' => 3600]),
        'api.dropboxapi.com/2/files/list_folder/continue' => Http::sequence()
            ->push([], 429, ['Retry-After' => '120'])
            ->push(['entries' => [['.tag' => 'deleted', 'path_lower' => '/'.$prefijo.'/externo.txt']], 'cursor' => 'siguiente', 'has_more' => false]),
    ]);
    $proveedor = new ProveedorDropbox(Str::random(24), 'control:'.Str::uuid());
    expect(fn () => $proveedor->listar($prefijo, 'anterior'))->toThrow(ErrorAlmacen::class, 'limite_api');
    expect(fn () => $proveedor->listar($prefijo, 'anterior'))->toThrow(ErrorAlmacen::class, 'limite_api');
    Http::assertSentCount(2);
    $this->travel(121)->seconds();
    expect($proveedor->listar($prefijo, 'anterior'))->toBe(['cambios' => [$prefijo.'/externo.txt' => null], 'cursor' => 'siguiente', 'mas' => false]);
});

it('ejecuta las operaciones de objetos con el contrato del SDK', function (string $tipo) {
    $prefijo = "empresas/{$this->empresa->id}/documentos/blobs";
    $ruta = $prefijo.'/objeto';
    $comandos = [];
    $mock = new MockHandler([
        new Result,
        new Result(['Body' => Utils::streamFor('contenido del objeto')]),
        new Result(['Contents' => [['Key' => $ruta, 'ETag' => 'v1', 'Size' => 20, 'LastModified' => '2026-12-11T00:00:00Z']], 'IsTruncated' => true, 'NextContinuationToken' => 'pagina-2']),
        new Result(['Contents' => [], 'IsTruncated' => false]),
        new Result,
    ]);
    $opciones = [
        'region' => 'us-east-1', 'version' => 'latest', 'credentials' => false,
        'handler' => function ($comando, $peticion) use ($mock, &$comandos) {
            $comandos[] = [$comando->getName(), $comando->toArray(), (string) $peticion->getUri()];

            return $mock($comando, $peticion);
        },
    ];
    $proveedor = $tipo === 'minio'
        ? ProveedorMinio::conectar($opciones, 'nexora-pruebas', 'https://minio.example.test:9000')
        : new ProveedorS3(new S3Client($opciones), 'nexora-pruebas');
    $subida = Utils::streamFor('contenido del objeto')->detach();
    $proveedor->escribir($ruta, $subida);
    fclose($subida);
    $flujo = $proveedor->leer($ruta);
    expect(stream_get_contents($flujo))->toBe('contenido del objeto');
    fclose($flujo);
    $pagina = $proveedor->listar($prefijo, null);
    expect($pagina['cambios'])->toHaveKey($ruta)->and($pagina['cursor'])->toBe('pagina-2');
    expect($proveedor->listar($prefijo, $pagina['cursor'])['mas'])->toBeFalse();
    $proveedor->borrar($ruta);
    expect(array_column($comandos, 0))->toBe(['PutObject', 'GetObject', 'ListObjectsV2', 'ListObjectsV2', 'DeleteObject'])
        ->and($comandos[0][1]['IfNoneMatch'])->toBe('*')->and($comandos[3][1]['ContinuationToken'])->toBe('pagina-2');
    if ($tipo === 'minio') {
        expect($comandos[0][2])->toStartWith('https://minio.example.test:9000/nexora-pruebas/');
    }
})->with(['s3', 'minio']);

it('migra copias verificadas, detecta conflictos y reconcilia cambios externos sin mezclar empresas', function () {
    $proveedor = new class implements ProveedorDocumental
    {
        public array $archivos = [];

        public int $pagina = 100;

        public bool $aplazarContinuacion = false;

        public function escribir(string $ruta, $flujo): void
        {
            if (isset($this->archivos[$ruta])) {
                throw new ErrorAlmacen('conflicto');
            }
            $this->archivos[$ruta] = stream_get_contents($flujo);
        }

        public function leer(string $ruta)
        {
            return isset($this->archivos[$ruta]) ? Utils::streamFor($this->archivos[$ruta])->detach() : null;
        }

        public function borrar(string $ruta): void
        {
            unset($this->archivos[$ruta]);
        }

        public function listar(string $prefijo, ?string $cursor): array
        {
            $cambios = [];
            foreach ($this->archivos as $ruta => $contenido) {
                if (str_starts_with($ruta, $prefijo.'/')) {
                    $cambios[$ruta] = hash('sha256', $contenido);
                }
            }

            if ($cursor !== null && $this->aplazarContinuacion) {
                throw new ErrorAlmacen('limite_api', 120);
            }
            $desde = (int) $cursor;
            $siguiente = $desde + $this->pagina;
            $mas = $siguiente < count($cambios);

            return ['cambios' => array_slice($cambios, $desde, $this->pagina, true), 'cursor' => $mas ? (string) $siguiente : null, 'mas' => $mas];
        }
    };
    $fabrica = new class($proveedor) extends FabricaAlmacenes
    {
        public function __construct(private readonly ProveedorDocumental $remoto) {}

        public function crear(int $empresa, string $tipo, array $datos): ProveedorDocumental
        {
            return $this->remoto;
        }
    };
    app()->instance(FabricaAlmacenes::class, $fabrica);
    $empresa = $this->empresa->id;
    $original = 'Contenido local verificable';
    $this->post($this->base.'/cargas', ['archivos' => [UploadedFile::fake()->createWithContent('local.txt', $original)]])->assertSessionHasNoErrors();
    $nodo = DB::table('documentos_nodos')->where(['empresa_id' => $empresa, 'nombre' => 'local.txt'])->sole();
    $ruta = $fabrica->prefijo($empresa).'/'.$nodo->blob_id;
    $this->post($this->panel.'/conectar', ['tipo' => 's3', 'contenedor' => 'bucket-simulado', 'region' => 'us-east-1', 'clave' => Str::random(24), 'secreto' => Str::random(36)])->assertSessionHasNoErrors();
    $proveedor->archivos[$ruta] = 'Reemplazo ajeno';
    $this->post($this->panel.'/operar', ['tipo' => 's3', 'operacion' => 'migrar'])->assertSessionHasNoErrors();
    expect($fabrica->principal($empresa))->toBe('local');
    $this->assertDatabaseHas('documentos_operaciones_almacen', ['empresa_id' => $empresa, 'operacion' => 'migrar', 'resultado' => 'conflicto']);
    unset($proveedor->archivos[$ruta]);
    $this->post($this->panel.'/operar', ['tipo' => 's3', 'operacion' => 'migrar'])->assertSessionHasNoErrors();
    expect($fabrica->principal($empresa))->toBe('s3')->and($fabrica->principal($this->otra->id))->toBe('local');
    expect($this->get($this->base.'/'.$nodo->id.'/descargar')->assertOk()->streamedContent())->toBe($original);
    $this->post($this->panel.'/operar', ['tipo' => 's3', 'operacion' => 'desconectar'])->assertSessionHasErrors('almacenamiento');

    $gestion = app(GestionAlmacenes::class);
    $externo = $fabrica->prefijo($empresa).'/externo.txt';
    $proveedor->archivos[$externo] = 'Archivo externo por revisar';
    $proveedor->archivos[$fabrica->prefijo($this->otra->id).'/ajeno.txt'] = 'Archivo de otra empresa';
    $proveedor->archivos[$ruta] = 'Modificado sin identidad individual';
    $proveedor->pagina = 1;
    $gestion->sincronizar($empresa);
    $proveedor->aplazarContinuacion = true;
    $gestion->sincronizar($empresa);
    $this->assertDatabaseHas('documentos_operaciones_almacen', ['empresa_id' => $empresa, 'operacion' => 'sincronizar', 'resultado' => 'limite_api']);
    expect($fabrica->configuracion($empresa, 's3')->value('exploracion'))->not->toBeNull();
    $proveedor->aplazarContinuacion = false;
    $gestion->sincronizar($empresa, true);
    $this->assertDatabaseCount('documentos_hallazgos', 1);
    $this->travel(121)->seconds();
    $gestion->sincronizar($empresa);
    $proveedor->pagina = 100;
    $this->get($this->base.'/'.$nodo->id.'/descargar')->assertConflict();
    $this->assertDatabaseHas('documentos_hallazgos', ['empresa_id' => $empresa, 'ruta' => $ruta, 'estado' => 'modificado', 'origen' => 'externo', 'identidad' => 'no_disponible']);
    $this->assertDatabaseCount('documentos_hallazgos', 2);
    $hallazgo = $gestion->hallazgos($empresa, 's3')->where('ruta', $externo)->sole();
    $this->post($this->panel.'/operar', ['tipo' => 's3', 'operacion' => 'importar', 'hallazgo' => $hallazgo->id, 'nombre' => 'importado.txt'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('documentos_nodos', ['empresa_id' => $empresa, 'nombre' => 'importado.txt']);

    unset($proveedor->archivos[$ruta]);
    $this->travel(301)->seconds();
    $gestion->sincronizar($empresa);
    $hallazgo = $gestion->hallazgos($empresa, 's3')->where('ruta', $ruta)->sole();
    expect($hallazgo->estado)->toBe('ausente');
    $this->post($this->panel.'/operar', ['tipo' => 's3', 'operacion' => 'restaurar', 'hallazgo' => $hallazgo->id, 'origen' => 'local'])->assertSessionHasNoErrors();
    expect($proveedor->archivos[$ruta])->toBe($original);
});

it('acepta eventos de objetos autenticados y limita su alcance al bucket y prefijo activos', function () {
    Queue::fake();
    $empresa = $this->empresa->id;
    $token = Str::random(40);
    config(['documentos.objetos_webhook_token' => $token]);
    DB::table('documentos_almacenes_principales')->insert(['empresa_id' => $empresa, 'tipo' => 'minio']);
    DB::table('documentos_almacenes')->insert(['empresa_id' => $empresa, 'tipo' => 'minio', 'credenciales' => encrypt(['contenedor' => 'bucket-controlado'])]);
    $ruta = "/integraciones/objetos/minio/{$empresa}/webhook";
    $evento = fn (string $bucket, int $id) => ['Records' => [['s3' => [
        'bucket' => ['name' => $bucket], 'object' => ['key' => urlencode("empresas/{$id}/documentos/blobs/ejemplo.txt")],
    ]]]];
    $this->postJson($ruta, $evento('bucket-controlado', $empresa))->assertForbidden();
    $this->postJson($ruta, $evento('bucket-aparte', $empresa), ['Authorization' => 'Bearer '.$token])->assertNoContent();
    $this->postJson($ruta, $evento('bucket-controlado', $this->otra->id), ['Authorization' => 'Bearer '.$token])->assertNoContent();
    Queue::assertNothingPushed();
    $this->postJson($ruta, $evento('bucket-controlado', $empresa), ['Authorization' => 'Bearer '.$token])->assertNoContent();
    Queue::assertPushed(SincronizarAlmacen::class, fn ($trabajo) => $trabajo->empresa === $empresa && $trabajo->notificado);
});

it('conserva una cuenta externa informada por Dropbox y descarta la cuenta corporativa como identidad individual', function () {
    $empresa = $this->empresa->id;
    $prefijo = "/empresas/{$empresa}/documentos/blobs/";
    $corporativa = 'dbid:cuenta_corporativa';
    $externa = 'dbid:cuenta_externa';
    config(['documentos.dropbox.clave' => Str::random(15), 'documentos.dropbox.secreto' => Str::random(30)]);
    DB::table('documentos_almacenes_principales')->insert(['empresa_id' => $empresa, 'tipo' => 'dropbox']);
    DB::table('documentos_almacenes')->insert(['empresa_id' => $empresa, 'tipo' => 'dropbox',
        'credenciales' => encrypt(['renovacion' => Str::random(24)]), 'cuenta' => $corporativa]);
    Http::preventStrayRequests();
    Http::fake([
        'api.dropboxapi.com/oauth2/token' => Http::response(['access_token' => Str::random(24), 'expires_in' => 3600]),
        'api.dropboxapi.com/2/files/list_folder' => Http::response(['has_more' => false, 'cursor' => 'cursor-activo', 'entries' => [
            ['.tag' => 'file', 'path_lower' => $prefijo.'corporativo.txt', 'id' => 'id:corporativo', 'rev' => '1', 'sharing_info' => ['modified_by' => $corporativa]],
            ['.tag' => 'file', 'path_lower' => $prefijo.'externo.txt', 'id' => 'id:externo', 'rev' => '2', 'sharing_info' => ['modified_by' => $externa]],
            ['.tag' => 'file', 'path_lower' => $prefijo.'sin-identidad.txt', 'id' => 'id:sin-identidad', 'rev' => '3'],
        ]]),
    ]);
    app(GestionAlmacenes::class)->sincronizar($empresa);
    $this->assertDatabaseHas('documentos_operaciones_almacen', ['empresa_id' => $empresa, 'ruta' => ltrim($prefijo, '/').'corporativo.txt',
        'operacion' => 'cambio_externo', 'identidad' => 'no_disponible', 'autor_externo' => null]);
    $this->assertDatabaseHas('documentos_hallazgos', ['empresa_id' => $empresa, 'ruta' => ltrim($prefijo, '/').'externo.txt',
        'origen' => 'externo', 'identidad' => 'cuenta_dropbox', 'autor_externo' => $externa]);
    $this->assertDatabaseHas('documentos_hallazgos', ['empresa_id' => $empresa, 'ruta' => ltrim($prefijo, '/').'sin-identidad.txt',
        'identidad' => 'no_disponible', 'autor_externo' => null]);
});
