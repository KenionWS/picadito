@extends('public.night')

@section('title', "Te invitaron a la liga {$league->name}")
@section('description', 'Un juego corto por día en Bocho, y cada semana se ve quién gana. Gratis.')
@section('robots', 'noindex')

@push('head')
<style>
    .hero .league { display: block; color: #FFB547; font-size: clamp(36px, 11vw, 60px); line-height: 1.05; letter-spacing: -.02em; margin-top: 6px; }
    .crowd { display: flex; justify-content: center; margin: 18px 0 0; }
    .crowd i { width: 38px; height: 38px; margin: 0 -4px; border-radius: 50%; border: 3px solid var(--bocho-noche); display: flex; align-items: center; justify-content: center; gap: 3px; animation: enter .5s calc(.7s + var(--i) * .1s) cubic-bezier(.2, 1.5, .4, 1) both; }
    .crowd i::before, .crowd i::after { content: ""; width: 9px; height: 9px; margin-bottom: 4px; border-radius: 3px; background: radial-gradient(circle at 65% 40%, var(--bocho-noche) 0 2px, #fff 2.5px); }
</style>
@endpush

@section('content')
<div class="hero">
    @include('public.face', ['lines' => ['¿Entrás o arrugás?', 'Te están esperando', 'Los lunes arranca de cero', 'Usá el bocho', '¡No me toques el ojo!']])

    <h1>Te invitaron a la liga <span class="league">{{ $league->name }}</span></h1>
    <div class="crowd" aria-hidden="true">
        @foreach (array_slice(['#2F5BFF', '#2E9E6A', '#C9553F', '#7A5CE0', '#B97A12', '#3F7F9E'], 0, $members) as $i => $color)<i style="--i:{{ $i }};background:{{ $color }}"></i>@endforeach
    </div>
    <p class="today">{{ $members === 1 ? 'Ya hay 1 persona' : "Ya hay $members personas" }}.<br>Un juego corto por día, y cada semana se ve quién gana.</p>

    @include('public.install')
    <p class="hint">¿Ya jugás a Bocho por WhatsApp? Antes mandá TELEGRAM por ahí, así entrás con tu misma cuenta.</p>
</div>

<div class="go"><a href="{{ $telegramUrl }}">Entrar a la liga<small>Gratis, en Telegram</small></a></div>
@include('public.clicked')
@endsection
