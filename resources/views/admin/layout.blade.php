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
            --gris: #6b7480; --borde: #e7dccd;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--crema); color: var(--noche); }
        header.top { display: flex; align-items: center; justify-content: space-between; padding: 12px 24px; background: var(--noche); }
        header.top img { height: 30px; display: block; }
        header.top nav { display: flex; gap: 16px; align-items: center; }
        header.top a, header.top button.link { color: var(--crema); text-decoration: none; font-size: 14px; background: none; border: 0; cursor: pointer; padding: 0; }
        header.top a.active { color: var(--naranja); font-weight: 600; }
        main { max-width: 1100px; margin: 0 auto; padding: 24px; }
        .btn { background: var(--naranja); color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; font-weight: 600; cursor: pointer; font-size: 14px; }
        .btn:hover { filter: brightness(.95); }
        .btn.ghost { background: transparent; color: var(--noche); border: 1px solid var(--borde); }
        input, select { font: inherit; padding: 10px 12px; border: 1px solid var(--borde); border-radius: 8px; background: #fff; color: var(--noche); }
        input:focus, select:focus { outline: 2px solid var(--naranja); outline-offset: 1px; }
        .card { background: #fff; border: 1px solid var(--borde); border-radius: 12px; padding: 20px; }
        .muted { color: var(--gris); font-size: 13px; }
        .error { color: #c0392b; font-size: 14px; margin: 8px 0 0; }
    </style>
    @stack('head')
</head>
<body>
@auth('admin')
    <header class="top">
        <img src="{{ route('brand', 'logo-dark.svg') }}" alt="Picadito">
        <nav>
            <a href="{{ route('admin.simulator') }}" class="{{ request()->routeIs('admin.simulator') ? 'active' : '' }}">Simulador</a>
            <span class="muted" style="color:#aab3bd">{{ auth('admin')->user()->email }}</span>
            <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="link">Salir</button></form>
        </nav>
    </header>
@endauth
<main>@yield('content')</main>
@stack('scripts')
</body>
</html>
