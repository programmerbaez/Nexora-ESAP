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
