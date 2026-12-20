<?php

return [
    'estados' => ['borrador', 'en revisión', 'aprobado', 'vigente', 'obsoleto', 'archivado'],
    'dropbox' => ['clave' => env('DOCUMENTOS_DROPBOX_CLAVE'), 'secreto' => env('DOCUMENTOS_DROPBOX_SECRETO')],
    'minio' => ['endpoint' => env('DOCUMENTOS_MINIO_ENDPOINT')],
    'objetos_webhook_token' => env('DOCUMENTOS_OBJETOS_WEBHOOK_TOKEN'),
    'disco' => env('DOCUMENTOS_DISCO', 'documentos'),
    'cuota_bytes' => (int) env('DOCUMENTOS_CUOTA_BYTES', 1073741824),
    'maximo_kb' => (int) env('DOCUMENTOS_MAXIMO_KB', 20480),
    'cuarentena' => (bool) env('DOCUMENTOS_CUARENTENA', false),
    'analizador' => [
        'activo' => (bool) env('DOCUMENTOS_ESCANEO_AUTOMATICO', false),
        'ejecutable' => env('DOCUMENTOS_CLAMSCAN', 'clamscan'),
        'tiempo' => (int) env('DOCUMENTOS_ESCANEO_TIMEOUT', 60),
    ],
    'tipos' => [
        'application/pdf' => ['pdf'],
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/webp' => ['webp'],
        'text/plain' => ['txt', 'csv', 'md'],
        'text/csv' => ['csv'],
        'application/zip' => ['zip', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'application/vnd.oasis.opendocument.presentation' => ['odp'],
    ],
    'vista_previa' => ['image/png', 'image/jpeg', 'image/webp', 'text/plain', 'text/csv'],
];
