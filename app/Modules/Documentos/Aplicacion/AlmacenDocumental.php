<?php

namespace App\Modules\Documentos\Aplicacion;

use Symfony\Component\HttpFoundation\StreamedResponse;

interface AlmacenDocumental
{
    /** @param resource $flujo */
    public function guardar(int $empresa, string $blob, $flujo): void;

    public function huella(int $empresa, string $blob): string;

    public function texto(int $empresa, string $blob, int $limite): string;

    public function retiro(int $empresa, string $blob): callable;

    public function respuesta(int $empresa, string $blob, string $nombre, string $mime, bool $previa): StreamedResponse;
}
