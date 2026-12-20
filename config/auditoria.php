<?php

return [
    'clave' => env('AUDITORIA_CLAVE'),
    'retencion_dias' => (int) env('AUDITORIA_RETENCION_DIAS', 365),
    'campos' => [
        'empresa' => ['pais' => 'paises', 'moneda' => 'monedas', 'idioma' => 'idiomas'],
        'sede' => [],
        'planta' => ['sede_id' => 'id'],
        'departamento' => ['planta_id' => 'id'],
        'centro-costo' => ['departamento_id' => 'id'],
        'cargo' => ['departamento_id' => 'id', 'dashboard_aprueba' => 'booleano'],
        'membresia' => ['user_id' => 'id', 'rol' => 'rol', 'revocada' => 'booleano', 'cargo_id' => 'id', 'roles_modulos' => 'roles-modulos'],
        'permiso-modulo' => ['rol' => 'rol-modulo'],
        'logo' => ['configurado' => 'booleano'],
        'exportacion' => ['estado' => 'estado'],
        'documento' => ['padre_id' => 'uuid', 'bytes' => 'id', 'cuota' => 'id', 'nivel' => 'documental', 'estado' => 'escaneo', 'user_id' => 'id', 'favorito' => 'booleano', 'version' => 'id', 'sha256' => 'sha256', 'estado_documental' => 'estado-documental', 'ruta_ids' => 'uuid-lista'],
        'contenido-documental' => ['estado' => 'escaneo', 'sha256' => 'sha256'],
        'plantilla' => ['version' => 'id'],
        'solicitud' => ['estado' => 'estado-aprobacion', 'paso' => 'id', 'decision' => 'decision-aprobacion'],
        'catalogo-operativo' => ['activo' => 'booleano'],
        'solicitud-compra' => ['estado' => 'estado-compra'],
        'movimiento-inventario' => ['saldo' => 'cantidad', 'reservada' => 'cantidad', 'tipo' => 'tipo-movimiento'],
        'retencion' => ['dias' => 'id'],
    ],
    'motivos' => [
        'incorporacion', 'administracion', 'asignacion', 'revocacion', 'reactivacion',
        'consulta', 'solicitud', 'procesamiento', 'retencion', 'correccion',
        'purga', 'escaneo', 'integridad', 'renombrado', 'aprobacion', 'traslado', 'restauracion', 'eliminacion',
    ],
];
