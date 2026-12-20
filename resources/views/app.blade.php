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
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
