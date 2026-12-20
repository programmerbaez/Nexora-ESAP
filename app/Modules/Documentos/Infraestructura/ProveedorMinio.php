<?php

namespace App\Modules\Documentos\Infraestructura;

use Aws\S3\S3Client;

final class ProveedorMinio extends ProveedorS3
{
    public static function conectar(array $opciones, string $contenedor, string $endpoint): self
    {
        return new self(new S3Client($opciones + [
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => true,
        ]), $contenedor);
    }
}
