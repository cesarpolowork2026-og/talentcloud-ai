<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Documentación de las API · {{ config('app.name', 'TalentCloud AI') }}</title>
    <meta name="description" content="Especificaciones OpenAPI de la API pública de TalentCloud AI y de sus tres microservicios.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <meta name="theme-color" content="#004961">
    {{-- Sin app.css: Swagger UI trae sus propios estilos y los de la aplicación los alterarían. --}}
    @vite(['resources/js/api-docs.js'])
    <style>
        body { margin: 0; background: #fff; color: #1b2a33; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        .api-cabecera { background: #004961; color: #fff; padding: 16px; }
        .api-cabecera__fila { max-width: 1460px; margin: 0 auto; display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: center; }
        .api-cabecera a { color: #fff; font-weight: 600; text-decoration: none; }
        .api-cabecera a:hover, .api-cabecera a:focus-visible { text-decoration: underline; }
        .api-cabecera h1 { font-size: 20px; margin: 0; font-weight: 600; flex: 1 1 auto; }
        .api-selector { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; max-width: 100%; }
        .api-selector label { font-size: 14px; }
        .api-selector select { font: inherit; font-size: 15px; padding: 6px 8px; border-radius: 4px; border: 0; max-width: 100%; }
        .api-nota { max-width: 1460px; margin: 16px auto 0; padding: 0 16px; font-size: 15px; box-sizing: border-box; }
        #swagger { max-width: 1460px; margin: 0 auto; }
    </style>
</head>
<body>
    <header class="api-cabecera">
        <div class="api-cabecera__fila">
            <a href="{{ route('inicio') }}">TalentCloud AI</a>
            <h1>Documentación de las API</h1>
            <div class="api-selector">
                <label for="especificacion">Especificación</label>
                <select id="especificacion">
                    @foreach ($especificaciones as $clave => $especificacion)
                        <option value="{{ asset('api/'.$especificacion['archivo']) }}"
                                data-clave="{{ $clave }}"
                                data-nota="{{ $especificacion['nota'] }}"
                                data-probar="{{ $especificacion['probar'] ? '1' : '0' }}"
                                @selected($clave === $elegida)>{{ $especificacion['nombre'] }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </header>
    <main>
        <p class="api-nota" id="nota-especificacion" aria-live="polite">{{ $especificaciones[$elegida]['nota'] }}</p>
        <div id="swagger"></div>
        <noscript>
            <p class="api-nota">Esta página necesita JavaScript. Los archivos de cada especificación están en
                <a href="{{ asset('api/aplicacion.openapi.yaml') }}">/api/</a>.</p>
        </noscript>
    </main>
</body>
</html>
