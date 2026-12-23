@extends('admin.layout')

@section('title', 'Hoy')

@push('head')
<style>
    .day-card { background: var(--bocho-noche); color: #fff; border-radius: 22px; padding: 22px 24px; }
    .day-card .head { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
    .day-card .emoji { font-size: 40px; line-height: 1; }
    .day-card .name { flex: 1; min-width: 180px; }
    .day-card small { display: block; color: #C3CEE8; font-size: 14px; }
    .day-card strong { font-size: 26px; line-height: 1.2; letter-spacing: -.02em; }
    .day-card .nums { display: flex; flex-wrap: wrap; gap: 14px 40px; margin-top: 20px; }
    .day-card .nums b { display: block; font-size: 32px; line-height: 1.1; letter-spacing: -.02em; }
    .day-card .nums span { color: #C3CEE8; font-size: 14px; }
    .todo { margin-top: 16px; border: 2px solid var(--bocho-ambar); }
    .todo h2, .sends h2 { margin: 0; }
    .todo ul { list-style: none; margin: 8px 0 0; padding: 0; }
    .todo li { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-top: 1px solid var(--borde); }
    .todo li:first-child { border-top: 0; }
    .todo li:last-child { padding-bottom: 0; }
    .todo .emoji { font-size: 22px; }
    .todo .what { flex: 1; min-width: 0; }
    .all-good { display: flex; align-items: center; gap: 14px; margin-top: 16px; }
    .sends { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-top: 16px; }
    .sends .card { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; }
    .sends .btn { margin-top: 6px; }
    .sends .muted { flex: 1; }
    .days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
    .days > div { background: #fff; border: 2px solid transparent; border-radius: 16px; padding: 12px; font-size: 13px; line-height: 1.35; min-width: 0; overflow-wrap: anywhere; }
    .days > .now { border-color: var(--bocho-azul); }
    .days > .bad { border-color: var(--bocho-ambar); }
    .days b { display: block; margin: 4px 0 2px; font-size: 14px; }
    @media (max-width: 1000px) {
        .days { grid-template-columns: 1fr; }
        .days > div { display: grid; grid-template-columns: 76px 1fr; column-gap: 10px; }
        .days > div > :first-child { grid-row: span 2; }
        .days b { margin: 0; }
    }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($people = fn (int $n) => $n === 1 ? '1 persona' : "$n personas")
    @php($n = fn ($v) => number_format($v, 0, ',', '.'))
    <div class="row" style="justify-content:space-between;margin-bottom:16px">
        <h1 style="margin:0">Hoy</h1>
        <span class="muted">{{ ucfirst($date->translatedFormat('l j \d\e F')) }}</span>
    </div>

    @if ($challenge)
        <section class="day-card">
            <div class="head">
                <span class="emoji">{{ $challenge->gameType->emoji }}</span>
                <div class="name">
                    <small>Juego del día · {{ ['live' => 'en juego', 'closed' => 'cerrado', 'voided' => 'anulado'][$challenge->status] ?? '' }}</small>
                    <strong>{{ $challenge->gameType->name }} #{{ $challenge->number }}</strong>
                </div>
                <a class="btn" href="{{ route('admin.challenge') }}">Ver detalle</a>
            </div>
            <div class="nums">
                <div><b>{{ $stats['players'] }}</b><span>{{ $stats['players'] === 1 ? 'jugador' : 'jugadores' }}</span></div>
                <div><b>{{ $stats['in_progress'] }}</b><span>jugando ahora</span></div>
                <div><b>{{ $stats['win_pct'] !== null ? $stats['win_pct'].'%' : '—' }}</b><span>ganaron</span></div>
                <div><b>{{ $stats['avg_score'] ?? '—' }}</b><span>puntaje promedio</span></div>
            </div>
        </section>
    @endif

    @if ($pending)
        <section class="card todo">
            <h2>Para resolver</h2>
            <ul>
                @foreach ($pending as $p)
                    <li>
                        <span class="emoji">{{ $p['icon'] }}</span>
                        <div class="what"><b>{{ $p['text'] }}</b><div class="muted">{{ $p['note'] }}</div></div>
                        <a class="btn ghost small" href="{{ $p['url'] }}">{{ $p['action'] }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @else
        <section class="card all-good">
            <img src="{{ route('brand', 'cara-ganaste.svg') }}" alt="" width="56" height="56">
            <div><b>No hay nada para resolver</b><div class="muted">La semana tiene juegos y no hay mensajes esperando.</div></div>
        </section>
    @endif

    <div class="sends">
        @if ($notice)
            <section class="card">
                <h2>🔔 Aviso del juego</h2>
                <div class="muted">{{ $notice['sent'] }} ya avisados. {{ $notice['pending'] ? 'Faltan '.$people($notice['pending']).' que todavía no jugaron.' : 'No falta nadie.' }}</div>
                @error('notice')<div class="field-error">{{ $message }}</div>@enderror
                @if ($canEdit && $notice['pending'])
                    <form method="POST" action="{{ route('admin.challenge.notice', $challenge) }}" onsubmit="if (! confirm('¿Mandar el juego de hoy a {{ $people($notice['pending']) }}?')) return false; this.querySelector('button').disabled = true;">
                        @csrf
                        <button class="btn small">Avisar a {{ $notice['pending'] }}</button>
                    </form>
                @endif
            </section>
        @endif

        <section class="card">
            <h2>Extra de Telegram</h2>
            <div><b>{{ $extra['name'] }}</b> · {{ $extra['players'] === 1 ? '1 jugador' : $extra['players'].' jugadores' }}</div>
            <div class="muted">{{ $extra['sent'] }} ya avisados. {{ $extra['pending'] ? 'Faltan '.$people($extra['pending']).'.' : 'No falta nadie.' }}</div>
            @if ($canEdit && $extra['pending'])
                <form method="POST" action="{{ route('admin.photos.notify') }}" onsubmit="if (! confirm('¿Avisar por Telegram a {{ $people($extra['pending']) }}?')) return false; this.querySelector('button').disabled = true;">
                    @csrf
                    <button class="btn small">Avisar a {{ $extra['pending'] }}</button>
                </form>
            @endif
        </section>

        <section class="card">
            <h2>⚔️ Duelos 1 vs 1</h2>
            <div><b>{{ $duels['created'] === 1 ? '1 armado hoy' : $duels['created'].' armados hoy' }}</b></div>
            <div class="muted">{{ $duels['created'] ? ($duels['accepted'] === 1 ? '1 aceptado' : $duels['accepted'].' aceptados').' · '.($duels['rounds'] === 1 ? '1 partida terminada' : $duels['rounds'].' partidas terminadas') : 'Todavía nadie retó a nadie.' }}</div>
            <a class="btn ghost small" href="{{ route('admin.duels') }}">Ver quién retó a quién</a>
        </section>

        @if ($results)
            <section class="card">
                <h2>🌙 Resumen del día</h2>
                <div class="muted">
                    {{ $resultsHour ? "Sale solo a las $resultsHour." : 'El envío automático está apagado.' }}
                    {{ $results['received'] }} ya lo recibieron y {{ $results['eligible'] === 1 ? 'falta 1' : 'faltan '.$results['eligible'] }}.
                </div>
                <a class="btn ghost small" href="{{ route('admin.challenge') }}#resumen">Ver y enviar</a>
            </section>
        @endif

        <section class="card">
            <h2>WhatsApp este mes</h2>
            <div class="muted">{{ $n($usage['total']) }} de {{ $n($usage['free']) }} mensajes gratis ({{ $usage['percent'] }}%).</div>
            <div class="track" style="width:100%"><div class="bar" style="width:{{ $usage['percent'] }}%"></div></div>
            <a class="btn ghost small" href="{{ route('admin.challenge') }}#mensajes">Ver detalle</a>
        </section>
    </div>

    <div class="row" style="justify-content:space-between;margin:28px 0 10px">
        <h2 style="margin:0">Lo que viene</h2>
        <a href="{{ route('admin.calendar') }}">Ver calendario</a>
    </div>
    <div class="days">
        @foreach ($week as $i => $d)
            <div class="{{ $i === 0 ? 'now' : '' }} {{ $d['problem'] ? 'bad' : '' }}">
                <span class="muted">{{ $i === 0 ? 'Hoy' : ucfirst($d['date']->translatedFormat('D j')) }}</span>
                <b>{{ $d['problem'] ? '⚠️ ' : '' }}{{ $d['game'] ? $d['game']->emoji.' '.$d['game']->name : 'Sin juego' }}</b>
                <span class="muted">{{ $d['extra'] }}</span>
            </div>
        @endforeach
    </div>
@endsection
