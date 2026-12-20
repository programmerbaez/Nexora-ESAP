<?php

namespace App\Core\Auditoria;

enum AccionAuditoria: string
{
    case Creacion = 'creacion';
    case Modificacion = 'modificacion';
    case Eliminacion = 'eliminacion';
    case Restauracion = 'restauracion';
    case Aprobacion = 'aprobacion';
    case Descarga = 'descarga';
    case Movimiento = 'movimiento';
    case CambioPermisos = 'cambio-permisos';
    case Acceso = 'acceso';
    case Exportacion = 'exportacion';
    case Retencion = 'retencion';
}
