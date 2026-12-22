@extends('public.night')

@section('title', 'Duelos 1 vs 1 en Bocho')
@section('description', 'Elegí un juego, mandale el link a alguien y jueguen desde el celular, sin instalar nada.')

@push('head')
<style>
    .choose { max-width: 720px; }
    .choose .stage { width: min(32vw, 17vh, 150px); }
    .choose .duels { margin-top: 22px; text-align: left; }
    .night footer { padding-bottom: 28px; } /* acá no hay botón fijo */
</style>
@endpush

@section('content')
<div class="hero choose">
    @include('public.face', ['lines' => ['¿A qué jugamos?', '¿A quién retamos?', 'Elegí uno']])

    <h1>Duelos 1 vs 1</h1>
    <p class="today">Elegí un juego y mandale el link a tu rival. Se juega acá mismo, sin instalar nada.</p>
    @include('public.duel-cards')
</div>
@endsection
