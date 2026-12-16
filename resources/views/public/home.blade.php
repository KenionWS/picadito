@extends('public.layout')

@push('head')
<style>
    h1 { font-size: clamp(32px, 6vw, 48px); line-height: 1.1; margin: 24px 0 12px; }
    .lead { font-size: 19px; color: var(--gris); margin: 0 0 28px; max-width: 560px; }
    .how { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin: 40px 0; }
    .how div { background: #fff; border: 1px solid var(--borde); border-radius: 14px; padding: 16px; }
    .how b { display: block; margin-bottom: 4px; }
    h2 { font-size: 22px; margin: 40px 0 12px; }
    .today { display: flex; align-items: center; gap: 14px; background: #fff; border: 2px solid var(--bocho-azul, #2F5BFF); border-radius: 14px; padding: 14px 16px; margin: 0 0 28px; max-width: 560px; }
    .today .emoji { font-size: 32px; line-height: 1; }
    .today small { display: block; color: var(--gris); font-size: 13px; text-transform: uppercase; letter-spacing: .04em; }
    .today strong { font-size: 19px; }
    .games { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 12px; padding: 0; margin: 0; list-style: none; }
    .games li { background: #fff; border: 1px solid var(--borde); border-radius: 14px; padding: 14px 16px; }
    .games li.on { border-color: var(--bocho-azul, #2F5BFF); }
    .games b { display: block; margin-bottom: 2px; }
    .games li > span { color: var(--gris); font-size: 15px; }
    .tag { display: inline-block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #fff; background: var(--bocho-azul, #2F5BFF); border-radius: 99px; padding: 1px 8px; margin-left: 6px; vertical-align: 2px; }
</style>
@endpush

@section('content')
    <h1>Usá el bocho.</h1>
    <p class="lead">Un juego distinto cada día, por {{ $telegramOnly ? 'Telegram' : ($telegramUrl ? 'WhatsApp o Telegram' : 'WhatsApp') }}. Un ratito para pensar vos, sin IA: una partida por día y el ranking es con todos.</p>

    @if ($todayGame)
        <div class="today">
            <span class="emoji">{{ $todayGame->emoji }}</span>
            <div><small>Hoy se juega</small><strong>{{ $todayGame->name }}</strong></div>
        </div>
    @endif

    @include('public.play')

    <div class="how">
        <div><b>1. Escribile al bot</b>Tocá el botón y {{ $telegramUrl ? 'empezá la charla' : 'mandá el mensaje que aparece' }}.</div>
        <div><b>2. Jugá el desafío del día</b>Sale uno nuevo todas las mañanas.</div>
        <div><b>3. Compartí tu resultado</b>Sin spoilers, con un link para que tus amigos jueguen.</div>
    </div>

    @if ($games->isNotEmpty())
        <h2>Los juegos</h2>
        <p class="lead" style="font-size:16px;margin-bottom:16px">Van rotando: cada día te toca uno distinto.</p>
        <ul class="games">
            @foreach ($games as $game)
                <li class="{{ $todayGame?->code === $game['code'] ? 'on' : '' }}">
                    <b>{{ $game['emoji'] }} {{ $game['name'] }}@if ($todayGame?->code === $game['code'])<span class="tag">Hoy</span>@endif</b>
                    <span>{{ $game['tagline'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
