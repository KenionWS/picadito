@extends('public.night')

@section('title', $duel->name(0).' te reta al tateti. ¿Te animás?')
@section('description', 'Tres fichas cada uno, y la más vieja se borra. Se juega desde el celular, sin instalar nada.')
@section('robots', 'noindex')

@section('content')
<form class="hero" method="post" action="{{ route('duels.join', $duel->code) }}">
    @csrf
    @include('public.face', ['lines' => ['¿Te animás?', 'Yo no arrugaría', 'Dale, es un ratito', '¡No me toques el ojo!']])

    <h1>{{ $duel->name(0) }} te reta al tateti</h1>
    <p class="today">Cada uno tiene <b>3 fichas</b>. Al poner la cuarta, se borra la más vieja.</p>
    @include('public.duel-name')

    <div class="go">
        <button>Acepto el duelo<small>Empezás vos</small></button>
        @if ($telegramUrl)<a class="also" href="{{ $telegramUrl }}">Prefiero jugar en Telegram</a>@endif
    </div>
</form>
@endsection
