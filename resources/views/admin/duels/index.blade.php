@extends('admin.layout')

@section('title', 'Duelos')

@php
    $names = array_map(fn ($rules) => $rules::NAME, \App\Duels\Duels::GAMES);
    $link = fn (array $change) => route('admin.duels', array_filter(array_merge($filters, ['todos' => $all ? 1 : null], $change)));
@endphp

@push('head')
<style>
    .stat small { display: block; color: var(--gris); font-size: 12px; margin-top: 2px; }
    @media (min-width: 761px) { table.list td { white-space: nowrap; } }
    .scroll-x { overflow-x: auto; }
    table.list td.num, table.list th.num { text-align: right; }
    .player a { color: inherit; }
    .player small, .result small { display: block; color: var(--gris); }
    .won { font-weight: 700; }
    .rounds { margin: 6px 0 0; padding: 0; list-style: none; color: var(--gris); font-size: 13px; }
    summary { cursor: pointer; }
</style>
@endpush

@section('content')
    <h1>Duelos 1 vs 1</h1>
    <p class="muted" style="margin-top:0">
        @if ($all)
            Están todos, también los de tus pruebas. <a href="{{ $link(['todos' => null]) }}">Ver solo los que cuentan en Estadísticas</a>.
        @elseif ($since || $excluded->isNotEmpty())
            @if ($since)Cuentan los armados desde el {{ $since->format('d/m/Y') }} a las {{ $since->format('H:i') }}.@endif
            @if ($excluded->isNotEmpty())No están los de {{ $excluded->map->displayName()->join(', ', ' y ') }}.@endif
            <a href="{{ $link(['todos' => 1]) }}">Ver todos</a>.
        @endif
        A los dos meses sin movimiento, un duelo se borra.
    </p>

    <div class="grid stats" style="margin-bottom:16px">
        <div class="stat"><b>{{ $totals->created }}</b><span>duelos armados</span><small>{{ $games->map(fn ($n, $game) => $n.' de '.$names[$game])->join(', ', ' y ') }}</small></div>
        <div class="stat"><b>{{ $totals->accepted }}</b><span>aceptados</span><small>{{ $totals->created ? round($totals->accepted / $totals->created * 100).'% de los armados' : '' }}</small></div>
        <div class="stat"><b>{{ $totals->rounds }}</b><span>partidas terminadas</span></div>
        <div class="stat"><b>{{ $brought->unique()->count() }}</b><span>usuarios nuevos</span><small>entraron al bot porque los retaron</small></div>
    </div>

    <form method="GET" class="row" style="margin-bottom:12px">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Buscar por nombre" aria-label="Buscar por nombre">
        <select name="juego" aria-label="Juego" onchange="this.form.submit()">
            <option value="">Todos los juegos</option>
            @foreach ($names as $code => $name)<option value="{{ $code }}" @selected($filters['juego'] === $code)>{{ $name }}</option>@endforeach
        </select>
        <select name="estado" aria-label="Estado" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            @foreach ($states as $code => $name)<option value="{{ $code }}" @selected($filters['estado'] === $code)>{{ $name }}</option>@endforeach
        </select>
        @if ($all)<input type="hidden" name="todos" value="1">@endif
        <button class="btn ghost">Buscar</button>
        @if (array_filter($filters))<a href="{{ $link(['juego' => null, 'estado' => null, 'q' => null]) }}">Limpiar</a>@endif
    </form>

    @if ($duels->isEmpty())
        <p class="card muted">{{ array_filter($filters) ? 'No hay duelos con esos filtros.' : 'Todavía no hay duelos.' }}</p>
    @else
        <div class="scroll-x"><table class="list stack">
            <thead><tr><th>Armado</th><th>Juego</th><th>Retó</th><th>A quién</th><th>Estado</th><th>Resultado</th></tr></thead>
            <tbody>
            @foreach ($duels as $duel)
                @php($leader = $duel->wins(0) <=> $duel->wins(1))
                <tr>
                    <td data-label="Armado">{{ $duel->created_at->format('d/m H:i') }}</td>
                    <td data-label="Juego">{{ $names[$duel->game] }}</td>
                    @foreach ([0, 1] as $seat)
                        <td class="player" data-label="{{ $seat ? 'A quién' : 'Retó' }}"><div>
                            @if (! $duel->isTaken($seat) && $duel->{"p{$seat}_name"} === null)
                                <span class="muted">Nadie todavía</span>
                            @else
                                <span class="{{ $leader === ($seat ? -1 : 1) ? 'won' : '' }}">@if ($id = $duel->{"p{$seat}_user_id"})<a href="{{ route('admin.conversations.show', $id) }}">{{ $duel->name($seat) }}</a>@else{{ $duel->name($seat) }}@endif</span>
                                @if ($seat === 1 && isset($brought[$duel->id]))<span class="badge green">Usuario nuevo</span>@endif
                                <small>{{ $duel->{"p{$seat}_user_id"} ? 'Con cuenta' : 'En la web, sin cuenta' }}</small>
                            @endif
                        </div></td>
                    @endforeach
                    <td data-label="Estado"><div>
                        @if ($duel->status === 'waiting')<span class="badge yellow">Sin aceptar</span>
                        @elseif ($duel->status === 'playing')<span class="badge orange">Jugando</span><br><small class="muted">Le toca a {{ $duel->name($duel->state['turn']) }}</small>
                        @elseif (! $duel->isSeriesOver())<span class="badge orange">Falta la siguiente</span>
                        @else<span class="badge green">Terminado</span>
                        @endif
                    </div></td>
                    <td class="result" data-label="Resultado"><div>
                        @if ($duel->wins(0) + $duel->wins(1) + $duel->ties === 0)
                            <span class="muted">—</span>
                        @else
                            @php($score = $duel->wins(0).' – '.$duel->wins(1))
                            @php($summary = $leader === 0 ? 'Van iguales' : 'Va ganando '.$duel->name($leader > 0 ? 0 : 1))
                            @if ($duel->rounds->isEmpty())
                                <b>{{ $score }}</b>
                            @else
                                <details>
                                    <summary><b>{{ $score }}</b></summary>
                                    <ul class="rounds">
                                        @foreach ($duel->rounds as $round)
                                            <li>{{ $round->finished_at->format('d/m H:i') }}: {{ $round->winner_seat === null ? 'empate' : 'ganó '.$duel->name($round->winner_seat) }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            <small>{{ $duel->status === 'finished' && $duel->isSeriesOver() && $leader !== 0 && array_sum($duel->series()) === $duel->wins(0) + $duel->wins(1) + $duel->ties ? 'Ganó '.$duel->name($leader > 0 ? 0 : 1) : $summary }}{{ $duel->ties ? ' · '.$duel->ties.($duel->ties === 1 ? ' empate' : ' empates') : '' }}</small>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <p class="muted">Primero, los que se movieron último. El resultado suma todas las partidas entre los dos, también las revanchas de otros días. Tocalo para ver quién ganó cada una (se guarda desde el 23/12/2026).</p>
        {{ $duels->links('admin.pagination') }}
    @endif

    @if ($top->isNotEmpty())
        <h2>Quiénes retan más</h2>
        <div class="scroll-x" style="max-width:560px"><table class="list">
            <thead><tr><th>Jugador</th><th class="num">Armó</th><th class="num">Le aceptaron</th></tr></thead>
            <tbody>
            @foreach ($top as $row)
                <tr><td class="player">@if ($row->user_id)<a href="{{ route('admin.conversations.show', $row->user_id) }}">{{ $row->name }}</a>@else{{ $row->name }} <span class="muted">en la web</span>@endif</td><td class="num">{{ $row->created }}</td><td class="num">{{ $row->accepted }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
@endsection
