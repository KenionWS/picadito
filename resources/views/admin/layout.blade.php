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
        [hidden] { display: none !important; }
        body { margin: 0; font-family: "DM Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; font-weight: 400; background: var(--bocho-crema); color: var(--bocho-noche); font-size: 15px; }
        h1, h2, h3, strong, b { font-weight: 700; }
        a { color: var(--bocho-azul); }
        /* Menú: columna a la izquierda; en el celular, logo arriba y barra fija abajo. */
        body.has-nav { padding-left: 212px; }
        header.top { position: fixed; inset: 0 auto 0 0; width: 212px; background: var(--bocho-noche); color: var(--bocho-crema); padding: 20px 14px; display: flex; flex-direction: column; overflow-y: auto; z-index: 20; }
        header.top .logo { padding: 0 8px 20px; }
        header.top img { height: 60px; display: block; margin: -10px 0 -10px -14px; }
        header.top nav { display: grid; gap: 4px; }
        header.top nav a { display: flex; align-items: center; gap: 12px; padding: 11px 12px; border-radius: 14px; color: #D6DEF2; text-decoration: none; font-size: 16px; font-weight: 500; }
        header.top nav a:hover { background: #1B2B50; color: #fff; }
        header.top nav a.active { background: var(--bocho-azul); color: #fff; font-weight: 700; }
        header.top nav svg { flex: none; }
        header.top nav em { margin-left: auto; font-style: normal; font-size: 12px; font-weight: 700; line-height: 20px; min-width: 20px; padding: 0 6px; text-align: center; border-radius: 99px; background: var(--bocho-ambar); color: var(--bocho-noche); }
        header.top a:focus-visible, header.top button:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
        header.top .who { margin-top: auto; padding: 20px 12px 0; color: #A9B6D6; font-size: 13px; overflow-wrap: anywhere; }
        header.top button.link { background: none; border: 0; padding: 6px 0 0; color: var(--bocho-crema); font: inherit; cursor: pointer; text-decoration: underline; }
        .subnav { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; margin: 0 0 20px; flex: none; }
        .subnav::-webkit-scrollbar { display: none; }
        .subnav a { flex: none; padding: 8px 16px; border-radius: 99px; background: #fff; color: var(--bocho-noche); text-decoration: none; font-size: 14px; font-weight: 500; }
        .subnav a.on { background: var(--bocho-noche); color: #fff; }
        @media (max-width: 760px) {
            body.has-nav { --abajo: calc(62px + env(safe-area-inset-bottom)); padding: 0 0 var(--abajo); }
            header.top { position: static; width: auto; flex-direction: row; align-items: center; justify-content: space-between; padding: 8px 16px; overflow: visible; flex: none; }
            header.top .logo { padding: 0; }
            header.top img { height: 46px; margin: -6px 0 -6px -12px; }
            header.top .who { margin: 0; padding: 0; } header.top .who span { display: none; } header.top button.link { padding: 6px 0; }
            header.top nav { position: fixed; inset: auto 0 0; z-index: 20; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 2px; background: var(--bocho-noche); padding: 5px 6px calc(5px + env(safe-area-inset-bottom)); }
            header.top nav a { position: relative; flex-direction: column; gap: 2px; font-size: 12px; padding: 6px 2px; }
            header.top nav em { position: absolute; top: 2px; left: 54%; margin: 0; line-height: 16px; min-width: 16px; padding: 0 4px; font-size: 11px; }
            main { padding: 16px !important; }
        }
        main { max-width: 1200px; margin: 0 auto; padding: 24px; }
        h1 { font-size: 30px; line-height: 1.15; letter-spacing: -.02em; margin: 0 0 16px; }
        h2 { font-size: 19px; line-height: 1.25; letter-spacing: -.01em; margin: 28px 0 10px; }
        .btn { display: inline-block; background: var(--bocho-azul); color: #fff; border: 0; border-radius: 99px; padding: 10px 18px; font-weight: 700; cursor: pointer; font-size: 14px; text-decoration: none; font-family: inherit; line-height: 1.2; }
        .btn:hover { filter: brightness(.95); }
        .btn.ghost { background: #fff; color: var(--bocho-noche); border: 1px solid var(--borde); }
        .btn.danger { background: var(--rojo); }
        .btn.small { padding: 6px 13px; font-size: 13px; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        input, select, textarea { font: inherit; padding: 8px 10px; border: 1px solid #CFC5B0; border-radius: 12px; background: #fff; color: var(--bocho-noche); }
        textarea { width: 100%; min-height: 70px; }
        input:focus, select:focus, textarea:focus { outline: 2px solid var(--bocho-azul); outline-offset: 1px; }
        label.field { display: block; margin: 0 0 12px; }
        label.field > span { display: block; font-size: 13px; font-weight: 500; margin-bottom: 4px; }
        label.field input:not([type=checkbox]), label.field select { width: 100%; }
        .card { background: #fff; border: 1px solid transparent; border-radius: 18px; padding: 20px; }
        details.card > summary { cursor: pointer; font-weight: 700; font-size: 17px; }
        details.card[open] > summary { margin-bottom: 12px; }
        .track { background: #f4ede3; border-radius: 99px; overflow: hidden; }
        .muted { color: var(--gris); font-size: 13px; }
        .error, .field-error { color: var(--rojo); font-size: 13px; margin: 4px 0 0; }
        .row { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .grid { display: grid; gap: 16px; }
        .grid.two { grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); }
        .grid.stats { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
        .stat { background: #fff; border-radius: 16px; padding: 14px 16px; }
        .stat b { display: block; font-size: 28px; line-height: 1.2; letter-spacing: -.02em; }
        .stat span { color: var(--gris); font-size: 13px; }
        table.list { width: 100%; border-collapse: collapse; background: #fff; border-radius: 16px; overflow: hidden; }
        table.list th, table.list td { text-align: left; padding: 9px 12px; border-top: 1px solid var(--borde); vertical-align: top; font-size: 14px; }
        table.list th { background: #faf6ee; font-size: 13px; color: var(--gris); border-top: 0; }
        @media (max-width: 760px) { table.list { display: block; overflow-x: auto; } }
        /* .stack: en el celular, cada fila es una tarjeta y data-label dice qué es cada dato. */
        @media (max-width: 760px) {
            table.list.stack { overflow: visible; background: none; border-radius: 0; } table.list.stack thead { display: none; }
            table.list.stack tbody { display: grid; gap: 10px; }
            table.list.stack tr { display: grid; gap: 6px; background: #fff; border-radius: 16px; padding: 14px 16px; }
            table.list.stack td { display: block; border: 0; padding: 0; white-space: normal; text-align: left; overflow-wrap: anywhere; } table.list.stack td:empty { display: none; }
            table.list.stack td[data-label] { display: grid; grid-template-columns: 100px minmax(0, 1fr); gap: 10px; }
            table.list.stack td[data-label]::before { content: attr(data-label); color: var(--gris); font-size: 13px; }
        }
        table.list tr.alert td { background: #fdecec; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #eee; color: var(--bocho-noche); white-space: nowrap; }
        .badge.green { background: #dcf1e6; color: #1d6b47; } /* ok: --bocho-acierto */
        .badge.orange { background: #ffeccc; color: #8a4b00; } /* destacado: --bocho-ambar */
        .badge.yellow { background: #fff1c2; color: #7a5800; } /* parcial: --bocho-casi */
        .badge.red { background: #fbdcdc; color: #a12b2b; }
        .badge.gray { background: #eceef0; color: var(--gris); }
        .flash { background: #dcf1e6; border: 1px solid var(--bocho-acierto); color: #1d6b47; padding: 12px 16px; border-radius: 14px; margin-bottom: 16px; }
        .flash.warn { background: #fff1d9; border-color: var(--bocho-ambar); color: #7a4a00; }
        .flash.err { background: #fbdcdc; border-color: #f1b9b9; color: #8f2424; }
        .ch { width: 15px; height: 15px; flex: none; vertical-align: -2px; }
        .wa-bubble { background: #fff; border-radius: 8px; padding: 8px 10px; margin: 0 0 8px; box-shadow: 0 1px 1px rgba(0,0,0,.08); white-space: pre-wrap; font-size: 14px; max-width: 420px; }
        .wa-preview { background: var(--fondo-wa); border-radius: 10px; padding: 12px; }
        .tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
        .tabs a { padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid var(--borde); text-decoration: none; color: var(--bocho-noche); font-size: 13px; }
        .tabs a.on { background: var(--bocho-noche); color: #fff; border-color: var(--bocho-noche); }
        dialog { border: 0; border-radius: 22px; color: inherit; padding: 22px; max-width: 560px; width: 92vw; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
        dialog::backdrop { background: rgba(20,33,61,.5); }
        .bar { height: 10px; background: var(--bocho-azul); border-radius: 4px; }
        .pagination { display: flex; gap: 6px; margin-top: 12px; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 5px 10px; border-radius: 6px; background: #fff; border: 1px solid var(--borde); text-decoration: none; font-size: 13px; color: var(--bocho-noche); }
    </style>
    @stack('head')
</head>
@php $admin = auth('admin')->user(); @endphp
<body class="@yield('body_class') {{ $admin ? 'has-nav' : '' }}">
@if ($admin)
    @php
        // Sección => pantallas [nombre, ruta, rutas que la marcan activa].
        $sections = [
            ['name' => 'Hoy', 'icon' => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>', 'pages' => [
                ['Hoy', 'admin.today', ['admin.today']], ['Desafío del día', 'admin.challenge', ['admin.challenge*']]]],
            ['name' => 'Juegos', 'icon' => '<path d="M4 7h4a2.5 2.5 0 1 1 5 0h4v4a2.5 2.5 0 1 1 0 5v4H4z"/>', 'pages' => [
                ['Calendario', 'admin.calendar', ['admin.calendar*']], ['Juegos del día', 'admin.content', ['admin.content*']],
                ['Extras de Telegram', 'admin.photos', ['admin.photos*', 'admin.puzzles*']], ['Simulador', 'admin.simulator', ['admin.simulator*']]]],
            ['name' => 'Gente', 'icon' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4.3a4 4 0 0 1 0 7.4M22 21a7 7 0 0 0-4-6.3"/>', 'pages' => [
                ['Conversaciones', 'admin.conversations', ['admin.conversations*']], ['Duelos', 'admin.duels', ['admin.duels']],
                ['Ligas', 'admin.leagues', ['admin.leagues*']], ['Reactivar', 'admin.comeback', ['admin.comeback*']]]],
            ['name' => 'Números', 'icon' => '<path d="M5 21v-8M12 21V3M19 21V9"/>', 'pages' => [
                ['Por día', 'admin.statistics', ['admin.statistics']], ['Evolución', 'admin.statistics.evolution', ['admin.statistics.evolution']],
                ['Por juego', 'admin.statistics.games', ['admin.statistics.games']], ['Difusión', 'admin.sources', ['admin.sources*']]]],
            ['name' => 'Ajustes', 'icon' => '<path d="M4 7h9M19 7h1M4 17h1M11 17h9"/><circle cx="16" cy="7" r="3"/><circle cx="8" cy="17" r="3"/>', 'pages' => [
                ['Configuración', 'admin.settings', ['admin.settings*']], ['Textos del bot', 'admin.texts', ['admin.texts*']]]],
        ];
        $current = collect($sections)->first(fn ($s) => request()->routeIs(...array_merge(...array_column($s['pages'], 2))));
    @endphp
    @include('admin.nav')
@endif
<main>
    @if ($admin && $current && count($current['pages']) > 1)
        <nav class="subnav" aria-label="{{ $current['name'] }}">
            @foreach ($current['pages'] as [$label, $route, $active])
                <a href="{{ route($route) }}" @if (request()->routeIs(...$active)) class="on" aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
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
