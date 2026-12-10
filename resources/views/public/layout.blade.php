<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Picadito · Un juego distinto cada día, por WhatsApp')</title>
    <meta name="description" content="Picadito: un juego distinto cada día, por WhatsApp. Todos juegan el mismo desafío y se comparan los puntajes.">
    <link rel="icon" type="image/svg+xml" href="{{ route('brand', 'icon.svg') }}">
    <style>
        :root { --naranja: #FF6B2C; --noche: #16202A; --crema: #FFF4E6; --verde: #2BB673; --amarillo: #FFC531; --gris: #5d6672; --borde: #e7dccd; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--crema); color: var(--noche); line-height: 1.5; }
        a { color: var(--naranja); }
        .wrap { max-width: 760px; margin: 0 auto; padding: 32px 20px 48px; }
        header.top { padding: 20px 20px 0; max-width: 760px; margin: 0 auto; }
        header.top img { height: 44px; display: block; }
        .cta { display: inline-flex; align-items: center; gap: 10px; background: var(--verde); color: #fff; text-decoration: none; font-weight: 700; font-size: 18px; padding: 14px 24px; border-radius: 999px; }
        .cta:hover { filter: brightness(.95); }
        footer { max-width: 760px; margin: 0 auto; padding: 0 20px 32px; color: var(--gris); font-size: 14px; }
    </style>
    @stack('head')
</head>
<body>
<header class="top">
    <a href="{{ route('home') }}"><img src="{{ route('brand', 'logo-transparent-light.svg') }}" alt="Picadito"></a>
</header>
<main class="wrap">
    @yield('content')
</main>
<footer>
    <a href="{{ route('terms') }}">Términos y privacidad</a>
</footer>
</body>
</html>
