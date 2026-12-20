<!doctype html>
<html lang="es-CO">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <script>
            (() => {
                let tema;
                try { tema = localStorage.getItem('nexora.tema'); } catch {}
                document.documentElement.dataset.tema = tema === 'claro' || tema === 'oscuro'
                    ? tema
                    : (matchMedia('(prefers-color-scheme: dark)').matches ? 'oscuro' : 'claro');
            })();
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @isset($portalSeo)
            <title inertia="">{{ $portalSeo['titulo'] }}</title>
            <meta inertia="description" name="description" content="{{ $portalSeo['descripcion'] }}">
            <meta inertia="og-title" property="og:title" content="{{ $portalSeo['titulo'] }}">
            <meta inertia="og-description" property="og:description" content="{{ $portalSeo['descripcion'] }}">
            <meta inertia="og-url" property="og:url" content="{{ $portalSeo['url'] }}">
            <meta inertia="og-image" property="og:image" content="{{ $portalSeo['imagen'] }}">
            @if ($portalSeo['precarga'])
                <link inertia="imagen-portada" rel="preload" as="image"
                    imagesrcset="{{ $portalSeo['precarga']['compacta'] }} 640w, {{ $portalSeo['precarga']['ruta'] }} 1440w"
                    imagesizes="{{ $portalSeo['precarga']['tamanos'] }}">
            @endif
            @if ($portalSeo['noindex'])
                <meta inertia="robots" name="robots" content="noindex, nofollow">
            @else
                <link inertia="canonical" rel="canonical" href="{{ $portalSeo['url'] }}">
            @endif
        @endisset
        @isset($dashboardPrivado)
            <meta inertia="robots" name="robots" content="noindex, nofollow">
        @endisset
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
