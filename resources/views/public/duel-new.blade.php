@extends('public.night')

@section('title', $copy['name'].' 1 vs 1 en Bocho')
@section('description', 'Retá a alguien y jueguen desde el celular, sin instalar nada. '.$copy['rules'])

@section('content')
<form class="hero" method="post" action="{{ route('duels.store', $game) }}">
    @csrf
    @include('public.face', ['lines' => ['¿A quién retamos?', 'Yo miro', '¿Y si perdés?']])

    <h1>{{ $copy['name'] }} 1 vs 1</h1>
    <p class="today">{{ $copy['rules'] }}</p>
    @include('public.duel-name')
    <p class="hint">Es al mejor de 3. Tenés un duelo por día, y cuenta recién cuando tu rival acepta.</p>
    <p class="hint others">O si no: @foreach ($others as $code => $other)<a href="{{ route('duels.create', $code) }}">{{ $other['name'] }}</a>{{ $loop->last ? '.' : ' · ' }}@endforeach</p>

    <div class="go"><button>Armar el duelo<small>Después le mandás el link a tu rival</small></button></div>
</form>
@endsection
