{{-- Base de la portada y de las invitaciones: noche, laberinto animado, carita y botón fijo abajo. Los términos usan public.layout. --}}
@extends('public.layout')

@section('body-class', 'night')
@section('logo', 'logo-transparent-dark-bg.svg')
@section('backdrop')
    @include('public.maze')
@endsection

@prepend('head')
<style>
    body.night { background: var(--bocho-noche); color: #fff; min-height: 100vh; min-height: 100dvh; display: flex; flex-direction: column; }
    .night header.top { width: 100%; padding-top: 16px; }
    .night header.top img { height: 36px; margin: 0 auto; }
    .night header.top a { display: block; }
    .night main.wrap { flex: 1; width: 100%; padding: 8px 20px 24px; display: flex; flex-direction: column; justify-content: center; }
    .night footer { width: 100%; text-align: center; padding-bottom: calc(108px + env(safe-area-inset-bottom)); }
    .night footer, .night footer a { color: #A9B6D6; }

    /* Laberinto: las paredes se dibujan solas y dos luces lo recorren */
    .maze { position: fixed; inset: 0; width: 100%; height: 100%; z-index: -1; }
    .maze .walls g { fill: none; stroke: #35497D; stroke-width: 3; stroke-linecap: square; stroke-dasharray: 41; animation: draw .9s cubic-bezier(.3, 0, .2, 1) both; animation-delay: calc(var(--i) * 45ms); }
    .trail path { fill: none; stroke: #7F9BFF; stroke-width: 5; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 90 1000; stroke-dashoffset: 90; animation: travel var(--t) linear infinite; animation-delay: calc(1.2s + var(--n) * .8s); }
    .trail .glow { stroke: #2F5BFF; stroke-width: 16; opacity: .3; }
    body.night::after { content: ""; position: fixed; inset: 0; z-index: -1; background: radial-gradient(circle at 50% 45%, rgba(20, 33, 61, .85) 0, rgba(20, 33, 61, .55) 45%, rgba(20, 33, 61, 0) 80%); }
    @keyframes draw { from { stroke-dashoffset: 41; } to { stroke-dashoffset: 0; } }
    @keyframes travel { from { stroke-dashoffset: 90; } to { stroke-dashoffset: -1000; } }

    .hero { width: 100%; max-width: 480px; margin: 0 auto; text-align: center; }

    /* Carita */
    .stage { position: relative; width: min(46vw, 25vh, 230px); margin: 44px auto 0; }
    .face { display: block; width: 100%; padding: 0; border: 0; background: none; cursor: pointer; -webkit-tap-highlight-color: transparent; touch-action: manipulation; animation: enter .7s cubic-bezier(.2, 1.5, .4, 1) both; }
    .face:focus-visible { outline: 3px solid #FFB547; outline-offset: 6px; border-radius: 50%; }
    .face svg { display: block; width: 100%; overflow: visible; animation: float 3.6s ease-in-out infinite; }
    .face.hop svg { animation: hop .5s cubic-bezier(.3, 0, .3, 1); }
    .stage::after { content: ""; display: block; width: 60%; height: 12px; margin: 8px auto 0; border-radius: 50%; background: #0A1328; animation: shadow 3.6s ease-in-out infinite; }
    .pupil { transform: translate(var(--px, 0px), var(--py, 0px)); transition: transform .18s ease-out; }
    .open { transform-origin: 256px 235px; transition: transform .07s; }
    .face.blink .open { transform: scaleY(.06); }
    .lid { transform: translateY(-50px); transition: transform .25s cubic-bezier(.3, 0, .2, 1.4); }
    .face[data-mood=reto] .lid { transform: none; }
    .happy, .flat { opacity: 0; }
    .face[data-mood=feliz] .open, .face[data-mood=plano] .open { opacity: 0; }
    .face[data-mood=feliz] .happy, .face[data-mood=plano] .flat { opacity: 1; }
    .bubble { position: absolute; left: 50%; bottom: calc(100% + 4px); transform: translateX(-50%); background: #fff; color: var(--bocho-noche); font-weight: 700; font-size: 16px; line-height: 1.2; white-space: nowrap; padding: 9px 15px; border-radius: 16px; animation: pop .35s .6s cubic-bezier(.2, 1.6, .4, 1) both; }
    .bubble::after { content: ""; position: absolute; left: calc(50% - 6px); top: calc(100% - 6px); width: 12px; height: 12px; background: #fff; transform: rotate(45deg); border-radius: 2px; }
    .bubble.again { animation: pop .3s cubic-bezier(.2, 1.6, .4, 1) both; }
    @keyframes enter { from { transform: translateY(40px) scale(.3); opacity: 0; } }
    @keyframes float { 50% { transform: translateY(-9px); } }
    @keyframes shadow { 50% { transform: scaleX(.82); } }
    @keyframes hop { 25% { transform: scale(1.08, .9); } 55% { transform: translateY(-26px) scale(.96, 1.05); } 85% { transform: scale(1.05, .95); } }
    @keyframes pop { from { transform: translateX(-50%) scale(.4); opacity: 0; } }

    .hero h1 { font-size: clamp(23px, 6.6vw, 34px); line-height: 1.15; margin: 14px 0 0; overflow-wrap: anywhere; text-wrap: balance; }
    .hero .today { font-size: 16px; color: #D6DEF2; margin: 12px 0 0; }
    .hero .hint { color: #A9B6D6; font-size: 14px; margin: 16px auto 0; max-width: 330px; }
    .hero .hint a { color: #fff; }

    .field { display: block; width: 100%; max-width: 340px; margin: 18px auto 0; padding: 13px 18px; text-align: center; font: 700 20px "DM Sans", system-ui, sans-serif; color: var(--bocho-noche); background: #fff; border: 3px solid #fff; border-radius: 18px; }
    .field::placeholder { color: #6B7690; font-weight: 500; }
    .field:focus { outline: 0; border-color: #FFB547; }
    .field-error { color: #FFC9BD; margin: 10px 0 0; }

    /* El botón, siempre a mano */
    .go { position: fixed; left: 0; right: 0; bottom: 0; z-index: 2; padding: 20px 20px calc(16px + env(safe-area-inset-bottom)); background: linear-gradient(rgba(20, 33, 61, 0), var(--bocho-noche) 45%); }
    .go a, .go button { display: block; width: 100%; max-width: 440px; margin: 0 auto; border: 0; font-family: inherit; cursor: pointer; padding: 14px 20px; text-align: center; text-decoration: none; color: var(--bocho-noche); background: #FFB547; border-radius: 18px; font-size: 20px; font-weight: 700; line-height: 1.2; box-shadow: 0 5px 0 #C97F12; transition: transform .08s, box-shadow .08s; }
    .go .also { margin-top: 10px; padding: 0; background: none; box-shadow: none; color: #fff; font-size: 15px; font-weight: 500; text-decoration: underline; }
    .go a small, .go button small { display: block; font-size: 14px; font-weight: 500; }
    .go a:active, .go button:active { transform: translateY(4px); box-shadow: 0 1px 0 #C97F12; }
    .go a:focus-visible, .go button:focus-visible { outline: 3px solid #fff; outline-offset: 3px; }

    @media (prefers-reduced-motion: reduce) {
        .night *, .night *::before, .night *::after { animation: none !important; transition: none !important; }
        .trail { display: none; }
    }
</style>
@endprepend
