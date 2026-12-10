# Reglas de trabajo para Nexora ERP

Estas reglas se aplican a todo el repositorio.

1. Redacta en español toda interfaz, documentación interna y mensaje dirigido al usuario.
2. Usa convenciones de nombres consistentes. En PHP, aplica PSR-4, PascalCase para tipos y camelCase para métodos y variables. En React, usa PascalCase para componentes y nombres en minúsculas separados por guiones para archivos. En SQL, usa snake_case. Utiliza nombres descriptivos, sin tildes en los identificadores ni en las rutas de código.
3. Mantén una sola implementación de cada regla de negocio. Reutiliza los casos de uso y los componentes existentes.
4. Presenta únicamente funciones implementadas y verificables. Identifica cualquier ejemplo de desarrollo como tal.
5. Introduce dependencias solo cuando cubran una necesidad concreta del proyecto.
6. Mantén la compatibilidad con Windows, macOS y Linux.
7. Usa rutas relativas al proyecto o resueltas por el entorno. Evita rutas absolutas dependientes del equipo del desarrollador.
8. Mantén todas las credenciales fuera del repositorio, incluidas las de demostración y pruebas.
9. Aplica el aislamiento de datos por empresa en lecturas, escrituras, trabajos en segundo plano y archivos. Verifica el acceso cruzado con pruebas.
10. Incluye pruebas automatizadas en cada módulo que incorpore comportamiento.
11. Antes de modificar código, revisa [ARCHITECTURE.md](ARCHITECTURE.md), el módulo responsable y sus puntos de integración.
12. Preserva las funcionalidades existentes al corregir errores nuevos.
13. Actualiza la documentación correspondiente y [CHANGELOG.md](CHANGELOG.md) después de cada etapa.
14. Mantén al día el registro de tareas completadas y pendientes en [docs/PROGRESS.md](docs/PROGRESS.md).
15. Crea commits únicamente cuando pasen las verificaciones esenciales aplicables. Consulta los comandos en [README.md](README.md).
