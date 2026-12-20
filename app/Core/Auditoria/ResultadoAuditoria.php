<?php

namespace App\Core\Auditoria;

enum ResultadoAuditoria: string
{
    case Exito = 'exito';
    case Denegado = 'denegado';
    case Error = 'error';
}
