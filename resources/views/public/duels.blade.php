@extends('public.night')

@section('title', 'Duelos 1 vs 1 en Bocho')
@section('description', 'Elegí un juego, mandale el link a alguien y jueguen desde el celular, sin instalar nada.')

@push('head')
<style>
    .choose { max-width: 720px; }
    .choose .stage { width: min(32vw, 17vh, 150px); }
    .choose .duels { margin-top: 22px; text-align: left; }
    @unless ($spent) .night footer { padding-bottom: 28px; } @endunless /* sin botón fijo */
</style>
@endpush

@section('content')
<div class="hero choose">
    @if ($spent)
        @include('public.face', ['rest' => 'mira', 'lines' => $open ? ['Te están esperando', 'Todavía falta', '¿Seguimos?'] : ['Mañana, otro', 'Uno por día', 'Volvé mañana']])

        <h1>{{ $open ? 'Ya elegiste el duelo de hoy' : 'Ya jugaste el duelo de hoy' }}</h1>
        <p class="today">{{ $open ? 'Es' : 'Fue' }} {{ $copy['dare'] }}, contra {{ $rival }}. Mañana elegís otro. Si alguien te manda un link, igual podés aceptar.</p>
    @else
        @include('public.face', ['lines' => ['¿A qué jugamos?', '¿A quién retamos?', 'Elegí uno']])

        <h1>Duelos 1 vs 1</h1>
        <p class="today">Elegí un juego y mandale el link a tu rival. Tenés un duelo por día, al mejor de 3.</p>
    @endif
    @include('public.duel-cards')
</div>
@if ($spent)
    <div class="go">
        @if ($open)
            <a href="{{ $spent->url() }}">Seguir el duelo<small>Contra {{ $rival }}</small></a>
        @else
            <a href="{{ $dailyUrl }}">Jugar el juego del día<small>Gratis, un ratito por día</small></a>
        @endif
    </div>
@endif
@endsection
