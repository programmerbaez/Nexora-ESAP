<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;

require 'vendor/autoload.php';

try {
    $claveDelEntorno = getenv('APP_KEY');
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $instalar = ($argv[1] ?? '') === 'install';
    $comprobarFrontend = ! $instalar;
    $base = config('database.connections.sqlite.database');
    $baseDemo = database_path('database.sqlite');
    $clave = config('app.key');

    if ($app->configurationIsCached() || ! $app->environment('local')
        || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
        || ! is_string($base) || $base === ':memory:') {
        throw new RuntimeException('El arranque local requiere APP_ENV=local, SQLite en archivo, DB_URL vacía y configuración sin caché.');
    }

    foreach (['session.driver' => ['database', 'file', 'cookie'], 'cache.default' => ['database', 'file'],
        'queue.default' => ['database', 'sync'], 'filesystems.default' => ['local', 'public']] as $opcion => $permitidos) {
        if (! in_array(config($opcion), $permitidos, true)) {
            throw new RuntimeException("Revisa {$opcion} en .env. Usa uno de estos valores: ".implode(', ', $permitidos).'.');
        }
    }

    foreach (['session.connection', 'cache.stores.database.connection', 'cache.stores.database.lock_connection',
        'queue.connections.database.connection'] as $opcion) {
        if (! in_array(config($opcion), [null, '', 'sqlite'], true)) {
            throw new RuntimeException("Configura {$opcion} para usar la conexión SQLite local.");
        }
    }

    $demostracion = $base === $baseDemo && ! is_link($base);
    if ($instalar && $demostracion) {
        if (! file_exists($base)) {
            $archivo = @fopen($base, 'xb');
            if ($archivo === false) {
                throw new RuntimeException('No se pudo crear la base SQLite de demostración.');
            }
            fclose($archivo);
        }
    }

    if (! is_file($base) || ! is_readable($base) || ! is_writable($base) || ! is_writable(dirname($base))) {
        throw new RuntimeException('Comprueba que el archivo SQLite y su directorio existan y permitan escritura.');
    }

    if ($instalar && ($clave === null || $clave === '')) {
        if ($claveDelEntorno !== false) {
            throw new RuntimeException('Retira la variable APP_KEY vacía del entorno para generar la clave en .env.');
        }
        $rutaEntorno = $app->environmentFilePath();
        $contenido = @file_get_contents($rutaEntorno);
        if ($contenido === false) {
            throw new RuntimeException('No se pudo leer el archivo de entorno para generar APP_KEY.');
        }
        $clave = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        $finDeLinea = str_contains($contenido, "\r\n") ? "\r\n" : "\n";
        $actualizado = preg_replace('/^[ \t]*(?:export[ \t]+)?APP_KEY[ \t]*=[^\r\n]*/m', 'APP_KEY='.$clave, $contenido);
        if ($actualizado === $contenido) {
            $actualizado = rtrim($contenido, "\r\n").$finDeLinea.'APP_KEY='.$clave.$finDeLinea;
        }
        if (@file_put_contents($rutaEntorno, $actualizado, LOCK_EX) !== strlen($actualizado)) {
            throw new RuntimeException('No se pudo guardar APP_KEY en el archivo de entorno.');
        }
        config(['app.key' => $clave]);
    }

    $app->make('encrypter');

    if ($instalar && $demostracion) {
        foreach (['migrate', 'db:seed'] as $comando) {
            if (Artisan::call($comando, ['--no-interaction' => true]) !== 0) {
                throw new RuntimeException('Fallaron las migraciones o la carga de datos iniciales.');
            }
        }
        echo 'Migraciones y seeder de demostración verificados.'.PHP_EOL;
    }

    $esquema = $app['db']->connection()->getSchemaBuilder();
    foreach (['migrations', 'sessions', 'cache', 'jobs'] as $tabla) {
        if (! $esquema->hasTable($tabla)) {
            throw new RuntimeException('Faltan tablas de infraestructura. Ejecuta el instalador o migra la base SQLite personalizada.');
        }
    }

    $migrador = $app->make('migrator');
    $pendientes = array_diff(array_keys($migrador->getMigrationFiles(database_path('migrations'))), $migrador->getRepository()->getRan());
    if ($pendientes !== []) {
        throw new RuntimeException('Hay migraciones pendientes en SQLite. Ejecuta el instalador o migra la base personalizada.');
    }

    foreach (['app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $directorio) {
        if (! is_writable(storage_path($directorio))) {
            throw new RuntimeException("Concede permisos de escritura sobre storage/{$directorio}.");
        }
    }

    if ($comprobarFrontend && (! is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))) {
        throw new RuntimeException('Ejecuta el instalador para compilar el frontend. Si existe public/hot, detén Vite y retira ese archivo antes del arranque automatizado.');
    }

    if (($argv[1] ?? '') === 'queue') {
        echo config('queue.default');
    }
} catch (Throwable $error) {
    $mensaje = match (true) {
        $error instanceof PDOException => 'Falló la conexión SQLite o una operación del esquema. Revisa permisos y el registro de Laravel.',
        $error instanceof RuntimeException && $error::class === RuntimeException::class => $error->getMessage(),
        default => 'Falló la configuración de Laravel. Revisa APP_KEY, SQLite y storage/logs.',
    };
    fwrite(STDERR, $mensaje.PHP_EOL);
    exit(1);
}
