<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\ProveedorDocumental;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class ProveedorDropbox implements ProveedorDocumental
{
    public function __construct(private readonly string $renovacion, private readonly string $conexion) {}

    public static function token(array $datos): array
    {
        return self::enviar(fn () => Http::asForm()->withBasicAuth(config('documentos.dropbox.clave'), config('documentos.dropbox.secreto'))
            ->connectTimeout(5)->timeout(20)->withoutRedirecting()
            ->post('https://api.dropboxapi.com/oauth2/token', $datos))->json();
    }

    public function escribir(string $ruta, $flujo): void
    {
        if (fstat($flujo)['size'] > 150000000) {
            throw new ErrorAlmacen('tamano_invalido');
        }
        $this->contenido('upload', ['path' => '/'.$ruta, 'mode' => 'add', 'autorename' => false, 'strict_conflict' => true], $flujo);
    }

    public function leer(string $ruta)
    {
        $respuesta = $this->contenido('download', ['path' => '/'.$ruta]);

        return $respuesta === null ? null : StreamWrapper::getResource($respuesta->toPsrResponse()->getBody());
    }

    public function borrar(string $ruta): void
    {
        $entrada = $this->rpc('files/get_metadata', ['path' => '/'.$ruta], aceptarAusencia: true);
        if (($entrada['.tag'] ?? null) === 'file') {
            $this->rpc('files/delete_v2', ['path' => '/'.$ruta, 'parent_rev' => $entrada['rev']], aceptarAusencia: true);
        }
    }

    public function revocar(): void
    {
        try {
            $this->rpc('auth/token/revoke');
        } catch (ErrorAlmacen $error) {
            if ($error->motivo !== 'concesion_revocada') {
                throw $error;
            }
        }
        Cache::forget($this->conexion.':token');
    }

    public function listar(string $prefijo, ?string $cursor): array
    {
        $respuesta = $cursor === null
            ? $this->rpc('files/list_folder', ['path' => '', 'recursive' => true, 'limit' => 25])
            : $this->rpc('files/list_folder/continue', ['cursor' => $cursor]);
        $cambios = [];
        $autores = [];
        foreach ($respuesta['entries'] as $entrada) {
            $ruta = ltrim($entrada['path_lower'], '/');
            if (str_starts_with($ruta, $prefijo.'/') && in_array($entrada['.tag'], ['file', 'deleted'], true)) {
                $cambios[$ruta] = $entrada['.tag'] === 'file' ? hash('sha256', $entrada['id'].':'.$entrada['rev']) : null;
                $autor = $entrada['sharing_info']['modified_by'] ?? null;
                if ($entrada['.tag'] === 'file' && is_string($autor) && preg_match('/^dbid:[a-zA-Z0-9_-]{1,128}$/D', $autor)) {
                    $autores[$ruta] = $autor;
                } else {
                    unset($autores[$ruta]);
                }
            } elseif ($entrada['.tag'] === 'deleted' && ($ruta === $prefijo || str_starts_with($prefijo, $ruta.'/'))) {
                throw new ErrorAlmacen('cursor_reiniciado');
            }
        }

        return ['cambios' => $cambios, 'cursor' => $respuesta['cursor'], 'mas' => $respuesta['has_more']]
            + ($autores === [] ? [] : ['autores' => $autores]);
    }

    private function rpc(string $operacion, ?array $datos = null, bool $aceptarAusencia = false): ?array
    {
        return $this->peticion(function ($http) use ($operacion, $datos) {
            if ($datos !== null) {
                $http->withBody(json_encode($datos, JSON_THROW_ON_ERROR), 'application/json');

                return $http->post('https://api.dropboxapi.com/2/'.$operacion);
            }

            return $http->send('POST', 'https://api.dropboxapi.com/2/'.$operacion);
        }, $aceptarAusencia)?->json();
    }

    private function contenido(string $operacion, array $datos, $flujo = null): ?Response
    {
        return $this->peticion(function ($http) use ($operacion, $datos, $flujo) {
            $http->withHeaders(['Dropbox-API-Arg' => json_encode($datos, JSON_THROW_ON_ERROR)]);
            if ($flujo !== null) {
                $http->withBody($flujo, 'application/octet-stream');
            } else {
                return $http->withOptions(['stream' => true, 'read_timeout' => 15])->send('POST', 'https://content.dropboxapi.com/2/files/'.$operacion);
            }

            return $http->post('https://content.dropboxapi.com/2/files/'.$operacion);
        }, $operacion === 'download');
    }

    private function peticion(callable $enviar, bool $aceptarAusencia): ?Response
    {
        $restante = (int) Cache::get($this->conexion.':limite', 0) - now()->timestamp;
        if ($restante > 0) {
            throw new ErrorAlmacen('limite_api', $restante);
        }
        try {
            $token = $this->acceso();

            return self::enviar(fn () => $enviar(Http::withToken($token)->connectTimeout(5)->timeout(30)->withoutRedirecting()), $aceptarAusencia);
        } catch (ErrorAlmacen $error) {
            if ($error->motivo === 'limite_api') {
                Cache::put($this->conexion.':limite', now()->timestamp + $error->espera, $error->espera);
            }
            if ($error->motivo === 'autorizacion') {
                Cache::forget($this->conexion.':token');
            }
            throw $error;
        }
    }

    private function acceso(): string
    {
        $clave = $this->conexion.':token';
        $vigente = Cache::get($clave);
        if ($vigente !== null) {
            return decrypt($vigente);
        }

        try {
            return Cache::lock($clave.':renovar', 25)->block(5, function () use ($clave) {
                if (($vigente = Cache::get($clave)) !== null) {
                    return decrypt($vigente);
                }
                $token = self::token(['grant_type' => 'refresh_token', 'refresh_token' => $this->renovacion]);
                Cache::put($clave, encrypt($token['access_token']), max(1, (int) $token['expires_in'] - 60));

                return $token['access_token'];
            });
        } catch (LockTimeoutException) {
            throw new ErrorAlmacen('temporal', 10);
        }
    }

    private static function enviar(callable $enviar, bool $aceptarAusencia = false): ?Response
    {
        try {
            $respuesta = $enviar();
        } catch (ConnectionException) {
            throw new ErrorAlmacen('temporal', 60);
        }
        if ($respuesta->successful()) {
            return $respuesta;
        }
        if ($respuesta->status() === 429) {
            throw new ErrorAlmacen('limite_api', max(1, (int) ($respuesta->header('Retry-After') ?: 60)));
        }
        if ($respuesta->serverError()) {
            throw new ErrorAlmacen('temporal', 60);
        }
        if ($respuesta->status() === 409) {
            $detalle = $respuesta->json('error', []);
            $etiqueta = $detalle['.tag'] ?? null;
            if ($aceptarAusencia && in_array($etiqueta, ['path', 'path_lookup'], true) && ($detalle[$etiqueta]['.tag'] ?? null) === 'not_found') {
                return null;
            }
            throw new ErrorAlmacen($etiqueta === 'reset' ? 'cursor_reiniciado' : 'conflicto');
        }
        if ($respuesta->status() === 400 && $respuesta->json('error') === 'invalid_grant') {
            throw new ErrorAlmacen('concesion_revocada');
        }
        throw new ErrorAlmacen($respuesta->status() === 401 ? 'autorizacion' : 'operacion_rechazada');
    }
}
