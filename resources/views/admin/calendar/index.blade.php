@extends('admin.layout')

@section('title', 'Calendario')

@include('admin.calendar.style')

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($weekdays = \App\Bot\BotUi::WEEKDAYS)
    <h1>Calendario</h1>
    @include('admin.calendar.tabs')

    <form method="POST" action="{{ route('admin.calendar.weekly') }}" class="card">
        @csrf
        <div class="row" style="justify-content:space-between;margin-bottom:10px">
            <b>Semana tipo</b>
            @if ($canEdit)<button class="btn small">Guardar semana</button>@endif
        </div>
        <div class="week">
            @foreach ($weekdays as $n => $name)
                <label><span>{{ $name }}</span>
                    <select name="weekly[{{ $n }}]" @disabled(! $canEdit)>
                        @foreach ($games as $g)
                            <option value="{{ $g->id }}" @selected(($weekly[$n] ?? null) == $g->id)>{{ $g->emoji }} {{ $g->name }}{{ $g->is_active ? '' : ' (inactivo)' }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    </form>

    @php($levels = [1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'])
    @php($months = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'])
    <div class="month-head">
        <a class="btn ghost small" href="{{ route('admin.calendar', ['desde' => $prev]) }}" aria-label="Semanas anteriores">←</a>
        <h2>{{ $start->day }} {{ $months[$start->month] }} – {{ $end->day }} {{ $months[$end->month] }} {{ $end->year }}</h2>
        @if ($next)
            <a class="btn ghost small" href="{{ route('admin.calendar', ['desde' => $next]) }}" aria-label="Semanas siguientes">→</a>
        @endif
        @unless ($isCurrent)<a class="btn ghost small" href="{{ route('admin.calendar') }}">Volver a hoy</a>@endunless
    </div>
    <p class="muted" style="margin-top:0">
        De hoy en adelante, cada día muestra lo que elegiría el sistema: el contenido aprobado más viejo de ese juego con la dificultad que le toca según la <a href="{{ route('admin.settings') }}">curva semanal</a>.
        Para cambiar el juego de un día tocá <b>Elegir juego</b> y elegí el juego y cuál de sus contenidos sale; lo fijado tiene prioridad. Un día que ya salió, como hoy después de la hora de salida, se cambia con <b>Cambiar</b>.
    </p>

    <div class="legend muted">
        <span><i class="dot published"></i> Publicado</span>
        <span><i class="dot assigned"></i> Asignado a mano</span>
        <span><i class="dot auto"></i> Automático</span>
        <span><i class="dot problem"></i> Falta algo</span>
    </div>

    <div class="month">
        @foreach ($weekdays as $name)<div class="dow">{{ $name }}</div>@endforeach
        @foreach ($weeks as $week)
            @foreach ($week as $d)
                @php($editable = $canEdit && ! $d['past'] && $d['source'] !== 'published')
                <div class="cell {{ $d['day'] === $today ? 'today' : '' }} {{ $d['past'] ? 'past' : '' }} src-{{ $d['problem'] ? 'problem' : $d['source'] }}">
                    <div class="cell-top">
                        <span class="num"><span class="dow-inline">{{ $weekdays[$d['weekday']] }} </span>@php($date = \Carbon\Carbon::parse($d['day'])){{ $date->day }}@if ($date->day === 1 || $loop->parent->first && $loop->first) <small>{{ $months[$date->month] }}</small>@endif</span>
                        @if ($d['day'] === $today)<span class="badge orange">Hoy</span>@endif
                        @if ($d['override'] && $d['source'] !== 'published')<span class="badge orange" title="{{ $d['override']->note }}">Fijado</span>@endif
                    </div>

                    @if ($d['game'])
                        <div class="game">{{ $d['game']->emoji }} {{ $d['game']->name }}</div>
                    @elseif ($d['past'])
                        <div class="muted">Sin desafío</div>
                    @endif

                    @if ($d['content'])
                        <a class="content" href="{{ route('admin.content.edit', $d['content']) }}" title="{{ \App\Admin\ContentSummary::of($d['content']) }}">#{{ $d['content']->id }} {{ \App\Admin\ContentSummary::of($d['content']) }}</a>
                    @endif

                    <div class="meta">
                        @if ($d['content'])<span class="lvl lvl-{{ $d['content']->difficulty }}">{{ $levels[$d['content']->difficulty] ?? $d['content']->difficulty }}</span>@endif
                        @if ($d['source'] === 'published')
                            <span class="muted">#{{ $d['challenge']->number }} · {{ $d['challenge']->players_count ?? 0 }} {{ ($d['challenge']->players_count ?? 0) === 1 ? 'jugó' : 'jugaron' }}</span>
                        @elseif (! $d['past'] && $d['target'] && (! $d['content'] || $d['content']->difficulty !== $d['target']))
                            <span class="muted">Curva: {{ $levels[$d['target']] }}</span>
                        @endif
                    </div>

                    @if ($d['override']?->note)<div class="muted note">{{ $d['override']->note }}</div>@endif
                    @if ($d['problem'])<div class="field-error">⚠️ {{ $d['problem'] }}</div>@endif
                    @if ($d['warning'])<div class="warn">⚠️ {{ $d['warning'] }}</div>@endif

                    @if ($editable)
                        <div class="cell-actions">
                            <button type="button" class="btn ghost small" onclick="openDay(@js($d['day']), @js($d['game']?->id), @js($d['source'] === 'assigned' ? $d['content']?->id : null), @js($d['override']?->note), @js($d['source'] === 'auto' && $d['content'] ? '#'.$d['content']->id.' '.\App\Admin\ContentSummary::of($d['content']) : null))">Elegir juego</button>
                            @if ($d['override'])
                                <form method="POST" action="{{ route('admin.calendar.override.destroy', $d['day']) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn ghost small" title="Vuelve a la semana tipo">Quitar</button>
                                </form>
                            @endif
                        </div>
                    @elseif ($d['source'] === 'published' && $d['day'] >= $today)
                        <div class="cell-actions">
                            <a class="btn ghost small" href="{{ route('admin.challenge', ['day' => $d['day']]) }}">Ver</a>
                            @if ($canEdit)<a class="btn ghost small" href="{{ route('admin.challenge', ['day' => $d['day']]) }}#cambiar">Cambiar</a>@endif
                        </div>
                    @endif
                </div>
            @endforeach
        @endforeach
    </div>

    <dialog id="day-dialog">
        <form method="POST" action="{{ route('admin.calendar.override') }}">
            @csrf
            <h2 style="margin-top:0">Elegir juego del <span id="day-label"></span></h2>
            <input type="hidden" name="game_day" id="day-input">
            <label class="field"><span>Juego</span>
                <select name="game_type_id" id="game-select" onchange="filterContent()">
                    @foreach ($games as $g)
                        <option value="{{ $g->id }}">{{ $g->emoji }} {{ $g->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>¿Cuál sale?</span>
                <select name="content_item_id" id="content-select">
                    <option value="">Automático (el aprobado más viejo)</option>
                    @foreach ($content as $gameId => $items)
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}" data-game="{{ $gameId }}">#{{ $item->id }} {{ \App\Admin\ContentSummary::of($item) }}{{ $item->status === 'scheduled' ? ' (ya asignado)' : '' }}</option>
                        @endforeach
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Nota (opcional)</span><input name="note" id="note-input" maxlength="200" placeholder="Ej.: especial Día del Padre"></label>
            <div class="row" style="justify-content:flex-end">
                <button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancelar</button>
                <button class="btn">Guardar</button>
            </div>
        </form>
    </dialog>
@endsection

@push('scripts')
<script>
    const dialog = document.getElementById('day-dialog');

    const autoOption = document.querySelector('#content-select option[value=""]');
    const autoText = autoOption.textContent;
    let auto = {};

    function filterContent() {
        const game = document.getElementById('game-select').value;
        const select = document.getElementById('content-select');
        [...select.options].forEach(o => { if (o.dataset.game) o.hidden = o.dataset.game !== game; });
        if (select.selectedOptions[0]?.hidden) select.value = '';
        // Qué saldría solo, si se deja el juego que ya tocaba ese día.
        autoOption.textContent = auto.content && String(auto.game) === game ? 'Automático: sale ' + auto.content : autoText;
    }

    function openDay(day, gameId, contentId, note, autoContent) {
        const [y, m, d] = day.split('-');
        document.getElementById('day-label').textContent = d + '/' + m + '/' + y;
        document.getElementById('day-input').value = day;
        auto = { game: gameId, content: autoContent };
        if (gameId) document.getElementById('game-select').value = gameId;
        filterContent();
        document.getElementById('content-select').value = contentId || '';
        document.getElementById('note-input').value = note || '';
        dialog.showModal();
    }
</script>
@endpush
