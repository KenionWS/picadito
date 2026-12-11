@extends('admin.layout')

@section('title', 'Calendario')

@push('head')
<style>
    .week { display: grid; grid-template-columns: repeat(7, minmax(120px, 1fr)); gap: 8px; }
    @media (max-width: 900px) { .week { grid-template-columns: repeat(2, 1fr); } }
    .week label span { display: block; font-weight: 700; font-size: 13px; margin-bottom: 4px; }
    .week select { width: 100%; }
    td.day b { display: block; }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($weekdays = \App\Bot\BotUi::WEEKDAYS)
    <h1>Calendario</h1>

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

    <h2>Próximos 30 días</h2>
    @php($levels = [1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'])
    <p class="muted">"Automático" es lo que elegiría el sistema hoy: el contenido aprobado más viejo de ese juego con la dificultad que le toca al día según la <a href="{{ route('admin.settings') }}">curva semanal</a> (si no hay, la más cercana). Fijá un día para cambiar el juego o elegir el contenido a mano: lo asignado a mano tiene prioridad sobre la curva.</p>

    <table class="list">
        <thead><tr><th>Día</th><th>Juego</th><th>Contenido</th><th>Dificultad</th><th>Origen</th><th></th></tr></thead>
        <tbody>
        @foreach ($days as $d)
            <tr class="{{ $d['problem'] ? 'alert' : '' }}">
                <td class="day">
                    <b>{{ $weekdays[$d['weekday']] }} {{ \Carbon\Carbon::parse($d['day'])->format('d/m') }}</b>
                    @if ($d['day'] === $today)<span class="badge orange">Hoy</span>@endif
                </td>
                <td>{{ $d['game']?->emoji }} {{ $d['game']?->name ?? '—' }}</td>
                <td>
                    @if ($d['content'])
                        <a href="{{ route('admin.content.edit', $d['content']) }}">#{{ $d['content']->id }} {{ \App\Admin\ContentSummary::of($d['content']) }}</a>
                    @endif
                    @if ($d['problem'])<div class="field-error">⚠️ {{ $d['problem'] }}</div>@endif
                    @if ($d['override']?->note)<div class="muted">{{ $d['override']->note }}</div>@endif
                </td>
                <td style="white-space:nowrap">
                    @if ($d['content'])
                        {{ $levels[$d['content']->difficulty] ?? $d['content']->difficulty }}
                    @endif
                    <div class="muted">Curva: {{ $levels[$d['target']] }}</div>
                    @if ($d['warning'])<div class="field-error">⚠️ {{ $d['warning'] }}</div>@endif
                </td>
                <td>
                    @switch($d['source'])
                        @case('published') <span class="badge green">Publicado #{{ $d['challenge']->number }}</span> @break
                        @case('assigned') <span class="badge yellow">Asignado a mano</span> @break
                        @default <span class="badge gray">Automático</span>
                    @endswitch
                    @if ($d['override'] && $d['source'] !== 'published')<span class="badge orange">Día fijado</span>@endif
                </td>
                <td style="white-space:nowrap">
                    @if ($d['source'] === 'published')
                        @if ($d['day'] === $today)<a class="btn ghost small" href="{{ route('admin.challenge') }}">Ver</a>@endif
                    @elseif ($canEdit)
                        <button type="button" class="btn ghost small" onclick="openDay(@js($d['day']), @js($d['game']?->id), @js($d['source'] === 'assigned' ? $d['content']?->id : null), @js($d['override']?->note))">Fijar</button>
                        @if ($d['override'])
                            <form method="POST" action="{{ route('admin.calendar.override.destroy', $d['day']) }}" style="display:inline">
                                @csrf @method('DELETE')
                                <button class="btn ghost small" title="Vuelve a la semana tipo">Quitar</button>
                            </form>
                        @endif
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <dialog id="day-dialog">
        <form method="POST" action="{{ route('admin.calendar.override') }}">
            @csrf
            <h2 style="margin-top:0">Fijar el <span id="day-label"></span></h2>
            <input type="hidden" name="game_day" id="day-input">
            <label class="field"><span>Juego</span>
                <select name="game_type_id" id="game-select" onchange="filterContent()">
                    @foreach ($games as $g)
                        <option value="{{ $g->id }}">{{ $g->emoji }} {{ $g->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Contenido</span>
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

    function filterContent() {
        const game = document.getElementById('game-select').value;
        const select = document.getElementById('content-select');
        [...select.options].forEach(o => { if (o.dataset.game) o.hidden = o.dataset.game !== game; });
        if (select.selectedOptions[0]?.hidden) select.value = '';
    }

    function openDay(day, gameId, contentId, note) {
        const [y, m, d] = day.split('-');
        document.getElementById('day-label').textContent = d + '/' + m + '/' + y;
        document.getElementById('day-input').value = day;
        if (gameId) document.getElementById('game-select').value = gameId;
        filterContent();
        document.getElementById('content-select').value = contentId || '';
        document.getElementById('note-input').value = note || '';
        dialog.showModal();
    }
</script>
@endpush
