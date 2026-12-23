@extends('admin.layout')

@section('title', 'Extras de Telegram')

@push('head')
<style>
    .photos { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
    .photos .card { padding: 12px; }
    .photos img { width: 100%; height: 140px; object-fit: cover; border-radius: 8px; display: block; margin-bottom: 8px; }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <div class="row" style="justify-content:space-between">
        <h1>Extras de Telegram</h1>
        <div class="row">
            <a class="btn ghost" href="{{ route('admin.calendar') }}">Ver calendario</a>
        </div>
    </div>
    <p class="muted" style="margin-top:0">
        Sale un juego extra por día, solo en Telegram. Van por turnos, salvo que elijas otro en el <a href="{{ route('admin.calendar') }}">calendario</a>. Foto flash, Foto de cerca y Palabra en común se cargan acá: si no queda nada en la fila, se saltean. Los demás se arman solos.
        Dan de 0 a 100 puntos para el ranking de Telegram; no suman al general ni a la racha.
    </p>

    @error('reuse')<p class="field-error">{{ $message }}</p>@enderror
    <div class="card row" style="justify-content:space-between">
        <div>
            <b>Hoy toca: {{ $extra }}</b>
            <div class="muted">
                Se lo mandás con el botón para jugar, solo por Telegram. {{ $notice['sent'] }} avisados hoy · {{ $notice['pending'] }} por avisar (no lo jugaron y tienen los avisos prendidos).
            </div>
            @error('notice')<div class="field-error">{{ $message }}</div>@enderror
        </div>
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.photos.notify') }}" onsubmit="if (! confirm('¿Avisar por Telegram a {{ $notice['pending'] }} {{ $notice['pending'] === 1 ? 'persona' : 'personas' }}?')) return false; this.querySelector('button').disabled = true;">
                @csrf
                <button class="btn" @disabled($notice['pending'] === 0)>Avisar por Telegram</button>
            </form>
        @endif
    </div>

    @if ($link)
        <div class="card" style="margin-top:12px">
            <b>Link directo al juego</b>
            <div class="row" style="margin:8px 0">
                <input type="text" id="extra-link" value="{{ $link }}" readonly onclick="this.select()" style="flex:1;min-width:220px" aria-label="Link directo al juego">
                <button type="button" class="btn ghost" onclick="const i = document.getElementById('extra-link'); i.select(); (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.resolve(document.execCommand('copy'))).then(() => this.textContent = 'Copiado')">Copiar</button>
            </div>
            <p class="muted" style="margin:0">Abre siempre el juego extra de ese día: no hay que cambiarlo. Quien entra por primera vez elige nombre y después lo juega. A quien ya juega por WhatsApp pedile que mande <b>TELEGRAM</b> allá: con su link personal conserva su cuenta.</p>
        </div>
    @endif

    <div class="row" style="justify-content:space-between">
        <h2>📸 Foto flash: en la fila ({{ $queue->count() }})</h2>
        @if ($canEdit)<a class="btn small" href="{{ route('admin.photos.create') }}">Cargar foto</a>@endif
    </div>
    @if ($queue->isEmpty())
        <p class="card muted">No hay fotos para los próximos días.</p>
    @else
        <div class="photos">
            @foreach ($queue as $photo)
                <div class="card">
                    <img src="{{ $photo->imageUrl() }}" alt="" loading="lazy">
                    <b>{{ $loop->iteration }}.</b> <span class="muted">{{ $photo->questions[0]['text'] }}</span>
                    <div style="margin-top:6px">
                        <span class="badge">{{ isset($photo->questions[0]['options']) ? 'Con opciones' : 'Escribiendo' }}</span>
                        @isset($outOn['photo-'.$photo->id])<span class="badge gray">Sale el {{ \Carbon\Carbon::parse($outOn['photo-'.$photo->id])->format('d/m') }}</span>@endisset
                    </div>
                    @if ($canEdit)
                        <div class="row" style="margin-top:8px">
                            <form method="POST" action="{{ route('admin.photos.today', $photo) }}" onsubmit="return confirm('¿Poner esta foto hoy?')">
                                @csrf
                                <button class="btn ghost small">Poner hoy</button>
                            </form>
                            <a class="btn ghost small" href="{{ route('admin.photos.edit', $photo) }}">Editar</a>
                            <form method="POST" action="{{ route('admin.photos.destroy', $photo) }}" onsubmit="return confirm('¿Borrar esta foto? No se puede deshacer.')">
                                @csrf @method('DELETE')
                                <button class="btn ghost small">Borrar</button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @include('admin.puzzles.queue', ['kind' => 'zoom', 'items' => $puzzles['zoom'] ?? collect()])
    @include('admin.puzzles.queue', ['kind' => 'common', 'items' => $puzzles['common'] ?? collect()])

    <p class="muted" style="margin-top:24px">Los rankings están en <a href="{{ route('admin.statistics') }}">Números, Por día</a>, y cuánta gente jugó cada extra, en <a href="{{ route('admin.statistics.games') }}">Por juego</a>.</p>

    @if ($played->isNotEmpty())
        <h2>Fotos que ya salieron</h2>
        <p class="muted" style="margin-top:0">El día de juego arranca a la hora de salida: lo que se usa antes cuenta para el día anterior. Si volvés a usar una que ya se jugó, los que la jugaron pueden jugarla de nuevo.</p>
        <table class="list">
            <thead><tr><th>Día</th><th>Foto</th><th>Empezaron</th><th>Puntaje promedio</th><th></th></tr></thead>
            <tbody>
            @foreach ($played as $photo)
                <tr>
                    <td>{{ $photo->game_day->format('d/m/Y') }}@if ($photo->game_day->toDateString() === $today) <span class="badge green">Hoy</span>@endif</td>
                    <td><img src="{{ $photo->imageUrl() }}" alt="" loading="lazy" style="width:72px;height:48px;object-fit:cover;border-radius:6px"></td>
                    <td>{{ $photo->plays_count }}</td>
                    <td>{{ $photo->plays_avg_score === null ? '—' : (int) round($photo->plays_avg_score) }}</td>
                    <td>
                        @if ($canEdit)
                            <div class="row">
                                @if ($photo->game_day->toDateString() !== $today)
                                    <form method="POST" action="{{ route('admin.photos.today', $photo) }}" onsubmit="return confirm('¿Poner esta foto hoy?')">
                                        @csrf
                                        <button class="btn ghost small">Poner hoy</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.photos.requeue', $photo) }}">
                                        @csrf
                                        <button class="btn ghost small">A la fila</button>
                                    </form>
                                @endif
                                @if ($photo->plays_count === 0)<a class="btn ghost small" href="{{ route('admin.photos.edit', $photo) }}">Editar</a>@endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $played->links('admin.pagination') }}
    @endif
@endsection
