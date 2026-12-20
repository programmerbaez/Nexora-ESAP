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
        'membresia' => ['user_id' => 'id', 'rol' => 'rol', 'revocada' => 'booleano', 'cargo_id' => 'id'],
        'logo' => ['configurado' => 'booleano'],
        'exportacion' => ['estado' => 'estado'],
        'retencion' => ['dias' => 'id'],
    ],
    'motivos' => [
        'incorporacion', 'administracion', 'asignacion', 'revocacion', 'reactivacion',
        'consulta', 'solicitud', 'procesamiento', 'retencion', 'correccion',
        'aprobacion', 'traslado', 'restauracion', 'eliminacion',
    ],
];
