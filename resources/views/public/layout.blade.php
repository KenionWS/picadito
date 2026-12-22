<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Bocho · Usá el bocho.')</title>
    <meta name="description" content="@yield('description', 'Bocho: un juego distinto cada día. Un ratito para pensar vos, sin IA.')">
    @hasSection('robots')<meta name="robots" content="@yield('robots')">@endif
    <meta name="theme-color" content="#14213D">
    <meta property="og:title" content="@yield('title', 'Bocho · Usá el bocho.')">
    <meta property="og:site_name" content="Bocho">
    <meta property="og:description" content="@yield('description', 'Un juego distinto cada día. Un ratito para pensar vos, sin IA.')">
    <meta property="og:image" content="{{ route('brand', 'square-dark.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap">
    <style>
        :root { --bocho-noche: #14213D; --bocho-azul: #2F5BFF; --bocho-crema: #F5EFE3; --bocho-laberinto-claro: #E4DCCB; --bocho-acierto: #2E9E6A; --gris: #5f6779; --borde: var(--bocho-laberinto-claro); }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "DM Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--bocho-crema); color: var(--bocho-noche); line-height: 1.5; }
        h1, h2, h3 { font-weight: 700; }
        a { color: var(--bocho-azul); }
        .wrap { max-width: 760px; margin: 0 auto; padding: 32px 20px 48px; }
        header.top { padding: 20px 20px 0; max-width: 760px; margin: 0 auto; }
        header.top img { height: 44px; display: block; }
        .cta { display: inline-flex; align-items: center; gap: 10px; background: var(--bocho-azul); color: #fff; text-decoration: none; font-weight: 700; font-size: 18px; padding: 14px 24px; border-radius: 999px; }
        .cta:hover { filter: brightness(.95); }
        .cta.alt { background: #fff; color: var(--bocho-azul); box-shadow: inset 0 0 0 2px var(--bocho-azul); }
        .ctas { display: flex; flex-wrap: wrap; gap: 12px; }
        footer { max-width: 760px; margin: 0 auto; padding: 0 20px 32px; color: var(--gris); font-size: 14px; }
    </style>
    @stack('head')
</head>
<body class="@yield('body-class')">
@yield('backdrop')
<header class="top">
    <a href="{{ route('home') }}"><img src="{{ route('brand', trim($__env->yieldContent('logo', 'logo-transparent-light-bg.svg'))) }}" alt="Bocho"></a>
</header>
<main class="wrap">
    @yield('content')
</main>
<footer>
    <a href="{{ route('terms') }}">Términos</a> · <a href="{{ route('privacy') }}">Política de privacidad</a>
</footer>
@stack('scripts')
</body>
</html>
