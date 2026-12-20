<?php

namespace App\Modules\Documentos\Infraestructura;

use App\Modules\Documentos\Aplicacion\ProveedorDocumental;
use Aws\Exception\AwsException;
use Aws\S3\S3ClientInterface;
use GuzzleHttp\Psr7\StreamWrapper;

class ProveedorS3 implements ProveedorDocumental
{
    public function __construct(private readonly S3ClientInterface $cliente, private readonly string $contenedor) {}

    public function escribir(string $ruta, $flujo): void
    {
        $this->operar('PutObject', ['Key' => $ruta, 'Body' => $flujo, 'IfNoneMatch' => '*']);
    }

    public function leer(string $ruta)
    {
        $objeto = $this->operar('GetObject', ['Key' => $ruta, '@http' => ['stream' => true]]);

        return $objeto ? StreamWrapper::getResource($objeto['Body']) : null;
    }

    public function borrar(string $ruta): void
    {
        $this->operar('DeleteObject', ['Key' => $ruta]);
    }

    public function listar(string $prefijo, ?string $cursor): array
    {
        $pagina = $this->operar('ListObjectsV2', ['Prefix' => $prefijo.'/', 'MaxKeys' => 25]
            + ($cursor === null ? [] : ['ContinuationToken' => $cursor]));

        $cambios = [];
        foreach ($pagina['Contents'] ?? [] as $objeto) {
            $cambios[$objeto['Key']] = hash('sha256', json_encode([$objeto['ETag'], $objeto['Size'], $objeto['LastModified'] instanceof \DateTimeInterface ? $objeto['LastModified']->format(DATE_ATOM) : $objeto['LastModified']], JSON_THROW_ON_ERROR));
        }

        return [
            'cambios' => $cambios,
            'cursor' => $pagina['NextContinuationToken'] ?? null,
            'mas' => (bool) ($pagina['IsTruncated'] ?? false),
        ];
    }

    private function operar(string $operacion, array $datos)
    {
        try {
            return $this->cliente->execute($this->cliente->getCommand($operacion, ['Bucket' => $this->contenedor] + $datos));
        } catch (AwsException $error) {
            $estado = $error->getStatusCode();
            if ($operacion === 'GetObject' && ($error->getAwsErrorCode() === 'NoSuchKey' || ($estado === 404 && $error->getAwsErrorCode() === null))) {
                return null;
            }
            if (in_array($estado, [409, 412], true)) {
                throw new ErrorAlmacen('conflicto');
            }
            $transitorio = $estado === null || $estado === 429 || $estado >= 500 || $error->getAwsErrorCode() === 'SlowDown';
            $espera = (int) ($error->getResponse()?->getHeaderLine('Retry-After') ?? 0);
            throw new ErrorAlmacen($transitorio ? 'temporal' : 'operacion_rechazada', $transitorio ? max(60, $espera) : 0);
        }
    }
}
