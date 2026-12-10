<!doctype html>
<html lang="es-CO">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('titulo') · Nexora ERP</title>
    </head>
    <body>
        <main>
            <h1>@yield('titulo')</h1>
            <p>@yield('mensaje')</p>
            <a href="{{ route('inicio') }}">Volver al inicio</a>
        </main>
    </body>
</html>
