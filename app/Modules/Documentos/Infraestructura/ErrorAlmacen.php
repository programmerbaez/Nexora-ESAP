<?php

namespace App\Modules\Documentos\Infraestructura;

use RuntimeException;

final class ErrorAlmacen extends RuntimeException
{
    public function __construct(public readonly string $motivo, public readonly int $espera = 0)
    {
        parent::__construct('Operación de almacenamiento fallida: '.$motivo);
    }
}
