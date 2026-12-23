@extends('admin.layout')

@section('title', 'Por día')

@php
    $url = fn (?string $d) => $d ? route('admin.statistics', ['dia' => $d]) : '#';
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
    $date = \Carbon\CarbonImmutable::parse($day)->locale('es');
@endphp

@include('admin.statistics.style')

@section('content')
    <div class="row" style="justify-content:space-between;margin-bottom:14px">
        <h1 style="margin:0">Por día</h1>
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

    @include('admin.statistics.since')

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

    <h2>Rankings</h2>
    <p class="muted" style="margin-top:0">El juego del día y los extras de Telegram suman por separado.</p>
    <div class="grid rankings">
        @foreach ([
            ['🏆 Ranking del día', $date->format('d/m'), $daily, 'score', 'Nadie terminó la partida ese día.'],
            ['📅 Ranking semanal', 'del '.\Carbon\Carbon::parse($week[0])->format('d/m').' al '.\Carbon\Carbon::parse($week[1])->format('d/m'), $weekly, 'points', 'Nadie sumó puntos esa semana.'],
            ['🏆 Extras: ranking del día', $date->format('d/m'), $extraDaily, 'points', 'Nadie terminó un extra ese día.', true],
            ['📅 Extras: ranking semanal', 'del '.\Carbon\Carbon::parse($week[0])->format('d/m').' al '.\Carbon\Carbon::parse($week[1])->format('d/m'), $extraWeekly, 'points', 'Nadie sumó puntos en los extras esa semana.', true],
        ] as $board)
            @php([$title, $when, $rows, $field, $empty] = $board)
            <div class="card">
                <div class="row" style="justify-content:space-between"><b style="font-size:18px">{{ $title }}</b> <span>@if (! isset($board[5]))@include('admin.channel-icon', ['channel' => 'whatsapp']) @endif @include('admin.channel-icon', ['channel' => 'telegram'])</span><span class="muted">{{ $when }} · {{ $rows->count() }} {{ $rows->count() === 1 ? 'jugador' : 'jugadores' }}</span></div>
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

    @include('admin.statistics.reset')
@endsection
