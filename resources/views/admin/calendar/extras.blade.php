@extends('admin.layout')

@section('title', 'Calendario de Telegram')

@include('admin.calendar.style')

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($weekdays = \App\Bot\BotUi::WEEKDAYS)
    @php($names = \App\Telegram\DailyExtra::NAMES)
    @php($months = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'])
    <h1>Calendario</h1>
    @include('admin.calendar.tabs')

    <form method="POST" action="{{ route('admin.extras.weekly') }}" class="card">
        @csrf
        <div class="row" style="justify-content:space-between;margin-bottom:10px">
            <b>Semana tipo</b>
            @if ($canEdit)<button class="btn small">Guardar semana</button>@endif
        </div>
        <div class="week">
            @foreach ($weekdays as $n => $name)
                <label><span>{{ $name }}</span>
                    <select name="weekly[{{ $n }}]" @disabled(! $canEdit)>
                        <option value="">Por turnos</option>
                        @foreach ($names as $code => $game)
                            <option value="{{ $code }}" @selected(($weekly[$n] ?? null) === $code)>{{ $game }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    </form>

    <div class="month-head">
        <a class="btn ghost small" href="{{ route('admin.extras', ['desde' => $prev]) }}" aria-label="Semanas anteriores">←</a>
        <h2>{{ $start->day }} {{ $months[$start->month] }} – {{ $end->day }} {{ $months[$end->month] }} {{ $end->year }}</h2>
        @if ($next)
            <a class="btn ghost small" href="{{ route('admin.extras', ['desde' => $next]) }}" aria-label="Semanas siguientes">→</a>
        @endif
        @unless ($isCurrent)<a class="btn ghost small" href="{{ route('admin.extras') }}">Volver a hoy</a>@endunless
    </div>
    <p class="muted" style="margin-top:0">
        Para cambiar un día tocá <b>Elegir juego</b>: eso tiene prioridad sobre la semana tipo. Los días por turnos pueden correrse si un día no entra nadie a Telegram.
        El de hoy se puede cambiar hasta que alguien lo empiece. Las fotos se cargan en <a href="{{ route('admin.photos') }}">Telegram</a>.
    </p>
    @foreach (['game', 'game_day', 'photo_game_id'] as $field)
        @error($field)<p class="field-error">{{ $message }}</p>@enderror
    @endforeach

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
                @php($isToday = $d['date']->toDateString() === $today)
                @php($tone = $d['problem'] ? 'problem' : (['fixed' => 'published', 'weekly' => 'auto'][$d['source']] ?? $d['source']))
                <div class="cell {{ $isToday ? 'today' : '' }} {{ $d['past'] ? 'past' : '' }} src-{{ $tone }}">
                    <div class="cell-top">
                        <span class="num"><span class="dow-inline">{{ $weekdays[$d['date']->isoWeekday()] }} </span>{{ $d['date']->day }}@if ($d['date']->day === 1 || $loop->parent->first && $loop->first) <small>{{ $months[$d['date']->month] }}</small>@endif</span>
                        @if ($isToday)<span class="badge orange">Hoy</span>@endif
                        @if ($d['pinned'])<span class="badge orange">Elegido</span>@endif
                    </div>
                    @if ($d['code'])
                        <div class="game">{{ $names[$d['code']] }}</div>
                    @else
                        <div class="muted">No entró nadie</div>
                    @endif
                    @if ($d['photo'])
                        <img src="{{ $d['photo']->imageUrl() }}" alt="" loading="lazy" style="width:100%;height:56px;object-fit:cover;border-radius:6px">
                    @endif
                    @if ($d['players'] !== null)
                        <div class="muted">{{ $d['players'] }} {{ $d['players'] === 1 ? 'lo terminó' : 'lo terminaron' }}</div>
                    @endif
                    @if ($d['problem'])<div class="field-error">⚠️ {{ $d['problem'] }}</div>@endif
                    @if ($canEdit && ! $d['past'])
                        <div class="cell-actions">
                            <button type="button" class="btn ghost small" onclick="openDay(@js($d['date']->toDateString()), @js($d['code']), @js($d['source'] === 'assigned' ? $d['photo']?->id : null))">Elegir juego</button>
                            @if ($d['pinned'])
                                <form method="POST" action="{{ route('admin.extras.destroy', $d['date']->toDateString()) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn ghost small" title="Vuelve a ser automático">Quitar</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        @endforeach
    </div>

    <dialog id="day-dialog">
        <form method="POST" action="{{ route('admin.extras.store') }}">
            @csrf
            <h2 style="margin-top:0">Juego de Telegram del <span id="day-label"></span></h2>
            <input type="hidden" name="game_day" id="day-input">
            <label class="field"><span>Juego</span>
                <select name="game" id="game-select" onchange="togglePhoto()">
                    @foreach ($names as $code => $game)
                        <option value="{{ $code }}" @disabled($code === 'photo' && $photos->isEmpty())>{{ $game }}{{ $code === 'photo' && $photos->isEmpty() ? ' (no hay fotos en la fila)' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field" id="photo-field"><span>¿Qué foto?</span>
                <select name="photo_game_id" id="photo-select">
                    <option value="">La que siga en la fila</option>
                    @foreach ($photos as $photo)
                        <option value="{{ $photo->id }}">{{ $loop->iteration }}. {{ \Illuminate\Support\Str::limit($photo->questions[0]['text'], 60) }}{{ isset($pinnedPhotos[$photo->id]) ? ' (elegida para el '.\Carbon\Carbon::parse($pinnedPhotos[$photo->id])->format('d/m').')' : '' }}</option>
                    @endforeach
                </select>
            </label>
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
    function togglePhoto() {
        document.getElementById('photo-field').style.display = document.getElementById('game-select').value === 'photo' ? '' : 'none';
    }
    function openDay(day, game, photo) {
        document.getElementById('day-label').textContent = day.split('-').reverse().join('/');
        document.getElementById('day-input').value = day;
        document.getElementById('game-select').value = game;
        document.getElementById('photo-select').value = photo || '';
        togglePhoto();
        dialog.showModal();
    }
</script>
@endpush
