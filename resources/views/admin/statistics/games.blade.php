@extends('admin.layout')

@section('title', 'Por juego')

@php($pct = fn ($v) => $v === null ? '—' : $v.'%')
@include('admin.statistics.style')

@section('content')
    <h1>Por juego</h1>
    @include('admin.statistics.since')
    <p class="muted" style="margin-top:0">Los que llevan más gente por día van primero. Con pocos días de cada juego, tomalo como una pista y no como una conclusión.</p>

    <div class="card" style="margin-bottom:16px">
        <h2>@include('admin.channel-icon', ['channel' => 'whatsapp']) @include('admin.channel-icon', ['channel' => 'telegram']) Juego del día</h2>
        @if ($games->isEmpty())
            <p class="muted" style="margin:0">Todavía no salió ningún juego.</p>
        @else
        <div class="scroll-x"><table class="list">
            <thead><tr><th>Juego</th><th class="num">Días</th><th class="num">Jugadores por día</th><th class="num">Terminan</th><th class="num">Ganan</th><th class="num">Puntaje</th></tr></thead>
            <tbody>
            @foreach ($games as $g)
                <tr><td style="white-space:nowrap">{{ $g->emoji }} {{ $g->game }}</td><td class="num">{{ $g->days }}</td><td class="num">{{ $g->players }}</td><td class="num">{{ $pct($g->finished_pct) }}</td><td class="num">{{ $pct($g->win_pct) }}</td><td class="num">{{ $g->avg_score ?? '—' }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
            <p class="muted" style="margin-bottom:0">Los últimos 30 juegos.</p>
        @endif
    </div>

    <div class="card" style="margin-bottom:16px">
        <h2>@include('admin.channel-icon', ['channel' => 'telegram']) Extras de Telegram</h2>
        @if ($extras->isEmpty())
            <p class="muted" style="margin:0">En los últimos 30 días no salió ningún extra.</p>
        @else
            <div class="scroll-x"><table class="list">
                <thead><tr><th>Juego</th><th class="num">Días</th><th class="num">Jugadores por día</th><th class="num">Terminan</th><th class="num">Puntaje</th></tr></thead>
                <tbody>
                @foreach ($extras as $g)
                    <tr><td style="white-space:nowrap">{{ $g->game }}</td><td class="num">{{ $g->days }}</td><td class="num">{{ $g->players }}</td><td class="num">{{ $pct($g->finished_pct) }}</td><td class="num">{{ $g->avg_score ?? '—' }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
            <details style="margin-top:14px">
                <summary><b>Día por día</b></summary>
                <div class="scroll-x" style="margin-top:10px"><table class="list">
                    <thead><tr><th>Día</th><th>Juego</th><th class="num">Empezaron</th><th class="num">Terminaron</th><th class="num">Puntaje</th></tr></thead>
                    <tbody>
                    @foreach ($extraDays as $d)
                        <tr><td style="white-space:nowrap"><a href="{{ route('admin.statistics', ['dia' => $d->day]) }}">{{ \Carbon\Carbon::parse($d->day)->locale('es')->translatedFormat('D d/m') }}</a></td><td style="white-space:nowrap">{{ $d->game }}</td><td class="num">{{ $d->players }}</td><td class="num">{{ $d->finished }}</td><td class="num">{{ $d->finished ? (int) round($d->score_sum / $d->finished) : '—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </details>
            <p class="muted" style="margin-bottom:0">Los últimos 30 días. Un extra sale solo si alguien entra a jugarlo.</p>
        @endif
    </div>

    <div class="card" style="margin-bottom:16px">
        <h2>⚔️ Duelos 1 vs 1</h2>
        @if (! $duels)
            <p class="muted">En los últimos 30 días nadie armó un duelo.</p>
        @else
            <div class="scroll-x"><table class="list">
                <thead><tr><th>Juego</th><th class="num">Armados</th><th class="num">Aceptados</th><th class="num">Partidas terminadas</th></tr></thead>
                <tbody>
                @foreach ($duels as $d)
                    <tr><td style="white-space:nowrap">{{ $d->game }}</td><td class="num">{{ $d->created }}</td><td class="num">{{ $d->accepted }}</td><td class="num">{{ $d->rounds }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
            <p class="muted">Los armados en los últimos 30 días.</p>
        @endif
        <a class="btn ghost small" href="{{ route('admin.duels') }}">Ver quién retó a quién y los resultados</a>
    </div>

    @include('admin.statistics.reset')
@endsection
