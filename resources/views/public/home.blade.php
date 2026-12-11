@extends('public.layout')

@push('head')
<style>
    h1 { font-size: clamp(32px, 6vw, 48px); line-height: 1.1; margin: 24px 0 12px; }
    .lead { font-size: 19px; color: var(--gris); margin: 0 0 28px; max-width: 560px; }
    .how { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin: 40px 0; }
    .how div { background: #fff; border: 1px solid var(--borde); border-radius: 14px; padding: 16px; }
    .how b { display: block; margin-bottom: 4px; }
    h2 { font-size: 22px; margin: 40px 0 12px; }
    ul.week { list-style: none; padding: 0; margin: 0; background: #fff; border: 1px solid var(--borde); border-radius: 14px; overflow: hidden; }
    ul.week li { display: flex; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--borde); }
    ul.week li:first-child { border-top: 0; }
    ul.week span { color: var(--gris); }
</style>
@endpush

@section('content')
    <h1>Usá el bocho.</h1>
    <p class="lead">Un juego distinto cada día, por WhatsApp. Un ratito para pensar vos, sin IA: una partida por día y el ranking es con todos.</p>

    <a class="cta" href="{{ $playUrl }}">Jugar en WhatsApp</a>

    <div class="how">
        <div><b>1. Escribile al bot</b>Tocá el botón y mandá el mensaje que aparece.</div>
        <div><b>2. Jugá el desafío del día</b>Sale uno nuevo todas las mañanas.</div>
        <div><b>3. Compartí tu resultado</b>Sin spoilers, con un link para que tus amigos jueguen.</div>
    </div>

    @if ($games->isNotEmpty())
        <h2>La semana</h2>
        <ul class="week">
            @foreach ($games as $game)
                <li><span>{{ $game['day'] }}</span><strong>{{ $game['name'] }} {{ $game['emoji'] }}</strong></li>
            @endforeach
        </ul>
    @endif
@endsection
