<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · Bocho</title>
    <meta name="theme-color" content="#14213D">
    <meta property="og:title" content="Bocho · Usá el bocho.">
    <meta property="og:image" content="{{ route('brand', 'square-dark.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap">
    <style>
        :root {
            /* Paleta Bocho */
            --bocho-noche:      #14213D; /* fondo principal, texto sobre claro */
            --bocho-azul:       #2F5BFF; /* cabecita, botones, links */
            --bocho-crema:      #F5EFE3; /* fondo claro, texto sobre oscuro */
            --bocho-laberinto:  #2A3D66; /* líneas del patrón sobre noche */
            --bocho-laberinto-claro: #E4DCCB; /* líneas del patrón sobre crema */
            --bocho-ambar:      #FFB547; /* acento puntual: alertas, destacados */
            --bocho-acierto:    #2E9E6A; /* feedback correcto */
            --bocho-casi:       #FFC531; /* feedback parcial */
            /* Neutros del admin */
            --rojo: #d64545; --gris: #5f6779; --borde: var(--bocho-laberinto-claro); --fondo-wa: #efeae2;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "DM Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; font-weight: 400; background: var(--bocho-crema); color: var(--bocho-noche); font-size: 15px; }
        h1, h2, h3, strong, b { font-weight: 700; }
        a { color: var(--bocho-azul); }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 24px; background: var(--bocho-noche); flex-wrap: wrap; }
        header.top img { height: 32px; display: block; }
        header.top nav { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
        header.top a, header.top button.link { color: var(--bocho-crema); text-decoration: none; font-size: 14px; background: none; border: 0; cursor: pointer; padding: 0; font-family: inherit; }
        header.top a.active { color: #fff; font-weight: 700; box-shadow: inset 0 -2px 0 var(--bocho-azul); padding-bottom: 3px; }
        header.top .who { color: #aeb6c9; font-size: 13px; }
        main { max-width: 1200px; margin: 0 auto; padding: 24px; }
        h1 { font-size: 24px; margin: 0 0 16px; }
        h2 { font-size: 18px; margin: 24px 0 10px; }
        .btn { display: inline-block; background: var(--bocho-azul); color: #fff; border: 0; border-radius: 8px; padding: 9px 14px; font-weight: 700; cursor: pointer; font-size: 14px; text-decoration: none; font-family: inherit; line-height: 1.2; }
        .btn:hover { filter: brightness(.95); }
        .btn.ghost { background: #fff; color: var(--bocho-noche); border: 1px solid var(--borde); }
        .btn.danger { background: var(--rojo); }
        .btn.small { padding: 5px 10px; font-size: 13px; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        input, select, textarea { font: inherit; padding: 8px 10px; border: 1px solid var(--borde); border-radius: 8px; background: #fff; color: var(--bocho-noche); }
        textarea { width: 100%; min-height: 70px; }
        input:focus, select:focus, textarea:focus { outline: 2px solid var(--bocho-azul); outline-offset: 1px; }
        label.field { display: block; margin: 0 0 12px; }
        label.field > span { display: block; font-size: 13px; font-weight: 500; margin-bottom: 4px; }
        label.field input:not([type=checkbox]), label.field select { width: 100%; }
        .card { background: #fff; border: 1px solid var(--borde); border-radius: 12px; padding: 18px; }
        .muted { color: var(--gris); font-size: 13px; }
        .error, .field-error { color: var(--rojo); font-size: 13px; margin: 4px 0 0; }
        .row { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .grid { display: grid; gap: 16px; }
        .grid.two { grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); }
        .grid.stats { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
        .stat { background: #fff; border: 1px solid var(--borde); border-radius: 12px; padding: 12px 14px; }
        .stat b { display: block; font-size: 24px; }
        .stat span { color: var(--gris); font-size: 13px; }
        table.list { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid var(--borde); border-radius: 12px; overflow: hidden; }
        table.list th, table.list td { text-align: left; padding: 9px 12px; border-top: 1px solid var(--borde); vertical-align: top; font-size: 14px; }
        table.list th { background: #faf6ee; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--gris); border-top: 0; }
        table.list tr.alert td { background: #fdecec; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #eee; color: var(--bocho-noche); white-space: nowrap; }
        .badge.green { background: #dcf1e6; color: #1d6b47; } /* ok: --bocho-acierto */
        .badge.orange { background: #ffeccc; color: #8a4b00; } /* destacado: --bocho-ambar */
        .badge.yellow { background: #fff1c2; color: #7a5800; } /* parcial: --bocho-casi */
        .badge.red { background: #fbdcdc; color: #a12b2b; }
        .badge.gray { background: #eceef0; color: var(--gris); }
        .flash { background: #dcf1e6; border: 1px solid var(--bocho-acierto); color: #1d6b47; padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; }
        .flash.warn { background: #fff1d9; border-color: var(--bocho-ambar); color: #7a4a00; }
        .flash.err { background: #fbdcdc; border-color: #f1b9b9; color: #8f2424; }
        .wa-bubble { background: #fff; border-radius: 8px; padding: 8px 10px; margin: 0 0 8px; box-shadow: 0 1px 1px rgba(0,0,0,.08); white-space: pre-wrap; font-size: 14px; max-width: 420px; }
        .wa-preview { background: var(--fondo-wa); border-radius: 10px; padding: 12px; }
        .tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
        .tabs a { padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid var(--borde); text-decoration: none; color: var(--bocho-noche); font-size: 13px; }
        .tabs a.on { background: var(--bocho-noche); color: #fff; border-color: var(--bocho-noche); }
        dialog { border: 0; border-radius: 14px; padding: 22px; max-width: 560px; width: 92vw; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
        dialog::backdrop { background: rgba(20,33,61,.5); }
        .bar { height: 10px; background: var(--bocho-azul); border-radius: 4px; }
        .pagination { display: flex; gap: 6px; margin-top: 12px; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 5px 10px; border-radius: 6px; background: #fff; border: 1px solid var(--borde); text-decoration: none; font-size: 13px; color: var(--bocho-noche); }
    </style>
    @stack('head')
</head>
<body class="@yield('body_class')">
@auth('admin')
    @php($admin = auth('admin')->user())
    <header class="top">
        <img src="{{ route('brand', 'logo-transparent-dark-bg.svg') }}" alt="Bocho">
        <nav>
            <a href="{{ route('admin.challenge') }}" class="{{ request()->routeIs('admin.challenge*') ? 'active' : '' }}">Desafío del día</a>
            <a href="{{ route('admin.statistics') }}" class="{{ request()->routeIs('admin.statistics') ? 'active' : '' }}">Estadísticas</a>
            <a href="{{ route('admin.duels') }}" class="{{ request()->routeIs('admin.duels') ? 'active' : '' }}">Duelos</a>
            <a href="{{ route('admin.conversations') }}" class="{{ request()->routeIs('admin.conversations*') ? 'active' : '' }}">Conversaciones</a>
            <a href="{{ route('admin.comeback') }}" class="{{ request()->routeIs('admin.comeback*') ? 'active' : '' }}">Reactivar</a>
            <a href="{{ route('admin.calendar') }}" class="{{ request()->routeIs('admin.calendar*', 'admin.extras*') ? 'active' : '' }}">Calendario</a>
            <a href="{{ route('admin.content') }}" class="{{ request()->routeIs('admin.content*') ? 'active' : '' }}">Contenido</a>
            <a href="{{ route('admin.photos') }}" class="{{ request()->routeIs('admin.photos*', 'admin.puzzles*') ? 'active' : '' }}">Telegram</a>
            <a href="{{ route('admin.leagues') }}" class="{{ request()->routeIs('admin.leagues*') ? 'active' : '' }}">Ligas</a>
            <a href="{{ route('admin.simulator') }}" class="{{ request()->routeIs('admin.simulator') ? 'active' : '' }}">Simulador</a>
            <a href="{{ route('admin.texts') }}" class="{{ request()->routeIs('admin.texts*') ? 'active' : '' }}">Textos</a>
            <a href="{{ route('admin.settings') }}" class="{{ request()->routeIs('admin.settings*') ? 'active' : '' }}">Configuración</a>
            <span class="who">{{ $admin->email }} · {{ $admin->role }}</span>
            <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="link">Salir</button></form>
        </nav>
    </header>
@endauth
<main>
    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif
    @if (session('warning'))
        <div class="flash warn">{{ session('warning') }}</div>
    @endif
    @if ($errors->any() && ! ($hideErrorSummary ?? false))
        <div class="flash err">{{ $errors->first() }}</div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
