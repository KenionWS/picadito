@extends('admin.layout')

@section('title', 'Estadísticas')

@php
    $url = fn (?string $d) => $d ? route('admin.statistics', ['dia' => $d]) : '#';
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
    $date = \Carbon\CarbonImmutable::parse($day)->locale('es');
@endphp

@push('head')
<style>
    :root { --serie-vuelven: #2F5BFF; --serie-nuevos: #D98200; }
    .daynav { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .daynav .off { opacity: .4; pointer-events: none; }
    .stat small { display: block; color: var(--gris); font-size: 12px; margin-top: 2px; }
    .card > h2:first-child { margin-top: 0; }
    .funnel { display: grid; gap: 8px; margin-top: 12px; }
    .funnel > div { display: grid; grid-template-columns: 90px 1fr 92px; gap: 10px; align-items: center; font-size: 14px; }
    .track { background: #f4ede3; border-radius: 4px; }
    .num { text-align: right; font-variant-numeric: tabular-nums; }
    .ranking { max-height: 420px; overflow-y: auto; margin-top: 10px; }
    .ranking table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ranking td { padding: 7px 6px; border-top: 1px solid var(--borde); }
    .ranking tr:first-child td { border-top: 0; }
    .ranking td:first-child { width: 44px; color: var(--gris); }
    .ranking a { color: inherit; text-decoration: none; }
    .ranking a:hover { text-decoration: underline; }
    /* Gráficos de columnas */
    .cols { display: flex; align-items: flex-end; height: 150px; border-bottom: 1px solid var(--borde); margin-top: 28px; }
    .cols > * { flex: 1; max-width: 40px; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; position: relative; padding: 0 2px; text-decoration: none; }
    .cols > *:hover, .cols > *:focus-visible { background: #faf6ee; }
    .cols > .on { background: #eef2ff; }
    .cols i { display: block; flex: none; background: var(--serie-vuelven); border-radius: 4px 4px 0 0; }
    .cols i.new { background: var(--serie-nuevos); }
    .cols i.new + i { margin-top: 2px; border-radius: 0; }
    .cols em { font-style: normal; font-size: 12px; color: var(--bocho-noche); text-align: center; }
    .cols [data-tip]:hover::after, .cols [data-tip]:focus-visible::after { content: attr(data-tip); position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%); background: var(--bocho-noche); color: #fff; font-size: 12px; line-height: 1.4; padding: 6px 9px; border-radius: 6px; white-space: pre; z-index: 5; pointer-events: none; }
    .cols [data-tip]:nth-child(-n+3)::after { left: 0 !important; transform: none !important; }
    .cols [data-tip]:nth-last-child(-n+3):nth-child(n+8)::after { left: auto !important; right: 0; transform: none !important; }
    .axis { display: flex; font-size: 11px; color: var(--gris); margin-top: 4px; }
    .axis span { flex: 1; max-width: 40px; width: 0; display: flex; justify-content: center; white-space: nowrap; }
    .legend { display: flex; gap: 16px; font-size: 13px; color: var(--gris); }
    .legend span::before { content: ""; display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; background: var(--serie-vuelven); }
    .legend .new::before { background: var(--serie-nuevos); }
    .scroll-x { overflow-x: auto; }
    table.list tr.on td { background: #eef2ff; }
    table.list td.num, table.list th.num { text-align: right; }
</style>
@endpush

@section('content')
    <div class="row" style="justify-content:space-between;margin-bottom:14px">
        <h1 style="margin:0">Estadísticas</h1>
        <div class="daynav">
            <a class="btn ghost small {{ $previousDay ? '' : 'off' }}" href="{{ $url($previousDay) }}">← Anterior</a>
            <form method="GET"><input type="date" name="dia" value="{{ $day }}" min="{{ $firstDay }}" max="{{ $today }}" onchange="if (this.value) this.form.submit()" aria-label="Elegir día"></form>
            <a class="btn ghost small {{ $nextDay ? '' : 'off' }}" href="{{ $url($nextDay) }}">Siguiente →</a>
            @if ($day !== $today)<a class="btn small" href="{{ route('admin.statistics') }}">Hoy</a>@endif
        </div>
    </div>

    <div class="row" style="margin-bottom:14px">
        <b style="font-size:18px">{{ ucfirst($date->translatedFormat('l d/m/Y')) }}</b>
        @if ($challenge)
            <span>{{ $challenge->gameType->emoji }} {{ $challenge->gameType->name }} #{{ $challenge->number }}</span>
            @if ($challenge->status === 'voided')<span class="badge red">Anulado</span>@elseif ($day === $today)<span class="badge green">En juego</span>@endif
            <a class="muted" href="{{ route('admin.challenge', ['day' => $day]) }}">Ver el desafío y las respuestas</a>
        @endif
    </div>

    @if ($since)
        <div class="card row" style="justify-content:space-between;margin-bottom:14px">
            <span>🧹 Cuentan desde el <b>{{ $since->format('d/m/Y') }}</b> a las <b>{{ $since->format('H:i') }}</b>. Lo anterior no suma, pero sigue guardado.</span>
            @if (auth('admin')->user()->canEdit())
                <form method="POST" action="{{ route('admin.statistics.restart.undo') }}" onsubmit="return confirm('¿Volver a contar todo, también las pruebas?')">@csrf @method('DELETE')<button class="btn ghost small">Volver a contar todo</button></form>
            @endif
        </div>
    @endif

    <div class="grid stats" style="margin-bottom:12px">
        <div class="stat"><b>{{ $users[$day]->new }}</b><span>usuarios nuevos</span><small>{{ $users[$day]->new ? $users[$day]->named.' ya '.($users[$day]->named === 1 ? 'eligió' : 'eligieron').' nombre' : 'nadie escribió por primera vez' }}</small></div>
        <div class="stat"><b>{{ $users[$day]->total }}</b><span>usuarios en total</span><small>{{ $day === $today ? 'hasta ahora' : 'al cerrar ese día' }}</small></div>
    </div>

    @if (! $challenge)
        <div class="card" style="margin-bottom:16px"><p style="margin:0">No hay juego publicado para ese día.</p></div>
    @elseif ($beforeStart)
        <div class="card" style="margin-bottom:16px"><p style="margin:0">Este día es anterior a cuando empezaste de cero: sus partidas no cuentan.</p></div>
    @elseif (! $stats)
        <div class="card" style="margin-bottom:16px"><p style="margin:0">El desafío de este día se anuló: sus partidas no cuentan.</p></div>
    @else
        <div class="grid stats" style="margin-bottom:16px">
            <div class="stat"><b>{{ $stats['players'] }}</b><span>jugaron</span><small>{{ $stats['new'] }} por primera vez</small></div>
            <div class="stat"><b>{{ $pct($stats['retained_pct']) }}</b><span>volvieron del día anterior</span>
                <small>{{ $stats['previous'] ? $stats['retained'].' de '.$stats['previous_players'].' que jugaron el '.$stats['previous']->game_day->format('d/m') : 'fue el primer día' }}</small></div>
            <div class="stat"><b>{{ $pct($stats['finished_pct']) }}</b><span>terminaron la partida</span><small>{{ $stats['finished'] }} de {{ $stats['players'] }}</small></div>
            <div class="stat"><b>{{ $pct($stats['win_pct']) }}</b><span>ganaron</span><small>de los que terminaron</small></div>
            <div class="stat"><b>{{ $stats['avg_score'] ?? '—' }}</b><span>puntaje promedio</span><small>sobre 100</small></div>
            <div class="stat"><b>{{ $stats['minutes'] === null ? '—' : str_replace('.', ',', (string) $stats['minutes']) }}</b><span>minutos por partida</span><small>la mitad tardó menos</small></div>
            <div class="stat"><b>{{ $stats['referred'] }}</b><span>llegaron invitados</span><small>con el link de otro jugador</small></div>
        </div>

        <div class="grid two" style="margin-bottom:16px">
            <div class="card">
                <h2>🔔 Aviso del juego</h2>
                @php($n = $stats['notice'])
                @if ($n['sent'] + $n['failed'] === 0)
                    <p class="muted" style="margin:0">Ese día no se mandó el aviso.</p>
                @else
                    <p style="margin:0"><b style="font-size:24px">{{ $pct($n['played_pct']) }}</b> de los que lo recibieron jugaron después.</p>
                    <div class="funnel">
                        @foreach (['Enviados' => $n['sent'], 'Les llegó' => $n['arrived'], 'Lo leyeron' => $n['read'], 'Jugaron' => $n['played'], 'Terminaron' => $n['finished']] as $label => $value)
                            @php($share = $n['sent'] ? round($value / $n['sent'] * 100) : 0)
                            <div><span>{{ $label }}</span><div class="track"><div class="bar" style="width:{{ $share }}%"></div></div>
                                <span class="num">{{ $value }} <span class="muted">({{ $share }}%)</span></span></div>
                        @endforeach
                    </div>
                    <p class="muted">Pudieron leerlo más: quien tiene apagada la confirmación de lectura no aparece{{ $n['telegram'] ? ', y Telegram no avisa si lo leyeron ('.$n['telegram'].' de los envíos)' : '' }}.{{ $n['failed'] ? ' Fallaron '.$n['failed'].' envíos.' : '' }}</p>
                    @if ($n['missing']->isNotEmpty())
                        <details><summary>Les llegó y no jugaron ({{ $n['missing']->count() }})</summary>
                            <p style="line-height:1.9;margin:8px 0 0">@foreach ($n['missing'] as $u)<a class="badge gray" style="text-decoration:none" href="{{ route('admin.conversations.show', $u->user_id) }}">{{ $u->alias }}</a> @endforeach</p>
                        </details>
                    @endif
                @endif
            </div>

            <div class="card">
                <h2>¿A qué hora juegan?</h2>
                @php($maxHour = max(1, max($stats['hours'])))
                <div class="cols">
                    @foreach ($stats['hours'] as $h => $count)
                        <div tabindex="0" data-tip="De {{ $h }} a {{ $h + 1 }} h: {{ $count }} {{ $count === 1 ? 'partida' : 'partidas' }}">
                            @if ($count && $count === $maxHour)<em>{{ $count }}</em>@endif
                            <i style="height:{{ round($count / $maxHour * 85, 1) }}%"></i>
                        </div>
                    @endforeach
                </div>
                <div class="axis">@for ($h = 0; $h < 24; $h++)<span>{{ $h % 3 === 0 ? $h : '' }}</span>@endfor</div>
                <p class="muted" style="margin-bottom:0">Hora en que empezaron la partida.</p>
            </div>
        </div>
    @endif

    <div class="grid two" style="margin-bottom:16px">
        @foreach ([
            ['🏆 Ranking del día', $date->format('d/m'), $daily, 'score', 'Nadie terminó la partida ese día.'],
            ['📅 Ranking semanal', 'del '.\Carbon\Carbon::parse($week[0])->format('d/m').' al '.\Carbon\Carbon::parse($week[1])->format('d/m'), $weekly, 'points', 'Nadie sumó puntos esa semana.'],
        ] as [$title, $when, $rows, $field, $empty])
            <div class="card">
                <div class="row" style="justify-content:space-between"><b style="font-size:18px">{{ $title }}</b><span class="muted">{{ $when }} · {{ $rows->count() }} {{ $rows->count() === 1 ? 'jugador' : 'jugadores' }}</span></div>
                @if ($rows->isEmpty())
                    <p class="muted" style="margin-bottom:0">{{ $empty }}</p>
                @else
                    <div class="ranking"><table>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ [1 => '🥇', 2 => '🥈', 3 => '🥉'][$row->position] ?? $row->position }}</td>
                                <td><a href="{{ route('admin.conversations.show', $row->user_id) }}">{{ $row->alias }}</a>
                                    @isset($row->plays)<span class="muted">· {{ $row->plays }} {{ $row->plays === 1 ? 'partida' : 'partidas' }}</span>@endisset</td>
                                <td class="num"><b>{{ $row->{$field} }}</b></td>
                            </tr>
                        @endforeach
                    </table></div>
                @endif
            </div>
        @endforeach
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
                    <a href="{{ $url($r->day) }}" class="{{ $r->day === $day ? 'on' : '' }}" aria-label="{{ $r->date->format('d/m') }}: {{ $r->players }} jugadores"
                       data-tip="{{ $r->date->format('d/m').' · '.$r->game."\n".($r->voided ? 'Anulado' : $r->players.' jugadores, '.$r->new.' por primera vez') }}">
                        @if ($r->players && ($r->day === $day || $r->players === $maxDay))<em>{{ $r->players }}</em>@endif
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
                        <tr class="{{ $r->day === $day ? 'on' : '' }}">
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
        <p class="muted" style="margin-bottom:0">Los 30 días hasta el {{ $date->format('d/m') }}. Cada navegador cuenta una vez por día. En las ligas, el invitado cuenta para quien la maneja.</p>
    </div>

    <div class="grid two">
        <div class="card">
            <h2>¿Qué juego funciona mejor?</h2>
            <div class="scroll-x"><table class="list">
                <thead><tr><th>Juego</th><th class="num">Días</th><th class="num">Jugadores por día</th><th class="num">Terminan</th><th class="num">Ganan</th><th class="num">Puntaje</th></tr></thead>
                <tbody>
                @foreach ($games as $g)
                    <tr><td style="white-space:nowrap">{{ $g->emoji }} {{ $g->game }}</td><td class="num">{{ $g->days }}</td><td class="num">{{ $g->players }}</td><td class="num">{{ $pct($g->finished_pct) }}</td><td class="num">{{ $pct($g->win_pct) }}</td><td class="num">{{ $g->avg_score ?? '—' }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
            <p class="muted" style="margin-bottom:0">Con pocos días de cada juego, tomalo como una pista y no como una conclusión.</p>
        </div>
        <div class="card">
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
    </div>

    @if (auth('admin')->user()->canEdit())
        <div class="card" style="margin-top:16px">
            <h2>🧹 Empezar de cero</h2>
            <p>Para que tus pruebas no se mezclen con lo que hace la gente: las estadísticas pasan a contar solo desde ahora. No se borra nada y lo podés deshacer. Los rankings, las rachas y las cuentas quedan igual.</p>
            <p class="muted">@if ($excluded->isNotEmpty())No cuentan: @foreach ($excluded as $u)<a href="{{ route('admin.conversations.show', $u) }}">{{ $u->displayName() }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach @endif Para que una cuenta tuya no cuente nunca, abrila en Conversaciones y tocá <b>No contar en estadísticas</b>.</p>
            <form method="POST" action="{{ route('admin.statistics.restart') }}" onsubmit="return confirm('¿Contar solo desde ahora? Lo que hizo la gente hasta este momento también deja de sumar. Se puede deshacer.')">@csrf<button class="btn">Contar desde ahora</button></form>
        </div>
    @endif
@endsection
