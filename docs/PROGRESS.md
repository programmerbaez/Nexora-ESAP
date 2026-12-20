# Seguimiento de Nexora ERP

## Etapa 0. Base inicial

- [x] Crear el núcleo y reservar los 14 directorios de módulos empresariales.
- [x] Integrar el stack web y construir la portada en español.
- [x] Preparar la configuración SQLite y PostgreSQL y las migraciones de infraestructura.
- [x] Incorporar pruebas de integración con Pest.
- [x] Verificar el arranque HTTP en macOS con SQLite y PostgreSQL 17.12 en localhost, y comprobar las migraciones, tipos y compilación. La conexión PostgreSQL de prueba fue local y usó TLS desactivado.
- [x] Documentar convenciones, arquitectura, seguridad, hoja de ruta y cambios.

## Etapa 0.1. Instalación automatizada

- [x] Incorporar el ZIP de código fuente y los comandos de instalación, inicio, parada y diagnóstico para POSIX y PowerShell.
- [x] Preparar la demostración con SQLite, clave persistente, datos iniciales y compilación frontend.
- [x] Incorporar Docker Compose para Apache, PostgreSQL, Redis, migraciones y cola. Comprobada la estructura YAML.
- [x] Verificar Composer, Pest (4 pruebas y 21 aserciones), Pint, TypeScript y Vite en macOS Intel.
- [x] Probar el ZIP extraído en una ruta con espacios en macOS Intel con PHP 8.3.37, Composer 2.10.2 y Node.js 22.21.0. Se verificaron la reinstalación, la conservación de la configuración y de SQLite, los conflictos de puerto, el diagnóstico, las rutas `/` y `/up` y la parada repetida.
- [ ] Ejecutar los scripts en Windows, Linux y macOS Apple Silicon.
- [ ] Construir y arrancar Docker Compose y comprobar PostgreSQL, Redis, cola y persistencia de los volúmenes. El entorno de esta etapa carece de Docker.

## Etapa 0.2. Sistema de diseño

- [x] Centralizar la paleta institucional, los tokens y los temas claro, oscuro y automático.
- [x] Incorporar navegación adaptable, barra superior, ruta de navegación y componentes reutilizables de datos, formularios y avisos.
- [x] Proteger la demostración por entorno y comprobar el acceso con Pest en local, producción, preproducción y pruebas.
- [x] Verificar Composer, Pest (8 pruebas y 69 aserciones), Pint, TypeScript y Vite.
- [x] Probar en Brave sobre macOS Intel los anchos de 320, 390, 768, 1024 y 1440 px. La prueba cubre teclado, restablecimiento del foco, temas, filtros, paginación, formularios y confirmaciones. Axe no detectó infracciones en las vistas comprobadas.

## Etapas pendientes

- [ ] Configurar verificación continua en Windows, macOS y Linux.
- [ ] Implementar identidad, membresías, políticas y aislamiento por empresa antes de persistir datos empresariales.
- [ ] Definir e implementar el alcance funcional de cada módulo según la [hoja de ruta](../ROADMAP.md).
