{{-- La fila de un juego que se carga: $kind e $items. --}}
<div class="row" style="justify-content:space-between">
    <h2>{{ \App\Telegram\DailyExtra::NAMES[$kind] }}: en la fila ({{ $items->count() }})</h2>
    @if ($canEdit)<a class="btn small" href="{{ route('admin.puzzles.create', $kind) }}">{{ $kind === 'zoom' ? 'Cargar foto' : 'Cargar un día' }}</a>@endif
</div>
@if ($items->isEmpty())
    <p class="card muted">No hay nada cargado para los próximos días: hasta que cargues, se saltea.</p>
@else
    <div class="photos">
        @foreach ($items as $item)
            <div class="card">
                @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" alt="" loading="lazy">@endif
                <b>{{ $loop->iteration }}.</b> <span class="muted">{{ $item->label() }}</span>
                @isset($outOn[$kind.'-'.$item->id])<div style="margin-top:6px"><span class="badge gray">Sale el {{ \Carbon\Carbon::parse($outOn[$kind.'-'.$item->id])->format('d/m') }}</span></div>@endisset
                @if ($canEdit)
                    <div class="row" style="margin-top:8px">
                        <a class="btn ghost small" href="{{ route('admin.puzzles.edit', $item) }}">Editar</a>
                        <form method="POST" action="{{ route('admin.puzzles.destroy', $item) }}" onsubmit="return confirm('¿Borrarlo? No se puede deshacer.')">
                            @csrf @method('DELETE')
                            <button class="btn ghost small">Borrar</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
