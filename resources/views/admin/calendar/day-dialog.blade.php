{{-- Elegir el juego del día: primero cuál y después con qué contenido, en tarjetas. --}}
@php($levels = [1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'])
@php($short = fn ($day) => \Carbon\Carbon::parse($day)->format('d/m'))
<dialog id="day-dialog" class="picker">
    <form method="POST" action="{{ route('admin.calendar.override') }}">
        @csrf
        <input type="hidden" name="game_day">
        <h2>@include('admin.channel-icon', ['channel' => 'whatsapp']) @include('admin.channel-icon', ['channel' => 'telegram']) Juego del día · <span data-day></span></h2>
        <div class="scroll">
            <fieldset>
                <legend>¿Qué juego?</legend>
                <div class="boxes">
                    @foreach ($games as $g)
                        @php($ready = count($content[$g->id] ?? []))
                        <label class="box">
                            <input type="radio" name="game_type_id" value="{{ $g->id }}" required>
                            <span class="emoji">{{ $g->emoji }}</span>
                            <b>{{ $g->name }}{{ $g->is_active ? '' : ' (inactivo)' }}</b>
                            <span class="what">{{ $taglines[$g->code] }}</span>
                            <small>@if ($ready){{ $ready }} {{ $ready === 1 ? 'listo' : 'listos' }}@else<em>Sin contenido</em>@endif{{ isset($lastPlayed[$g->id]) ? ' · último: '.$short($lastPlayed[$g->id]) : '' }}</small>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend>¿Cuál sale?</legend>
                <input type="search" data-search placeholder="Buscar" aria-label="Buscar contenido">
                <div class="boxes items">
                    <label class="box auto">
                        <input type="radio" name="content_item_id" value="">
                        <b>Automático</b>
                        <span class="what" data-auto></span>
                    </label>
                    @foreach ($content as $gameId => $items)
                        @foreach ($items as $item)
                            <label class="box" data-game="{{ $gameId }}" data-pinned="{{ $assignedOn[$item->id] ?? '' }}">
                                <input type="radio" name="content_item_id" value="{{ $item->id }}" data-preview="{{ route('admin.calendar.content', $item) }}">
                                <b>{{ \App\Admin\ContentSummary::of($item) }}</b>
                                <small><span class="lvl lvl-{{ $item->difficulty }}">{{ $levels[$item->difficulty] ?? $item->difficulty }}</span> #{{ $item->id }}@if (isset($assignedOn[$item->id])) · elegido para el {{ $short($assignedOn[$item->id]) }}@elseif (isset($autoOn[$item->id])) · saldría solo el {{ $short($autoOn[$item->id]) }}@endif</small>
                            </label>
                        @endforeach
                    @endforeach
                </div>
                <p class="muted" data-none hidden>No hay nada que coincida.</p>
                <div class="wa-preview" id="content-preview" aria-live="polite" hidden></div>
            </fieldset>
            <label class="field"><span>Nota (opcional)</span><input name="note" maxlength="200" placeholder="Ej.: especial Día del Padre"></label>
        </div>
        @include('admin.calendar.dialog-buttons')
    </form>
</dialog>
