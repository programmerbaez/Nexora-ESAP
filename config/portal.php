<?php

return [
    'nombre' => 'Nexora ERP',
    'version' => env('NEXORA_VERSION', '0.3.0'),
    'estado_desarrollo' => 'En desarrollo',
    'navegacion' => ['inicio', 'soluciones', 'modulos', 'industrias', 'acerca', 'documentacion'],
    'pie' => ['acerca', 'documentacion', 'privacidad', 'terminos'],
    'secciones_inicio' => ['capacidades', 'modulos', 'servicios', 'industrias', 'integracion', 'plataforma', 'seguridad', 'preguntas'],
    'paginas' => [
        'inicio' => ['ruta' => '/', 'titulo' => 'Inicio', 'seo' => 'ERP para la industria alimentaria', 'descripcion' => 'Conoce Nexora ERP, una plataforma en desarrollo para conectar las operaciones de la industria alimentaria colombiana.'],
        'soluciones' => ['ruta' => '/soluciones', 'titulo' => 'Soluciones', 'descripcion' => 'Conoce las capacidades previstas para conectar la gestión empresarial con las operaciones de planta.', 'secciones' => ['capacidades', 'servicios', 'integracion']],
        'modulos' => ['ruta' => '/modulos', 'titulo' => 'Módulos', 'descripcion' => 'Consulta el catálogo de módulos empresariales y su estado actual.', 'secciones' => ['modulos']],
        'industrias' => ['ruta' => '/industrias', 'titulo' => 'Industrias', 'descripcion' => 'Explora los sectores y procesos alimentarios contemplados en el diseño de la plataforma.', 'secciones' => ['industrias']],
        'acerca' => ['ruta' => '/acerca-de', 'titulo' => 'Acerca de', 'seo' => 'Acerca de Nexora ERP', 'descripcion' => 'Nexora ERP es un proyecto modular orientado a la industria alimentaria colombiana.', 'secciones' => ['seguridad'], 'bloques' => [
            ['titulo' => 'Propósito del proyecto', 'texto' => 'El proyecto busca conectar las áreas que reciben insumos, transforman productos, verifican calidad y administran la operación. El portal, la documentación y la demostración visual son públicos.'],
        ]],
        'documentacion' => ['ruta' => '/documentacion', 'titulo' => 'Documentación', 'descripcion' => 'Consulta el alcance actual, la guía de arranque y las preguntas frecuentes.', 'secciones' => ['preguntas'], 'bloques' => [
            ['titulo' => 'Explorar la plataforma', 'texto' => 'Revisa las soluciones, el catálogo y la vista previa. La etiqueta «En desarrollo» identifica cada capacidad prevista.'],
            ['titulo' => 'Ejecutar una copia local', 'texto' => 'Desde una copia del proyecto, ejecuta install.sh y start.sh en macOS o Linux, o install.ps1 y start.ps1 en Windows. Usa doctor para comprobar el entorno. Las instrucciones completas están en README.md, incluido en el código fuente.'],
        ], 'enlaces' => [
            ['etiqueta' => 'Consultar módulos', 'pagina' => 'modulos'],
            ['etiqueta' => 'Ver dashboard ilustrativo', 'pagina' => 'inicio', 'fragmento' => 'plataforma'],
        ]],
        'privacidad' => ['ruta' => '/privacidad', 'titulo' => 'Política de privacidad', 'descripcion' => 'Información sobre los datos técnicos que usa el portal público de Nexora ERP.', 'bloques' => [
            ['titulo' => 'Sesiones y preferencias', 'texto' => 'El portal utiliza una cookie para mantener la sesión técnica. Tu elección de tema se guarda en el navegador y puedes restablecerla borrando los datos de este sitio.'],
            ['titulo' => 'Datos del portal', 'texto' => 'La demostración usa datos ficticios. El portal público carece de formularios de captura y de rastreadores publicitarios integrados. La infraestructura del despliegue puede conservar registros técnicos de acceso.'],
            ['titulo' => 'Responsable del despliegue', 'texto' => 'Para consultas sobre privacidad y registros técnicos, comunícate por los canales oficiales de la entidad que administra esta instalación.'],
        ]],
        'terminos' => ['ruta' => '/terminos-de-uso', 'titulo' => 'Términos de uso', 'descripcion' => 'Condiciones de consulta del portal institucional y de su demostración.', 'bloques' => [
            ['titulo' => 'Uso informativo', 'texto' => 'Consulta el portal para conocer el proyecto y su estado. Las capacidades en desarrollo describen el alcance previsto, sujeto a cambios conforme avance la implementación.'],
            ['titulo' => 'Datos de demostración', 'texto' => 'Usa los ejemplos únicamente con fines ilustrativos. Evita introducir información personal, confidencial o de empresas en un entorno de demostración.'],
            ['titulo' => 'Operación del servicio', 'texto' => 'Las condiciones aplicables a una instalación empresarial deben definirse con la entidad que administra ese despliegue antes de operar con información real.'],
        ]],
        'acceso' => ['ruta' => '/iniciar-sesion', 'titulo' => 'Iniciar sesión', 'descripcion' => 'El inicio de sesión con credenciales está en desarrollo.', 'pendiente' => true, 'noindex' => true, 'enlaces' => [
            ['etiqueta' => 'Ver dashboard ilustrativo', 'pagina' => 'inicio', 'fragmento' => 'plataforma'],
        ]],
        'dashboard' => ['ruta' => '/dashboard', 'titulo' => 'Dashboard', 'descripcion' => 'Tu sesión permite acceder al espacio de trabajo. Las operaciones empresariales están en desarrollo.', 'noindex' => true],
    ],
    'hero' => [
        'sector' => 'ERP PARA LA INDUSTRIA ALIMENTARIA',
        'titulo' => 'Conecta tu empresa. Transforma tus operaciones.',
        'descripcion' => 'Nexora ERP es una plataforma en desarrollo para conectar la operación de planta y la gestión empresarial en la industria alimentaria colombiana.',
        'acciones' => [
            ['etiqueta' => 'Explorar soluciones', 'pagina' => 'inicio', 'fragmento' => 'soluciones'],
            ['etiqueta' => 'Conocer plataforma', 'pagina' => 'inicio', 'fragmento' => 'plataforma'],
        ],
        'imagen' => [
            'ruta' => '/imagenes/planta-alimentaria-1440.webp',
            'compacta' => '/imagenes/planta-alimentaria-640.webp',
            'tamanos' => '(min-width: 1312px) 580px, (min-width: 1024px) 46vw, 94vw',
            'alt' => 'Dos técnicos inspeccionan una línea de envasado en una planta de alimentos.',
            'credito' => 'Imagen ilustrativa generada con IA.',
        ],
    ],
    'secciones' => [
        'capacidades' => ['id' => 'soluciones', 'titulo' => 'Una plataforma para toda la operación', 'descripcion' => 'Capacidades que guían el diseño de Nexora ERP.', 'elementos' => [
            ['icono' => 'modulos', 'titulo' => 'Módulos empresariales', 'texto' => 'Áreas de trabajo conectadas.'],
            ['icono' => 'plataforma', 'titulo' => 'Plataforma centralizada', 'texto' => 'Información compartida entre equipos.'],
            ['icono' => 'trazabilidad', 'titulo' => 'Trazabilidad', 'texto' => 'Seguimiento previsto de insumos y lotes.'],
            ['icono' => 'empresa', 'titulo' => 'Gestión multiempresa', 'texto' => 'Contexto y acceso por empresa.'],
        ]],
        'modulos' => ['id' => 'modulos', 'titulo' => 'Módulos empresariales', 'descripcion' => 'Cada módulo define un área de trabajo prevista para la plataforma.', 'elementos' => [
            ['icono' => 'empresa', 'titulo' => 'Administración', 'texto' => 'Empresas, usuarios, roles y permisos.'],
            ['icono' => 'personas', 'titulo' => 'Talento Humano', 'texto' => 'Información del personal y procesos internos.'],
            ['icono' => 'planta', 'titulo' => 'Producción', 'texto' => 'Órdenes, consumos y lotes de fabricación.'],
            ['icono' => 'calidad', 'titulo' => 'Calidad', 'texto' => 'Inspecciones, registros y liberación de lotes.'],
            ['icono' => 'mantenimiento', 'titulo' => 'Mantenimiento', 'texto' => 'Equipos, planes preventivos y órdenes de trabajo.'],
            ['icono' => 'sst', 'titulo' => 'SST', 'texto' => 'Gestión de seguridad y salud en el trabajo.'],
            ['icono' => 'ambiental', 'titulo' => 'Ambiental', 'texto' => 'Seguimiento de residuos y consumos.'],
            ['icono' => 'inventario', 'titulo' => 'Inventarios', 'texto' => 'Existencias, movimientos y ubicaciones por lote.'],
            ['icono' => 'compras', 'titulo' => 'Compras', 'texto' => 'Solicitudes, proveedores y recepción de insumos.'],
            ['icono' => 'finanzas', 'titulo' => 'Finanzas', 'texto' => 'Costos y registros financieros de la operación.'],
        ]],
        'servicios' => ['id' => 'servicios', 'titulo' => 'Servicios transversales', 'descripcion' => 'Herramientas previstas para apoyar a los distintos departamentos.', 'elementos' => [
            ['icono' => 'documentos', 'titulo' => 'Nube documental', 'texto' => 'Documentos y evidencias vinculados a procesos.'],
            ['icono' => 'mensajes', 'titulo' => 'Mensajería', 'texto' => 'Conversaciones ligadas al contexto de trabajo.'],
            ['icono' => 'avisos', 'titulo' => 'Notificaciones', 'texto' => 'Avisos sobre eventos que requieren atención.'],
            ['icono' => 'auditoria', 'titulo' => 'Auditoría', 'texto' => 'Registro de acciones y cambios relevantes.'],
            ['icono' => 'aprobaciones', 'titulo' => 'Flujos de aprobación', 'texto' => 'Revisión y autorización por responsables.'],
            ['icono' => 'indicadores', 'titulo' => 'Indicadores empresariales', 'texto' => 'Lectura compartida de indicadores operativos.'],
        ]],
        'industrias' => ['id' => 'industrias', 'titulo' => 'Diseñado para la industria alimentaria', 'descripcion' => 'Sectores contemplados en el diseño. La cobertura operativa está en desarrollo.', 'elementos' => [
            ['icono' => 'pescado', 'titulo' => 'Piscicultura y procesamiento de pescado', 'texto' => 'Recepción y transformación de producto acuícola.'],
            ['icono' => 'carne', 'titulo' => 'Industrias cárnicas', 'texto' => 'Transformación y control por lote.'],
            ['icono' => 'lacteos', 'titulo' => 'Lácteos', 'texto' => 'Recepción de materia prima y elaboración.'],
            ['icono' => 'frutas', 'titulo' => 'Procesamiento de frutas y verduras', 'texto' => 'Clasificación, transformación y empaque.'],
            ['icono' => 'congelados', 'titulo' => 'Alimentos congelados', 'texto' => 'Procesos y registros de cadena de frío.'],
            ['icono' => 'planta', 'titulo' => 'Manufactura alimenticia general', 'texto' => 'Coordinación entre planta, calidad y almacén.'],
        ]],
        'integracion' => ['id' => 'integracion', 'titulo' => 'Un proceso compartido entre departamentos', 'descripcion' => 'Así se proyecta el recorrido de un lote desde la recepción hasta la revisión de calidad.', 'elementos' => [
            ['icono' => 'compras', 'titulo' => 'Compras', 'texto' => 'Relaciona la recepción con la orden y el proveedor.'],
            ['icono' => 'inventario', 'titulo' => 'Inventarios', 'texto' => 'Identifica el lote de insumo y su ubicación.'],
            ['icono' => 'planta', 'titulo' => 'Producción', 'texto' => 'Asocia los consumos con el lote elaborado.'],
            ['icono' => 'calidad', 'titulo' => 'Calidad', 'texto' => 'Vincula la inspección y la decisión de liberación.'],
        ]],
        'seguridad' => ['id' => 'seguridad', 'titulo' => 'Seguridad, privacidad y trazabilidad', 'descripcion' => 'Medidas presentes en el portal y controles previstos para el uso empresarial.', 'elementos' => [
            ['icono' => 'sst', 'titulo' => 'Protección de sesiones', 'texto' => 'El servidor verifica la sesión antes de mostrar el dashboard protegido. El despliegue de producción debe usar HTTPS.', 'disponible' => true],
            ['icono' => 'empresa', 'titulo' => 'Separación de empresas', 'texto' => 'Se prevé verificar membresías y permisos antes de operar con datos de una empresa.'],
            ['icono' => 'auditoria', 'titulo' => 'Historial de actividad', 'texto' => 'Se prevé registrar cambios y vincular acciones con los procesos empresariales.'],
        ]],
        'preguntas' => ['id' => 'preguntas', 'titulo' => 'Preguntas frecuentes', 'elementos' => [
            ['titulo' => '¿Qué puedo usar en esta etapa?', 'texto' => 'Puedes navegar por el portal, consultar la documentación y explorar la vista previa del dashboard. Los módulos y servicios empresariales están en desarrollo.'],
            ['titulo' => '¿Necesito iniciar sesión para conocer la plataforma?', 'texto' => 'El portal y la vista previa son públicos. El dashboard del espacio de trabajo requiere una sesión autenticada. El ingreso con credenciales está en desarrollo.'],
            ['titulo' => '¿La demostración usa información de empresas reales?', 'texto' => 'La vista previa contiene únicamente datos ficticios y sirve para ilustrar la distribución del dashboard.'],
            ['titulo' => '¿Dónde encuentro la documentación de instalación?', 'texto' => 'Consulta la página Documentación para el arranque y el README incluido en la copia de código fuente para los requisitos completos.'],
        ]],
    ],
    'demostracion' => [
        'titulo' => 'Una vista del futuro espacio de trabajo',
        'descripcion' => 'Explora cómo podrían organizarse los indicadores y registros de planta en el dashboard empresarial.',
        'aviso' => 'Demostración · Datos ficticios',
        'panel' => 'Resumen de operaciones',
        'periodo' => 'Periodo de ejemplo',
        'indicadores' => [
            ['titulo' => 'Órdenes de producción', 'valor' => '24', 'icono' => 'planta'],
            ['titulo' => 'Lotes en revisión', 'valor' => '7', 'icono' => 'calidad'],
            ['titulo' => 'Recepciones', 'valor' => '12', 'icono' => 'inventario'],
        ],
        'actividad' => 'Actividad de ejemplo',
        'columnas' => ['Lote', 'Proceso', 'Estado'],
        'filas' => [
            ['EJ-001', 'Recepción de insumos', 'Registrado', 'info'],
            ['EJ-002', 'Inspección de calidad', 'En revisión', 'aviso'],
            ['EJ-003', 'Orden de producción', 'Completado', 'exito'],
        ],
    ],
];
