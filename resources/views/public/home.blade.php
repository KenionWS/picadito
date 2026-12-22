@extends('public.night')

@push('head')
<style>
    .night main.wrap { justify-content: flex-start; max-width: 860px; }
    .home-face .stage { width: min(56vw, 30vh, 270px); }
    .hero h1.big { font-size: clamp(46px, 14vw, 72px); line-height: .98; letter-spacing: -.04em; margin-top: 16px; }
    .hero .lead { font-size: 18px; color: #D6DEF2; margin: 14px auto 0; max-width: 400px; }

    .now { display: inline-flex; align-items: center; gap: 14px; text-align: left; margin: 22px auto 0; padding: 12px 22px 12px 16px; border-radius: 18px; background: #1B2B50; border: 2px solid #FFB547; animation: enter .6s .5s cubic-bezier(.2, 1.5, .4, 1) both; }
    .now .emoji { font-size: 36px; line-height: 1; animation: wiggle 3s 1.5s ease-in-out infinite; }
    .now small { display: block; font-size: 14px; font-weight: 500; line-height: 1.2; }
    .now strong { font-size: 22px; line-height: 1.2; }
    @keyframes wiggle { 0%, 80%, 100% { transform: none; } 84%, 92% { transform: rotate(-14deg); } 88%, 96% { transform: rotate(14deg); } }

    .night h2 { font-size: clamp(28px, 8vw, 40px); line-height: 1.1; letter-spacing: -.02em; text-align: center; margin: 72px 0 6px; }
    .night .sub { color: #D6DEF2; text-align: center; margin: 0 0 22px; }
    .steps, .games { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
    .steps { grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); margin-top: 22px; }
    .steps li, .games li { background: #1B2B50; border: 2px solid #35497D; border-radius: 18px; }
    .steps li { display: flex; align-items: center; gap: 14px; padding: 14px; }
    .steps img { width: 64px; height: 64px; flex: none; border-radius: 16px; }
    .steps b { display: block; font-size: 18px; line-height: 1.25; }
    .steps span, .games span { color: #C3CEE8; font-size: 15px; line-height: 1.4; }
    .games { grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
    .games li { display: grid; grid-template-columns: 44px 1fr; column-gap: 12px; align-items: center; padding: 14px 16px; }
    .games .emoji { font-size: 34px; line-height: 1; grid-row: span 2; }
    .games b { font-size: 18px; line-height: 1.3; }
    .games li.on { border-color: #FFB547; }
    .games .tag { display: inline-block; margin-left: 8px; padding: 1px 9px; border-radius: 99px; background: #FFB547; color: var(--bocho-noche); font-size: 13px; font-weight: 700; vertical-align: 2px; }
    .soon { opacity: 0; transform: translateY(26px) scale(.96); }
    .soon.in { opacity: 1; transform: none; transition: opacity .35s, transform .5s cubic-bezier(.2, 1.4, .4, 1); transition-delay: calc(var(--d, 0) * 70ms); }
    .duels { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
    .versus { display: flex; align-items: center; gap: 16px; padding: 18px; border: 2px solid #FFB547; border-radius: 18px; background: #1B2B50; color: #D6DEF2; font-size: 16px; line-height: 1.35; text-decoration: none; }
    .versus .emoji { font-size: 28px; white-space: nowrap; }
    .versus b { display: block; color: #fff; font-size: 22px; }
    .old { text-align: center; color: #A9B6D6; font-size: 15px; margin: 40px 0 0; }
    .old a { color: #fff; }
</style>
@endpush

@section('content')
<div class="hero home-face">
    @include('public.face', ['rest' => 'mira', 'lines' => ['¿Jugamos?', 'Sin IA: pensás vos', 'Un juego por día', 'Dale, es un ratito', '¿Y? ¿Venís?']])

    <h1 class="big">Usá el bocho.</h1>
    <p class="lead">Un juego distinto cada día. Una sola partida, y el ranking es con todos.</p>

    @if ($todayGame)
        <div class="now">
            <span class="emoji">{{ $todayGame->emoji }}</span>
            <div><small>Hoy se juega</small><strong>{{ $todayGame->name }}</strong></div>
        </div>
    @endif
</div>

<h2>Así de fácil</h2>
<ul class="steps">
    @foreach ([
        ['pensando', 'Entrá', 'Tocá el botón y '.($telegramUrl ? 'elegí tu nombre.' : 'mandá el mensaje que aparece.')],
        ['casi', 'Jugá el del día', 'Sale uno nuevo todas las mañanas.'],
        ['ganaste', 'Desafiá a alguien', 'Mandale tu resultado, sin spoilers, y que intente ganarte.'],
    ] as $i => [$mood, $title, $text])
        <li data-soon style="--d:{{ $i }}"><img src="{{ route('brand', "cara-$mood.svg") }}" alt="" width="64" height="64"><div><b>{{ $title }}</b><span>{{ $text }}</span></div></li>
    @endforeach
</ul>

@if ($games->isNotEmpty())
    <h2>Los juegos</h2>
    <p class="sub">Van rotando: cada día te toca uno distinto.</p>
    <ul class="games">
        @foreach ($games as $game)
            <li data-soon class="{{ $todayGame?->code === $game['code'] ? 'on' : '' }}">
                <span class="emoji">{{ $game['emoji'] }}</span>
                <b>{{ $game['name'] }}@if ($todayGame?->code === $game['code'])<span class="tag">Hoy</span>@endif</b>
                <span>{{ $game['tagline'] }}</span>
            </li>
        @endforeach
    </ul>
@endif

<h2>Contra alguien</h2>
<p class="sub">Mandás el link y se juega acá mismo, sin instalar nada.</p>
<div class="duels">
    <a class="versus" data-soon href="{{ route('duels.create', 'tateti') }}"><span class="emoji">🔵🟠</span><span><b>Tateti</b>Tres fichas, y la más vieja se borra.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'buscaminas') }}"><span class="emoji">💣</span><span><b>Buscaminas</b>Gana quien encuentra más minas.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'cuatro-en-linea') }}"><span class="emoji">🔴</span><span><b>4 en línea</b>La ficha cae: juntá cuatro seguidas.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'codigo-secreto') }}"><span class="emoji">🔐</span><span><b>Código secreto</b>Escondé tu número y descubrí el del otro.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'reversi') }}"><span class="emoji">⚪</span><span><b>Reversi</b>Encerrá sus fichas y te las quedás.</span></a>
</div>

@if ($telegramUrl)
    <p class="old">¿Ya jugabas por WhatsApp? <a href="{{ $playUrl }}">Seguí por ahí</a>.</p>
@endif

<div class="go">
    <a href="{{ $telegramUrl ?? $playUrl }}">{{ $telegramUrl ? 'Jugar en Telegram' : 'Jugar en WhatsApp' }}<small>Gratis, un ratito por día</small></a>
    @if ($telegramUrl && ! $telegramOnly)<a class="also" href="{{ $playUrl }}">Jugar en WhatsApp</a>@endif
</div>

@push('scripts')
<script>
// Las tarjetas entran saltando cuando aparecen. Sin JavaScript o sin animaciones, están a la vista desde el principio.
if ('IntersectionObserver' in window && ! matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const seen = new IntersectionObserver(entries => entries.forEach(e => {
        if (e.isIntersecting) { e.target.classList.add('in'); seen.unobserve(e.target); }
    }), { threshold: .15 });
    document.querySelectorAll('[data-soon]').forEach(el => { el.classList.add('soon'); seen.observe(el); });
}
</script>
@endpush
@endsection
