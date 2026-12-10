<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · Picadito</title>
    <link rel="icon" type="image/svg+xml" href="{{ route('brand', 'icon.svg') }}">
    <style>
        :root {
            --naranja: #FF6B2C; --noche: #16202A; --crema: #FFF4E6; --verde: #2BB673; --amarillo: #FFC531;
            --rojo: #d64545; --gris: #6b7480; --borde: #e7dccd; --fondo-wa: #efeae2;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--crema); color: var(--noche); font-size: 15px; }
        a { color: #c94e17; }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 24px; background: var(--noche); flex-wrap: wrap; }
        header.top img { height: 28px; display: block; }
        header.top nav { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
        header.top a, header.top button.link { color: var(--crema); text-decoration: none; font-size: 14px; background: none; border: 0; cursor: pointer; padding: 0; font-family: inherit; }
        header.top a.active { color: var(--naranja); font-weight: 600; }
        header.top .who { color: #aab3bd; font-size: 13px; }
        main { max-width: 1200px; margin: 0 auto; padding: 24px; }
        h1 { font-size: 24px; margin: 0 0 16px; }
        h2 { font-size: 18px; margin: 24px 0 10px; }
        .btn { display: inline-block; background: var(--naranja); color: #fff; border: 0; border-radius: 8px; padding: 9px 14px; font-weight: 600; cursor: pointer; font-size: 14px; text-decoration: none; font-family: inherit; line-height: 1.2; }
        .btn:hover { filter: brightness(.95); }
        .btn.ghost { background: #fff; color: var(--noche); border: 1px solid var(--borde); }
        .btn.danger { background: var(--rojo); }
        .btn.small { padding: 5px 10px; font-size: 13px; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        input, select, textarea { font: inherit; padding: 8px 10px; border: 1px solid var(--borde); border-radius: 8px; background: #fff; color: var(--noche); }
        textarea { width: 100%; min-height: 70px; }
        input:focus, select:focus, textarea:focus { outline: 2px solid var(--naranja); outline-offset: 1px; }
        label.field { display: block; margin: 0 0 12px; }
        label.field > span { display: block; font-size: 13px; font-weight: 600; margin-bottom: 4px; }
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
        table.list th { background: #fbf6ef; font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--gris); border-top: 0; }
        table.list tr.alert td { background: #fdecec; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #eee; color: var(--noche); white-space: nowrap; }
        .badge.green { background: #dff5e9; color: #18794a; }
        .badge.orange { background: #ffe6d9; color: #b3471a; }
        .badge.yellow { background: #fff3c9; color: #8a6400; }
        .badge.red { background: #fbdcdc; color: #a12b2b; }
        .badge.gray { background: #eceef0; color: var(--gris); }
        .flash { background: #dff5e9; border: 1px solid #b6e6cb; color: #18794a; padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; }
        .flash.warn { background: #fff3c9; border-color: #f2df9c; color: #7a5800; }
        .flash.err { background: #fbdcdc; border-color: #f1b9b9; color: #8f2424; }
        .wa-bubble { background: #fff; border-radius: 8px; padding: 8px 10px; margin: 0 0 8px; box-shadow: 0 1px 1px rgba(0,0,0,.08); white-space: pre-wrap; font-size: 14px; max-width: 420px; }
        .wa-preview { background: var(--fondo-wa); border-radius: 10px; padding: 12px; }
        .tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
        .tabs a { padding: 6px 12px; border-radius: 999px; background: #fff; border: 1px solid var(--borde); text-decoration: none; color: var(--noche); font-size: 13px; }
        .tabs a.on { background: var(--noche); color: #fff; border-color: var(--noche); }
        dialog { border: 0; border-radius: 14px; padding: 22px; max-width: 560px; width: 92vw; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
        dialog::backdrop { background: rgba(22,32,42,.45); }
        .bar { height: 10px; background: var(--naranja); border-radius: 4px; }
        .pagination { display: flex; gap: 6px; margin-top: 12px; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 5px 10px; border-radius: 6px; background: #fff; border: 1px solid var(--borde); text-decoration: none; font-size: 13px; color: var(--noche); }
    </style>
    @stack('head')
</head>
<body>
@auth('admin')
    @php($admin = auth('admin')->user())
    <header class="top">
        <img src="{{ route('brand', 'logo-dark.svg') }}" alt="Picadito">
        <nav>
            <a href="{{ route('admin.challenge') }}" class="{{ request()->routeIs('admin.challenge*') ? 'active' : '' }}">Desafío del día</a>
            <a href="{{ route('admin.conversations') }}" class="{{ request()->routeIs('admin.conversations*') ? 'active' : '' }}">Conversaciones</a>
            <a href="{{ route('admin.calendar') }}" class="{{ request()->routeIs('admin.calendar*') ? 'active' : '' }}">Calendario</a>
            <a href="{{ route('admin.content') }}" class="{{ request()->routeIs('admin.content*') ? 'active' : '' }}">Contenido</a>
            <a href="{{ route('admin.simulator') }}" class="{{ request()->routeIs('admin.simulator') ? 'active' : '' }}">Simulador</a>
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
