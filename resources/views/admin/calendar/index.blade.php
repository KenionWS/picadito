@extends('admin.layout')

@section('title', 'Calendario')

@include('admin.calendar.style')

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($weekdays = \App\Bot\BotUi::WEEKDAYS)
    @php($names = \App\Telegram\DailyExtra::NAMES)
    @php($levels = [1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'])
    @php($months = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'])
    <h1>Calendario</h1>

    <details class="card">
        <summary>Semana tipo</summary>
        <form method="POST" action="{{ route('admin.calendar.weekly') }}">
            @csrf
            <p class="muted" style="margin-top:0">Lo que sale cada día si no elegís otra cosa para una fecha.</p>
            <div class="week">
                @foreach ($weekdays as $n => $name)
                    <fieldset>
                        <legend>{{ $name }}</legend>
                        <label><span>@include('admin.channel-icon', ['channel' => 'whatsapp'])@include('admin.channel-icon', ['channel' => 'telegram']) Juego del día</span>
                            <select name="weekly[{{ $n }}]" @disabled(! $canEdit)>
                                @foreach ($games as $g)
                                    <option value="{{ $g->id }}" @selected(($weekly[$n] ?? null) == $g->id)>{{ $g->emoji }} {{ $g->name }}{{ $g->is_active ? '' : ' (inactivo)' }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label><span>@include('admin.channel-icon', ['channel' => 'telegram']) Extra</span>
                            <select name="extras[{{ $n }}]" @disabled(! $canEdit)>
                                <option value="">Por turnos</option>
                                @foreach ($names as $code => $game)
                                    <option value="{{ $code }}" @selected(($extraWeekly[$n] ?? null) === $code)>{{ $game }}</option>
                                @endforeach
                            </select>
                        </label>
                    </fieldset>
                @endforeach
            </div>
            @if ($canEdit)<button class="btn" style="margin-top:14px">Guardar semana</button>@endif
        </form>
    </details>

    <div class="month-head">
        <a class="btn ghost small" href="{{ route('admin.calendar', ['desde' => $prev]) }}" aria-label="Semanas anteriores">←</a>
        <h2>{{ $start->day }} {{ $months[$start->month] }} – {{ $end->day }} {{ $months[$end->month] }} {{ $end->year }}</h2>
        @if ($next)
            <a class="btn ghost small" href="{{ route('admin.calendar', ['desde' => $next]) }}" aria-label="Semanas siguientes">→</a>
        @endif
        @unless ($isCurrent)<a class="btn ghost small" href="{{ route('admin.calendar') }}">Volver a hoy</a>@endunless
    </div>
    <p class="muted" style="margin-top:0">
        @include('admin.channel-icon', ['channel' => 'whatsapp'])@include('admin.channel-icon', ['channel' => 'telegram']) El juego del día sale en los dos. @include('admin.channel-icon', ['channel' => 'telegram']) El extra, solo en Telegram.{{ $canEdit ? ' Tocá cualquiera para cambiarlo.' : '' }}
        Lo automático es una previsión: puede correrse si cambiás algo antes.
    </p>

    <div class="legend muted">
        <span><i class="dot published"></i> Ya salió</span>
        <span><i class="dot assigned"></i> Elegido a mano</span>
        <span><i class="dot auto"></i> Automático</span>
        <span><i class="dot problem"></i> Falta algo</span>
    </div>

    <div class="month">
        @foreach ($weekdays as $name)<div class="dow">{{ $name }}</div>@endforeach
        @foreach ($weeks as $week)
            @foreach ($week as $d)
                @php($date = \Carbon\Carbon::parse($d['day']))
                @php($x = $d['extra'])
                @php($summary = $d['content'] ? \App\Admin\ContentSummary::of($d['content']) : null)
                @php($extraTone = $x['problem'] ? 'problem' : (['fixed' => 'published', 'weekly' => 'auto'][$x['source']] ?? $x['source']))
                <div class="cell {{ $d['day'] === $today ? 'today' : '' }} {{ $d['past'] ? 'past' : '' }}" id="d-{{ $d['day'] }}">
                    <div class="cell-top">
                        <span class="num"><span class="dow-inline">{{ $weekdays[$d['weekday']] }} </span>{{ $date->day }}@if ($date->day === 1 || $loop->parent->first && $loop->first) <small>{{ $months[$date->month] }}</small>@endif</span>
                        @if ($d['day'] === $today)<span class="badge orange">Hoy</span>@endif
                    </div>

                    <div class="slot src-{{ $d['problem'] ? 'problem' : ($d['source'] === 'auto' && $d['override'] ? 'assigned' : $d['source']) }}">
                        <div class="slot-head">@include('admin.channel-icon', ['channel' => 'whatsapp'])@include('admin.channel-icon', ['channel' => 'telegram']) Del día</div>
                        @if ($d['source'] === 'published')
                            <a class="game" href="{{ route('admin.challenge', ['day' => $d['day']]) }}">{{ $d['game']->emoji }} {{ $d['game']->name }}</a>
                        @elseif ($d['past'])
                            <div class="muted">Sin desafío</div>
                        @elseif ($canEdit)
                            <button type="button" class="game" title="Elegir el juego del día" onclick="openDay(@js($d['day']), @js($d['game']?->id), @js($d['source'] === 'assigned' ? $d['content']?->id : null), @js($d['override']?->note), @js($d['source'] === 'auto' && $d['content'] ? '#'.$d['content']->id.' '.$summary : null), @js((bool) $d['override']))">{{ $d['game'] ? $d['game']->emoji.' '.$d['game']->name : 'Elegir juego' }}</button>
                        @else
                            <div class="game">{{ $d['game'] ? $d['game']->emoji.' '.$d['game']->name : 'Sin juego' }}</div>
                        @endif

                        @if ($d['content'])
                            <a class="content" href="{{ route('admin.content.edit', $d['content']) }}" title="{{ $summary }}">#{{ $d['content']->id }} {{ $summary }}</a>
                        @endif
                        <div class="meta">
                            @if ($d['content'])<span class="lvl lvl-{{ $d['content']->difficulty }}">{{ $levels[$d['content']->difficulty] ?? $d['content']->difficulty }}</span>@endif
                            @if ($d['source'] === 'published')
                                <span class="muted">{{ $d['challenge']->players_count ?? 0 }} {{ ($d['challenge']->players_count ?? 0) === 1 ? 'jugó' : 'jugaron' }}</span>
                                @if ($canEdit && $d['day'] === $today)<a href="{{ route('admin.challenge', ['day' => $d['day']]) }}#cambiar">Cambiar</a>@endif
                            @elseif (! $d['past'] && $d['target'] && (! $d['content'] || $d['content']->difficulty !== $d['target']))
                                <span class="muted">Curva: {{ $levels[$d['target']] }}</span>
                            @endif
                        </div>
                        @if ($d['override']?->note)<div class="muted note">{{ $d['override']->note }}</div>@endif
                        @if ($d['problem'])<div class="field-error">{{ $d['problem'] }}</div>@endif
                        @if ($d['warning'])<div class="warn">{{ $d['warning'] }}</div>@endif
                    </div>

                    <div class="slot extra src-{{ $extraTone }}">
                        <div class="slot-head">@include('admin.channel-icon', ['channel' => 'telegram']) Extra</div>
                        @if (! $x['code'])
                            <div class="muted">No entró nadie</div>
                        @elseif ($canEdit && ! $d['past'])
                            <button type="button" class="game" title="Elegir el extra de Telegram" onclick="openExtra(@js($d['day']), @js($x['code']), @js($x['source'] === 'assigned' ? $x['item']?->id : null), @js($x['pinned']))">{{ $names[$x['code']] }}</button>
                        @else
                            <div class="game">{{ $names[$x['code']] }}</div>
                        @endif
                        @if ($x['item'] && ! $x['item']->imageUrl())
                            <div class="muted">{{ \Illuminate\Support\Str::limit($x['item']->label(), 40) }}</div>
                        @elseif ($x['item'])
                            <img src="{{ $x['item']->imageUrl() }}" alt="" loading="lazy">
                        @endif
                        @if ($x['players'] !== null)<div class="muted">{{ $x['players'] }} {{ $x['players'] === 1 ? 'lo terminó' : 'lo terminaron' }}</div>@endif
                        @if ($x['problem'])<div class="field-error">{{ $x['problem'] }}</div>@endif
                    </div>
                </div>
            @endforeach
        @endforeach
    </div>

    @if ($canEdit)
        <form method="POST" id="unpin">@csrf @method('DELETE')</form>

        @include('admin.calendar.day-dialog')
        @include('admin.calendar.extra-dialog')
    @endif
@endsection

@if (auth('admin')->user()->canEdit())
@push('scripts')
<script>
    const $ = id => document.getElementById(id);
    const preview = $('content-preview');
    let auto = {}, openedDay = '';

    function show(dialog, day, unpinUrl) {
        dialog.querySelector('[data-day]').textContent = new Date(day + 'T12:00').toLocaleDateString('es-AR', { weekday: 'long', day: 'numeric', month: 'long' });
        dialog.querySelector('[name=game_day]').value = day;
        dialog.querySelector('[data-unpin]').hidden = ! unpinUrl;
        $('unpin').action = unpinUrl || '';
        dialog.showModal();
        dialog.querySelector('.scroll').scrollTop = 0;
    }

    /** Deja a la vista las opciones del juego elegido y marca una (o Automático). Lo elegido para otra fecha no se puede usar. */
    function showItems(dialog, field, game, selected) {
        const text = (dialog.querySelector('[data-search]')?.value || '').trim().toLowerCase();
        let total = 0, seen = 0;
        dialog.querySelectorAll('.items .box[data-game]').forEach(box => {
            const mine = box.dataset.game === String(game), input = box.querySelector('input');
            const visible = mine && box.textContent.toLowerCase().includes(text);
            total += mine; seen += visible;
            box.hidden = ! visible;
            input.disabled = ! mine || !! box.dataset.pinned && box.dataset.pinned.slice(0, 10) !== openedDay;
            if (selected !== undefined) input.checked = mine && ! input.disabled && input.value === String(selected);
        });
        if (selected !== undefined && ! dialog.querySelector(`.items [name=${field}]:checked`)) dialog.querySelector(`[name=${field}][value=""]`).checked = true;
        return { total, seen };
    }

    function dayItems(selected) {
        const dialog = $('day-dialog'), game = dialog.querySelector('[name=game_type_id]:checked')?.value;
        const search = dialog.querySelector('[data-search]');
        if (selected !== undefined) search.value = '';
        const { total, seen } = showItems(dialog, 'content_item_id', game, selected);
        search.hidden = total < 7;
        dialog.querySelector('[data-none]').hidden = ! total || seen > 0;
        // Qué saldría solo, si se deja el juego que ya tocaba ese día.
        dialog.querySelector('[data-auto]').textContent = ! total ? 'No hay contenido aprobado de este juego: ese día no saldría nada.'
            : auto.content && String(auto.game) === game ? 'Sale ' + auto.content : 'El aprobado más viejo con la dificultad del día';
        loadPreview();
    }

    /** El contenido elegido, entero y con la respuesta. */
    async function loadPreview() {
        const url = $('day-dialog').querySelector('[name=content_item_id]:checked')?.dataset.preview;
        preview.hidden = ! url;
        preview.dataset.url = url || '';
        if (! url) return;
        preview.textContent = 'Cargando…';
        const res = await fetch(url).catch(() => null);
        const html = res?.ok ? await res.text() : 'No se pudo cargar la vista previa.';
        if (preview.dataset.url === url) preview.innerHTML = html; // si mientras tanto eligió otro, no lo pisa
    }

    function openDay(day, gameId, contentId, note, autoContent, pinned) {
        const dialog = $('day-dialog');
        openedDay = day;
        auto = { game: gameId, content: autoContent };
        dialog.querySelectorAll('[name=game_type_id]').forEach(i => i.checked = i.value === String(gameId));
        dialog.querySelector('[name=note]').value = note || '';
        dayItems(contentId || '');
        show(dialog, day, pinned && @js(route('admin.calendar.override.destroy', '0000-00-00')).replace('0000-00-00', day));
    }

    function extraItems(selected) {
        const dialog = $('extra-dialog'), game = dialog.querySelector('[name=game]:checked')?.value;
        dialog.querySelector('[data-queue]').hidden = ! showItems(dialog, 'item_id', game, selected).total;
    }

    function openExtra(day, game, item, pinned) {
        const dialog = $('extra-dialog');
        openedDay = day;
        dialog.querySelectorAll('[name=game]').forEach(i => i.checked = i.value === game);
        extraItems(item || '');
        show(dialog, day, pinned && @js(route('admin.extras.destroy', '0000-00-00')).replace('0000-00-00', day));
    }

    $('day-dialog').addEventListener('change', e => {
        if (e.target.name === 'game_type_id') dayItems('');
        if (e.target.name === 'content_item_id') loadPreview();
    });
    $('day-dialog').querySelector('[data-search]').addEventListener('input', () => dayItems());
    $('day-dialog').querySelector('[data-search]').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    $('extra-dialog').addEventListener('change', e => { if (e.target.name === 'game') extraItems(''); });
</script>
@endpush
@endif
