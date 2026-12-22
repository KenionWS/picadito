@extends('public.night')

@section('title', 'Tateti 1 vs 1 en Bocho')
@section('description', 'Tres fichas cada uno, y la más vieja se borra. Retá a alguien y jueguen desde el celular, sin instalar nada.')

@section('content')
<form class="hero" method="post" action="{{ route('duels.store') }}">
    @csrf
    @include('public.face', ['lines' => ['¿A quién retamos?', 'Yo miro', 'Tres fichas y listo', '¡No me toques el ojo!']])

    <h1>Tateti 1 vs 1</h1>
    <p class="today">Cada uno tiene <b>3 fichas</b>. Al poner la cuarta, se borra la más vieja.</p>
    @include('public.duel-name')

    <div class="go"><button>Armar el duelo<small>Después le mandás el link a tu rival</small></button></div>
</form>
@endsection
