# Seguridad

## Reportar una vulnerabilidad

Comunica el hallazgo por el canal privado del equipo responsable del repositorio. Incluye la versión afectada, el impacto observado y los pasos mínimos para diagnosticarlo. Mantén fuera de los reportes públicos las credenciales, los datos personales y la información empresarial.

## Configuración del despliegue

- Inyecta los secretos desde el entorno de despliegue. Guarda fuera del repositorio `APP_KEY`, contraseñas y archivos con configuración privada.
- Sirve únicamente `public/`, usa HTTPS y desactiva `APP_DEBUG` en producción.
- Usa cuentas PostgreSQL con permisos ajustados a sus funciones. Protege las copias de seguridad y los archivos SQLite como datos privados.
- La ruta pública `/up` devuelve el estado del proceso. Mantén fuera de su respuesta los diagnósticos internos.

## Datos de empresa

El núcleo valida la membresía y el contexto activo en cada ruta empresarial. Las consultas y relaciones usan la empresa autorizada. Los archivos privados y las tareas en cola se vinculan a la empresa. Las exportaciones vuelven a verificar la membresía antes de generarse y solo se entregan al solicitante autorizado. Consulta los límites en [ARCHITECTURE.md](ARCHITECTURE.md).

## Auditoría

Autoriza la lectura y exportación solo desde una membresía administradora de la empresa activa. Registra estados mediante la lista permitida de `config/auditoria.php`. Los nombres personales, correos, IP, agentes de usuario, rutas de archivos y credenciales quedan fuera de los datos del evento. Los resultados y cambios de estado se registran con códigos estructurados.

Mantén `AUDITORIA_CLAVE` en el gestor de secretos del despliegue. Conserva la cabecera firmada fuera de la base si debes detectar la restauración de una copia histórica completa. Ejecuta la retención desde la consola autorizada y conserva los puntos de control.


## Archivos documentales

Configura un disco privado de Laravel sin publicación por enlace. Respalda juntos el catálogo y el almacenamiento privado. Los nombres de archivo no forman parte de la clave de almacenamiento. La carga comprueba tamaño, extensión y MIME detectado. Los archivos descargables se sirven como adjuntos y la vista previa tiene una lista de formatos pasivos, CSP con aislamiento, `nosniff` y sin almacenamiento en caché. Los permisos se comprueban con la membresía y la empresa activa. La auditoría registra identificadores estables, estados y permisos estructurados. Los nombres, las descripciones, las etiquetas y los contenidos quedan fuera del evento.

Activa `DOCUMENTOS_CUARENTENA` si el despliegue requiere revisión previa a la entrega. Restringe el acceso al host y al disco a los operadores encargados del análisis. El comando comprueba la huella de los bytes almacenados y registra el dictamen en auditoría. El análisis se ejecuta con la herramienta que opera la instalación.
