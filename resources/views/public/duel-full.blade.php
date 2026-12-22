@extends('public.night')

@section('title', $copy['name'].' 1 vs 1 en Bocho')
@section('robots', 'noindex')

@section('content')
<div class="hero">
    @include('public.face', ['rest' => 'mira', 'lines' => ['Llegaste tarde', 'Armá el tuyo', '¡No me toques el ojo!']])

    <h1>{{ $duel->name(0) }} y {{ $duel->name(1) }} ya están jugando</h1>
    <p class="today">Este duelo es de ellos dos. Armá uno y elegí a quién retar.</p>
    @if ($telegramUrl)<p class="hint">¿Estás jugando este duelo en Telegram? Seguilo en el chat de Bocho.</p>@endif
</div>
<div class="go"><a href="{{ route('duels.create', $duel->game) }}">Armar mi duelo<small>Gratis, sin instalar nada</small></a></div>
@endsection
