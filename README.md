# Nexora ERP

Base de un ERP para empresas industriales alimenticias colombianas. Esta etapa incluye un monolito modular, una portada en español y la infraestructura de arranque. Los directorios de los módulos empresariales están reservados para etapas posteriores.

## Requisitos

- PHP 8.3 o posterior con las extensiones requeridas por Laravel y Composer, además de `pdo_sqlite` para desarrollo y pruebas o `pdo_pgsql` para PostgreSQL.
- Composer 2 y Node.js 22.12 o posterior con npm.
- PostgreSQL provisionado para producción. SQLite sirve para desarrollo y demostraciones.

## Arranque local con SQLite

Ejecuta estos comandos desde la raíz del repositorio. El primer comando PHP crea los archivos locales solo si hacen falta. Genera la clave únicamente al configurar una instalación nueva.

```sh
composer install
npm ci
php -r "file_exists('.env') || copy('.env.example', '.env'); file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Abre [Nexora ERP](http://127.0.0.1:8000). La ruta `/up` responde con JSON y permite comprobar que el proceso HTTP está disponible. Para desarrollo con recarga, ejecuta `npm run dev` en otra terminal mientras Artisan está en ejecución.

## Configuración de PostgreSQL

En el entorno de despliegue establece `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con la URL HTTPS y una `APP_KEY` persistente. Configura `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` y el modo TLS que corresponda al servidor mediante `DB_SSLMODE`. Si `DB_URL` está definida, Laravel toma de ella los parámetros de conexión.

Instala las dependencias PHP con `composer install --no-dev --optimize-autoloader`, compila los recursos con `npm ci` y `npm run build`, y ejecuta `php artisan migrate --force` con la conexión al entorno previsto. Sirve exclusivamente `public/` desde el servidor web.

## Verificaciones esenciales

```sh
composer validate --strict
composer check-platform-reqs
composer test
php vendor/bin/pint --test
npm run types
npm run build
```

Para cambios de arranque, verifica también `/` y `/up` contra una instancia servida. Los cambios de esquema requieren validar migraciones en SQLite y PostgreSQL.

Consulta [la arquitectura](ARCHITECTURE.md), [la hoja de ruta](ROADMAP.md), [el registro de cambios](CHANGELOG.md), [las reglas de seguridad](SECURITY.md) y [el seguimiento](docs/PROGRESS.md).
