@extends('admin.layout')

@section('title', 'Evolución')

@php
    $url = fn (string $d) => route('admin.statistics', ['dia' => $d]);
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
@endphp

@include('admin.statistics.style')

@section('content')
    <h1>Evolución</h1>
    @include('admin.statistics.since')

    <div class="card" style="margin-bottom:16px">
        <h2>La comunidad ahora</h2>
        <div class="grid stats">
            <div class="stat"><b>{{ $community['registered'] }}</b><span>registrados</span></div>
            <div class="stat"><b>{{ $community['active_week'] }}</b><span>jugaron en los últimos 7 días</span></div>
            <div class="stat"><b>{{ $community['reachable'] }}</b><span>les podés escribir ahora</span></div>
            <div class="stat"><b>{{ $community['telegram'] }}</b><span>tienen Telegram</span></div>
            <div class="stat"><b>{{ $community['notices_off'] }}</b><span>apagaron el aviso</span></div>
            <div class="stat"><b>{{ $community['unsubscribed'] }}</b><span>se dieron de baja</span></div>
        </div>
        @if ($community['streaks']->isNotEmpty())
            <h2>🔥 Rachas más largas</h2>
            @foreach ($community['streaks'] as $u)
                <div class="row" style="justify-content:space-between;padding:4px 0"><a style="color:inherit" href="{{ route('admin.conversations.show', $u) }}">{{ $u->displayName() }}</a><span>{{ $u->current_streak }} días</span></div>
            @endforeach
        @endif
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="row" style="justify-content:space-between"><h2 style="margin:0">Jugadores por día</h2>
            <div class="legend"><span>Ya habían jugado</span><span class="new">Primera vez</span></div></div>
        @if ($evolution->isEmpty())
            <p class="muted">Todavía no salió ningún juego{{ $since ? ' desde que empezaste de cero' : '' }}.</p>
        @else
            @php($maxDay = max(1, $evolution->max('players')))
            <div class="cols">
                @foreach ($evolution as $r)
                    <a href="{{ $url($r->day) }}" aria-label="{{ $r->date->format('d/m') }}: {{ $r->players }} jugadores"
                       data-tip="{{ $r->date->format('d/m').' · '.$r->game."\n".($r->voided ? 'Anulado' : $r->players.' jugadores, '.$r->new.' por primera vez') }}">
                        @if ($r->players && $r->players === $maxDay)<em>{{ $r->players }}</em>@endif
                        @if ($r->new)<i class="new" style="height:{{ round($r->new / $maxDay * 85, 1) }}%"></i>@endif
                        @if ($r->returning)<i style="height:{{ round($r->returning / $maxDay * 85, 1) }}%"></i>@endif
                    </a>
                @endforeach
            </div>
            <div class="axis">@foreach ($evolution as $i => $r)<span>{{ $evolution->count() <= 8 || $i % 4 === 0 ? $r->date->format('d/m') : '' }}</span>@endforeach</div>

            <div class="scroll-x" style="margin-top:16px;max-height:440px;overflow-y:auto">
                <table class="list">
                    <thead><tr><th>Día</th><th>Juego</th><th class="num" title="Escribieron al bot por primera vez ese día">Usuarios nuevos</th><th class="num">Usuarios total</th><th class="num">Jugaron</th><th class="num" title="Jugaron por primera vez">1ª partida</th><th class="num" title="De los que jugaron el día anterior, cuántos jugaron este">Volvieron</th><th class="num">Terminaron</th><th class="num">Ganaron</th><th class="num">Puntaje</th><th class="num" title="De los que recibieron el aviso, cuántos jugaron después">Aviso → jugó</th></tr></thead>
                    <tbody>
                    @foreach ($evolution->reverse() as $r)
                        <tr>
                            <td style="white-space:nowrap"><a href="{{ $url($r->day) }}">{{ $r->date->locale('es')->translatedFormat('D d/m') }}</a></td>
                            <td>{{ $r->emoji }} {{ $r->game }}@if ($r->voided) <span class="badge red">Anulado</span>@endif</td>
                            <td class="num">{{ $users[$r->day]->new }}</td><td class="num">{{ $users[$r->day]->total }}</td>
                            <td class="num"><b>{{ $r->players }}</b></td><td class="num">{{ $r->new }}</td><td class="num">{{ $pct($r->retained_pct) }}</td>
                            <td class="num">{{ $pct($r->finished_pct) }}</td><td class="num">{{ $pct($r->win_pct) }}</td><td class="num">{{ $r->avg_score ?? '—' }}</td>
                            <td class="num">{{ $r->notice_arrived ? $pct($r->notice_pct).' ('.$r->notice_played.' de '.$r->notice_arrived.')' : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted" style="margin-bottom:0">{{ $evolution->count() === 1 ? 'Último juego.' : 'Últimos '.$evolution->count().' juegos.' }} Tocá un día para verlo entero.</p>
        @endif
    </div>

    <div class="card" style="margin-bottom:16px">
        <h2>📣 Invitaciones</h2>
        <div class="grid stats">
            <div class="stat"><b>{{ $invitations['opens'] }}</b><span>abrieron la página</span><small>del desafío o de una liga</small></div>
            <div class="stat"><b>{{ $invitations['clicks'] }}</b><span>tocaron para jugar</span><small>desde esa página</small></div>
            <div class="stat"><b>{{ $invitations['arrived'] }}</b><span>usuarios nuevos invitados</span><small>le escribieron al bot</small></div>
            <div class="stat"><b>{{ $invitations['finished'] }}</b><span>terminaron una partida</span><small>de esos nuevos</small></div>
            <div class="stat"><b>{{ $duels['created'] }}</b><span>duelos 1 vs 1 armados</span><small>@if ($duels['games']){{ collect($duels['games'])->map(fn ($n, $game) => $n.' de '.\App\Duels\Duels::GAMES[$game]::NAME)->join(', ', ' y ') }}; @endif{{ $duels['accepted'] }} aceptados, {{ $duels['rounds'] }} partidas terminadas. <a href="{{ route('admin.duels') }}">Ver quién retó a quién</a></small></div>
        </div>
        <p class="muted" style="margin-bottom:0">Los últimos 30 días. Cada navegador cuenta una vez por día. En las ligas, el invitado cuenta para quien la maneja.</p>
    </div>

    @include('admin.statistics.reset')
@endsection
