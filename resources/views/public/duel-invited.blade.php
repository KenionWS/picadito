@extends('public.night')

@section('title', $duel->name(0).' te reta '.$copy['dare'].'. ¿Te animás?')
@section('description', 'Se juega desde el celular, sin instalar nada. '.$copy['rules'])
@section('robots', 'noindex')

@section('content')
<form class="hero" method="post" action="{{ route('duels.join', [$duel->game, $duel->code]) }}">
    @csrf
    @include('public.face', ['lines' => ['¿Te animás?', 'Yo no arrugaría', 'Dale, es un ratito', '¡No me toques el ojo!']])

    <h1>{{ $duel->name(0) }} te reta {{ $copy['dare'] }}</h1>
    <p class="today">{{ $copy['rules'] }}</p>
    @include('public.duel-name')

    <div class="go">
        <button>Acepto el duelo<small>Empezás vos</small></button>
        @if ($telegramUrl)<a class="also" href="{{ $telegramUrl }}">Prefiero jugar en Telegram</a>@endif
    </div>
</form>
@endsection
