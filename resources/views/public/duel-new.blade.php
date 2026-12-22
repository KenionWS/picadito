@extends('public.night')

@section('title', $copy['name'].' 1 vs 1 en Bocho')
@section('description', 'Retá a alguien y jueguen desde el celular, sin instalar nada. '.$copy['rules'])

@section('content')
<form class="hero" method="post" action="{{ route('duels.store', $game) }}">
    @csrf
    @include('public.face', ['lines' => ['¿A quién retamos?', 'Yo miro', '¿Y si perdés?', '¡No me toques el ojo!']])

    <h1>{{ $copy['name'] }} 1 vs 1</h1>
    <p class="today">{{ $copy['rules'] }}</p>
    @include('public.duel-name')
    <p class="hint">@foreach ($others as $code => $other)O si no, <a href="{{ route('duels.create', $code) }}">{{ mb_strtolower($other['name']) }} 1 vs 1</a>.@endforeach</p>

    <div class="go"><button>Armar el duelo<small>Después le mandás el link a tu rival</small></button></div>
</form>
@endsection
