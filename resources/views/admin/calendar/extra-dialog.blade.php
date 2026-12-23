{{-- Elegir el extra de Telegram: el juego y, si se carga a mano, cuál de los que esperan en la fila. --}}
@php($short = fn ($day) => \Carbon\Carbon::parse($day)->format('d/m'))
<dialog id="extra-dialog" class="picker">
    <form method="POST" action="{{ route('admin.extras.store') }}">
        @csrf
        <input type="hidden" name="game_day">
        <h2>@include('admin.channel-icon', ['channel' => 'telegram']) Extra de Telegram · <span data-day></span></h2>
        <div class="scroll">
            <fieldset>
                <legend>¿Qué juego?</legend>
                <div class="boxes">
                    @foreach ($names as $code => $game)
                        @php([$emoji, $name] = explode(' ', $game, 2))
                        @php($queue = $loaded[$code] ?? null)
                        <label class="box">
                            <input type="radio" name="game" value="{{ $code }}" required @disabled($queue?->isEmpty())>
                            <span class="emoji">{{ $emoji }}</span>
                            <b>{{ $name }}</b>
                            <span class="what">{{ $extraTaglines[$code] }}</span>
                            <small>@if ($queue?->isEmpty())<em>No hay en la fila</em>@else{{ $queue ? $queue->count().' en la fila' : 'Se arma solo' }}@endif{{ isset($extraLast[$code]) ? ' · último: '.$short($extraLast[$code]) : '' }}</small>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset data-queue>
                <legend>¿Cuál sale?</legend>
                <div class="boxes items">
                    <label class="box auto">
                        <input type="radio" name="item_id" value="">
                        <b>Automático</b>
                        <span class="what">Lo que siga en la fila</span>
                    </label>
                    @foreach ($loaded as $code => $items)
                        @foreach ($items as $item)
                            @php($pinnedOn = $pinnedItems[$code.'-'.$item->id] ?? null)
                            <label class="box" data-game="{{ $code }}" data-pinned="{{ $pinnedOn }}">
                                <input type="radio" name="item_id" value="{{ $item->id }}">
                                @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" alt="" loading="lazy">@endif
                                <b>{{ $item->label() }}</b>
                                @foreach ($item->payload['rounds'] ?? [] as $round)
                                    <span class="what">{{ implode(', ', $round['words'] ?? []) }} → {{ $round['answer'] ?? '' }}</span>
                                @endforeach
                                <small>{{ $loop->iteration.'.º en la fila' }}@if ($pinnedOn) · elegido para el {{ $short($pinnedOn) }}@elseif (isset($extraAutoOn[$code.'-'.$item->id])) · saldría solo el {{ $short($extraAutoOn[$code.'-'.$item->id]) }}@endif</small>
                            </label>
                        @endforeach
                    @endforeach
                </div>
            </fieldset>
            <p class="muted">El de hoy se puede cambiar hasta que alguien lo empiece. Las fotos y palabras se cargan en <a href="{{ route('admin.photos') }}">Extras de Telegram</a>.</p>
        </div>
        @include('admin.calendar.dialog-buttons')
    </form>
</dialog>
