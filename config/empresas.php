<?php

return [
    'modulos' => [
        'administracion' => 'Administración',
        'talento-humano' => 'Talento Humano',
        'produccion' => 'Producción',
        'calidad' => 'Calidad',
        'mantenimiento' => 'Mantenimiento',
        'sst' => 'SST',
        'ambiental' => 'Gestión ambiental',
        'inventarios' => 'Inventarios',
        'compras' => 'Compras',
        'finanzas' => 'Finanzas',
    ],
    'paises' => ['CO' => 'Colombia', 'EC' => 'Ecuador', 'PE' => 'Perú', 'MX' => 'México', 'CL' => 'Chile', 'ES' => 'España', 'US' => 'Estados Unidos'],
    'monedas' => ['COP' => 'Peso colombiano', 'USD' => 'Dólar estadounidense', 'PEN' => 'Sol peruano', 'MXN' => 'Peso mexicano', 'CLP' => 'Peso chileno', 'EUR' => 'Euro'],
    'idiomas' => ['es' => 'Español', 'es-CO' => 'Español (Colombia)', 'en' => 'Inglés'],
    'catalogos' => [
        'sedes' => ['etiqueta' => 'Sedes', 'relacion' => 'sedes', 'entidad' => 'sede'],
        'plantas' => ['etiqueta' => 'Plantas industriales', 'relacion' => 'plantas', 'entidad' => 'planta', 'padre' => 'sedes', 'campo' => 'sede_id'],
        'departamentos' => ['etiqueta' => 'Departamentos', 'relacion' => 'departamentos', 'entidad' => 'departamento', 'padre' => 'plantas', 'campo' => 'planta_id'],
        'centros-costos' => ['etiqueta' => 'Centros de costos', 'relacion' => 'centrosCostos', 'entidad' => 'centro-costo', 'padre' => 'departamentos', 'campo' => 'departamento_id'],
        'cargos' => ['etiqueta' => 'Cargos', 'relacion' => 'cargos', 'entidad' => 'cargo', 'padre' => 'departamentos', 'campo' => 'departamento_id'],
    ],
];
