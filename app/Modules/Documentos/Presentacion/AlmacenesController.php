<?php

namespace App\Modules\Documentos\Presentacion;

use App\Core\Auditoria\ContextoAuditoria;
use App\Modules\Documentos\Aplicacion\AccesoDocumental;
use App\Modules\Documentos\Aplicacion\GestionAlmacenes;
use App\Modules\Documentos\Infraestructura\ErrorAlmacen;
use App\Modules\Documentos\Infraestructura\FabricaAlmacenes;
use App\Modules\Documentos\Infraestructura\ProveedorDropbox;
use App\Modules\Documentos\Trabajo\MigrarAlmacen;
use App\Modules\Documentos\Trabajo\SincronizarAlmacen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class AlmacenesController
{
    public function __construct(private readonly GestionAlmacenes $gestion, private readonly FabricaAlmacenes $fabrica) {}

    public function index(Request $request, int $empresa)
    {
        $this->autorizar($request);
        $principal = $this->fabrica->principal($empresa);

        return Inertia::render('documentos/almacenamiento', [
            'empresa' => $request->attributes->get('membresiaValidada')->empresa->only('id', 'nombre'),
            'principal' => $principal,
            'conectados' => DB::table('documentos_almacenes')->where('empresa_id', $empresa)->orderBy('tipo')->pluck('tipo'),
            'dropboxDisponible' => filled(config('documentos.dropbox.clave')) && filled(config('documentos.dropbox.secreto')),
            'minioDisponible' => filled(config('documentos.minio.endpoint')),
            'hallazgos' => $this->gestion->hallazgos($empresa, $principal)->whereNotIn('estado', ['verificado', 'retirado', 'retirado_erp', 'importado'])
                ->latest('updated_at')->orderByDesc('id')->paginate(30, ['id', 'ruta', 'estado', 'origen', 'identidad', 'autor_externo', 'updated_at']),
            'operaciones' => DB::table('documentos_operaciones_almacen')->where('empresa_id', $empresa)
                ->orderByDesc('id')->limit(20)->get(['tipo', 'operacion', 'resultado', 'usuario_id', 'created_at', 'ruta', 'identidad', 'autor_externo']),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function conectar(Request $request, int $empresa)
    {
        $usuario = $this->autorizar($request);
        $datos = $request->validate([
            'tipo' => ['required', 'in:s3,minio'],
            'contenedor' => ['required', 'regex:/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D'],
            'region' => ['required', 'regex:/^[a-z0-9-]{3,40}$/D'],
            'clave' => ['required', 'string', 'max:256'],
            'secreto' => ['required', 'string', 'max:1024'],
        ]);
        $tipo = $datos['tipo'];
        unset($datos['tipo']);
        $this->configurar($empresa, $usuario, $tipo, 'conectar', fn () => $this->gestion->conectar($empresa, $tipo, $datos));

        return back()->with('status', 'Conexión verificada y guardada.');
    }

    public function iniciarDropbox(Request $request, int $empresa)
    {
        $usuario = $this->autorizar($request);
        abort_unless(config('documentos.dropbox.clave') && config('documentos.dropbox.secreto'), 404);
        $estado = Str::random(64);
        $verificador = Str::random(64);
        $request->session()->put('documentos.dropbox', compact('empresa', 'usuario', 'estado', 'verificador') + ['vence' => now()->addMinutes(10)->timestamp]);
        $url = 'https://www.dropbox.com/oauth2/authorize?'.http_build_query([
            'client_id' => config('documentos.dropbox.clave'),
            'redirect_uri' => $this->retornoDropbox($empresa),
            'response_type' => 'code',
            'token_access_type' => 'offline',
            'state' => $estado,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'scope' => 'files.content.read files.content.write files.metadata.read',
        ], encoding_type: PHP_QUERY_RFC3986);

        return Inertia::location($url);
    }

    public function regresarDropbox(Request $request, int $empresa)
    {
        $usuario = $this->autorizar($request);
        $sesion = $request->session()->pull('documentos.dropbox');
        $estado = $request->query('state');
        abort_unless(is_string($estado) && $sesion && $sesion['empresa'] === $empresa && $sesion['usuario'] === $usuario
            && $sesion['vence'] >= now()->timestamp && hash_equals($sesion['estado'], $estado), 403);
        $codigo = $request->query('code');
        $destino = redirect()->route('empresas.documentos.almacenes.index', $empresa);
        if (! is_string($codigo) || $codigo === '' || strlen($codigo) > 4096) {
            $this->gestion->registrar($empresa, 'dropbox', 'conectar', 'operacion_rechazada', $usuario);

            return $destino->withErrors(['almacenamiento' => 'Dropbox no completó la autorización.']);
        }
        try {
            $this->gestion->administrar($empresa, $usuario, 'dropbox', 'conectar', function () use ($empresa, $codigo, $sesion) {
                $token = ProveedorDropbox::token([
                    'grant_type' => 'authorization_code', 'code' => $codigo, 'code_verifier' => $sesion['verificador'],
                    'redirect_uri' => $this->retornoDropbox($empresa),
                ]);
                if (empty($token['refresh_token']) || empty($token['account_id'])) {
                    throw new ErrorAlmacen('autorizacion');
                }
                $this->gestion->conectar($empresa, 'dropbox', ['renovacion' => $token['refresh_token']], $token['account_id']);
            });
        } catch (ErrorAlmacen $error) {
            return $destino->withErrors(['almacenamiento' => $this->mensaje($error)]);
        }

        return $destino->with('status', 'Integración corporativa de Dropbox conectada.');
    }

    public function operar(Request $request, int $empresa)
    {
        $usuario = $this->autorizar($request);
        $datos = $request->validate([
            'tipo' => ['required', 'in:local,dropbox,s3,minio'],
            'operacion' => ['required', 'in:validar,desconectar,migrar,sincronizar,restaurar,importar'],
            'origen' => ['required_if:operacion,restaurar', 'nullable', 'in:local,dropbox,s3,minio'],
            'hallazgo' => ['required_if:operacion,restaurar,importar', 'nullable', 'integer', 'min:1'],
            'nombre' => ['required_if:operacion,importar', 'nullable', 'string', 'max:180', 'regex:~^[^/\\\\]+$~D'],
        ]);
        $tipo = $datos['tipo'];
        $operacion = $datos['operacion'];

        match ($operacion) {
            'validar' => $this->configurar($empresa, $usuario, $tipo, $operacion, fn () => $this->gestion->validar($empresa, $tipo)),
            'desconectar' => $tipo === 'local' ? abort(422) : $this->configurar($empresa, $usuario, $tipo, $operacion, fn () => $this->gestion->desconectar($empresa, $tipo)),
            'migrar' => $this->configurar($empresa, $usuario, $tipo, 'solicitar_migracion', function () use ($empresa, $usuario, $tipo) {
                $this->fabrica->resolver($empresa, $tipo);
                MigrarAlmacen::dispatch($empresa, $usuario, $tipo, $this->fabrica->principal($empresa))->afterCommit();
            }),
            'sincronizar' => SincronizarAlmacen::dispatch($empresa, true),
            'importar' => $this->configurar($empresa, $usuario, $tipo, $operacion, function () use ($request, $empresa, $tipo, $datos) {
                $membresia = $request->attributes->get('membresiaValidada');
                $departamento = $membresia->cargo?->departamento;
                $contexto = ContextoAuditoria::web($request, $empresa, $departamento?->planta?->sede_id, $departamento?->id);
                $this->gestion->importar($empresa, $tipo, (int) $datos['hallazgo'], $datos['nombre'], new AccesoDocumental($membresia), $contexto);
            }),
            'restaurar' => $this->configurar($empresa, $usuario, $tipo, $operacion,
                fn () => $this->gestion->restaurarAusente($empresa, $tipo, (int) $datos['hallazgo'], $datos['origen'])),
        };

        return back()->with('status', match ($operacion) {
            'migrar', 'sincronizar' => 'Solicitud enviada a la cola.',
            'validar' => 'La conexión permite listar, guardar, leer y retirar archivos.',
            'desconectar' => 'Proveedor desconectado.',
            'importar' => 'Archivo externo importado como documento nuevo.',
            'restaurar' => 'Contenido restaurado y verificado.',
        });
    }

    private function retornoDropbox(int $empresa): string
    {
        return rtrim(config('app.url'), '/').route('empresas.documentos.almacenes.dropbox.regreso', $empresa, absolute: false);
    }

    private function autorizar(Request $request): int
    {
        $membresia = $request->attributes->get('membresiaValidada');
        $this->gestion->autorizar($membresia->empresa, $request->user()->id);

        return $request->user()->id;
    }

    private function configurar(int $empresa, int $usuario, string $tipo, string $operacion, callable $accion): void
    {
        try {
            $this->gestion->administrar($empresa, $usuario, $tipo, $operacion, $accion);
        } catch (ErrorAlmacen $error) {
            throw ValidationException::withMessages(['almacenamiento' => $this->mensaje($error)]);
        }
    }

    private function mensaje(ErrorAlmacen $error): string
    {
        return match ($error->motivo) {
            'proveedor_principal' => 'Migra a otro proveedor antes de desconectar el principal.',
            'ubicacion_distinta' => 'La renovación exige la misma cuenta de Dropbox o el mismo bucket y región.',
            'cuenta_ya_vinculada' => 'Esta cuenta corporativa de Dropbox ya está vinculada a otra empresa.',
            'limite_api', 'temporal' => 'El proveedor está limitando o aplazando la operación. Intenta más tarde.',
            'conflicto' => 'El proveedor contiene una copia distinta o incompatible.',
            default => 'No se pudo completar la operación de almacenamiento. Consulta el historial.',
        };
    }
}
