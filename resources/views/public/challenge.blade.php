@extends('public.night')

@php
    $points = $play ? $play->score.' '.($play->score === 1 ? 'punto' : 'puntos') : null;
    $won = $play?->status === 'won';
    $headline = match (true) {
        ! $play => "$name te invita a jugar a Bocho",
        $won => "$name hizo $points en {$game->name}. ¿Le ganás?",
        default => "A $name le ganó {$game->name}. ¿Vos podés?",
    };
    $description = $play && ! $isToday
        ? 'Ese desafío ya pasó, pero hoy hay uno nuevo. Un juego corto por día, gratis.'
        : 'Un juego corto por día, gratis. Una sola partida: usá el bocho.';
    $button = match (true) {
        ! $play => 'Jugar ahora',
        $isToday => 'Acepto el desafío',
        default => 'Jugar el de hoy',
    };
    // Lo primero que dice la carita y lo que contesta al tocarla.
    $lines = [
        match (true) { ! $play => '¿Jugamos?', $won => '¿Te animás?', default => 'Le gané yo 😏' },
        'Usá el bocho', '¿Mucho para vos?', 'Sin IA, eh', '¡No me toques el ojo!', 'Dale, es un ratito',
    ];
@endphp

@section('title', $headline)
@section('description', $description)
@section('robots', 'noindex')

@push('head')
<style>
    .hero .score { display: block; font-size: clamp(84px, 27vw, 132px); font-weight: 700; line-height: .95; letter-spacing: -.04em; color: #FFB547; font-variant-numeric: tabular-nums; margin: 6px 0 2px; }
    .hero .score.done { animation: bump .4s cubic-bezier(.2, 1.6, .4, 1); }
    @keyframes bump { 40% { transform: scale(1.12); } }
    .hero .game { font-size: 18px; margin: 0; color: #D6DEF2; }
    .hero .game b { color: #fff; }
    .hero .ask { font-size: clamp(26px, 7.4vw, 36px); font-weight: 700; line-height: 1.1; margin: 14px 0 0; }
</style>
@endpush

@section('content')
<div class="hero">
    @include('public.face')

    @if ($won)
        <h1>{{ $name }} hizo <span class="score" data-score="{{ $play->score }}">{{ $play->score }}</span></h1>
        <p class="game">{{ $play->score === 1 ? 'punto' : 'puntos' }} en <b>{{ $game->emoji }} {{ $game->name }}</b></p>
        <p class="ask">¿Le ganás?</p>
    @elseif ($play)
        <h1>A {{ $name }} le ganó {{ $game->emoji }} {{ $game->name }}</h1>
        <p class="ask">¿Vos podés?</p>
    @else
        <h1>{{ $name }} te invita a jugar</h1>
        @if ($game)
            <p class="today">Hoy: <b>{{ $game->emoji }} {{ $game->name }}</b>@if ($tagline)<br>{{ mb_strtoupper(mb_substr($tagline, 0, 1)).mb_substr($tagline, 1) }}.@endif</p>
        @endif
    @endif
    @if ($play && ! $isToday)
        <p class="today">Ese desafío ya pasó.@if ($todayGame) Hoy se juega <b>{{ $todayGame->emoji }} {{ $todayGame->name }}</b>.@endif</p>
    @endif

    @includeWhen($onTelegram, 'public.install')
</div>

<div class="go"><a href="{{ $playUrl }}">{{ $button }}<small>Gratis, en {{ $onTelegram ? 'Telegram' : 'WhatsApp' }}</small></a></div>
@include('public.clicked')
@endsection
