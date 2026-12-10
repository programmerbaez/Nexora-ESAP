# Seguimiento de Nexora ERP

## Etapa 0. Base inicial

- [x] Crear el núcleo y reservar los 14 directorios de módulos empresariales.
- [x] Integrar el stack web y construir la portada en español.
- [x] Preparar la configuración SQLite y PostgreSQL y las migraciones de infraestructura.
- [x] Incorporar pruebas de integración con Pest.
- [x] Verificar el arranque HTTP en macOS con SQLite y PostgreSQL 17.12 en localhost, y comprobar las migraciones, tipos y compilación. La conexión PostgreSQL de prueba fue local y usó TLS desactivado.
- [x] Documentar convenciones, arquitectura, seguridad, hoja de ruta y cambios.

## Etapas pendientes

- [ ] Configurar verificación continua en Windows, macOS y Linux.
- [ ] Implementar identidad, membresías, políticas y aislamiento por empresa antes de persistir datos empresariales.
- [ ] Definir e implementar el alcance funcional de cada módulo según la [hoja de ruta](../ROADMAP.md).
