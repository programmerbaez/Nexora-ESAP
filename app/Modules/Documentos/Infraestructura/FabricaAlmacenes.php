<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\ProveedorDocumental;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\DB;

class FabricaAlmacenes
{
    public function principal(int $empresa): string
    {
        return DB::table('documentos_almacenes_principales')->where('empresa_id', $empresa)->value('tipo') ?? 'local';
    }

    public function configuracion(int $empresa, string $tipo)
    {
        return DB::table('documentos_almacenes')->where(['empresa_id' => $empresa, 'tipo' => $tipo]);
    }

    public function resolver(int $empresa, string $tipo): ProveedorDocumental
    {
        if ($tipo === 'local') {
            return new ProveedorLocal;
        }
        $cifrado = $this->configuracion($empresa, $tipo)->value('credenciales');
        if ($cifrado === null) {
            throw new ErrorAlmacen('sin_conexion');
        }

        return $this->crear($empresa, $tipo, decrypt($cifrado));
    }

    public function crear(int $empresa, string $tipo, array $datos): ProveedorDocumental
    {
        if ($tipo === 'dropbox') {
            return new ProveedorDropbox($datos['renovacion'], "documentos:dropbox:{$empresa}:".hash('sha256', $datos['renovacion']));
        }
        $opciones = [
            'version' => 'latest',
            'region' => $datos['region'],
            'credentials' => ['key' => $datos['clave'], 'secret' => $datos['secreto']],
            'http' => ['connect_timeout' => 5, 'timeout' => 30, 'read_timeout' => 15, 'allow_redirects' => false],
            'retries' => 1,
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
        ];
        if ($tipo === 'minio') {
            $endpoint = config('documentos.minio.endpoint') ?: throw new ErrorAlmacen('sin_endpoint');
            $url = parse_url($endpoint);
            $esquemas = app()->environment('local', 'testing') ? ['http', 'https'] : ['https'];
            if (! $url || empty($url['host']) || ! in_array($url['scheme'] ?? null, $esquemas, true)
                || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($url))) {
                throw new ErrorAlmacen('endpoint_invalido');
            }

            return ProveedorMinio::conectar($opciones, $datos['contenedor'], $endpoint);
        }

        return new ProveedorS3(new S3Client($opciones), $datos['contenedor']);
    }

    public function prefijo(int $empresa): string
    {
        return "empresas/{$empresa}/documentos/blobs";
    }
}
