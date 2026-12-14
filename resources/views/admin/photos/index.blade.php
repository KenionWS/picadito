@extends('admin.layout')

@section('title', 'Foto flash')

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
        <h1>Foto flash</h1>
        @if ($canEdit)<a class="btn" href="{{ route('admin.photos.create') }}">Cargar foto</a>@endif
    </div>
    <p class="muted" style="margin-top:0">
        Juego extra de Telegram: la persona ve la foto, el bot la borra y le hace 5 preguntas. Da de 0 a 100 puntos para el ranking de Telegram; no suma al general ni a la racha.
        Sale una por día, en este orden. Si la fila se vacía, ese día no hay extra.
    </p>

    @error('reuse')<p class="field-error">{{ $message }}</p>@enderror
    <div class="card row" style="justify-content:space-between">
        <div>
            <b>Avisar por Telegram</b>
            <div class="muted">
                @if (! $notice['available'])
                    Hoy no hay foto: cargá una para poder avisar.
                @else
                    Les llega el botón para jugarla, solo por Telegram. {{ $notice['sent'] }} avisados hoy · {{ $notice['pending'] }} por avisar (no la jugaron y tienen los avisos prendidos).
                @endif
            </div>
            @error('notice')<div class="field-error">{{ $message }}</div>@enderror
        </div>
        @if ($canEdit)
            <form method="POST" action="{{ route('admin.photos.notify') }}" onsubmit="if (! confirm('¿Avisar por Telegram a {{ $notice['pending'] }} {{ $notice['pending'] === 1 ? 'persona' : 'personas' }}?')) return false; this.querySelector('button').disabled = true;">
                @csrf
                <button class="btn" @disabled($notice['pending'] === 0)>Avisar que hay foto</button>
            </form>
        @endif
    </div>

    <h2>En la fila ({{ $queue->count() }})</h2>
    @if ($queue->isEmpty())
        <p class="card muted">No hay fotos para los próximos días.</p>
    @else
        <div class="photos">
            @foreach ($queue as $photo)
                <div class="card">
                    <img src="{{ $photo->imageUrl() }}" alt="" loading="lazy">
                    <b>{{ $loop->iteration }}.</b> <span class="muted">{{ $photo->questions[0]['text'] }}</span>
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

    <h2>Ranking de Telegram</h2>
    <p class="muted" style="margin-top:0">Suma los puntos de todos los juegos que están solo en Telegram. Por ahora, Foto flash.</p>
    <div class="grid two">
        @foreach ($rankings as $title => $rows)
            <div class="card">
                <b>{{ $title }}</b>
                @forelse ($rows->take(20) as $row)
                    <div class="row" style="justify-content:space-between;padding:4px 0">
                        <span>{{ $row->position }}. <a style="color:inherit" href="{{ route('admin.conversations.show', $row->user_id) }}">{{ $row->alias }}</a></span><span>{{ $row->points }}</span>
                    </div>
                @empty
                    <p class="muted" style="margin:6px 0 0">Todavía no jugó nadie.</p>
                @endforelse
            </div>
        @endforeach
    </div>

    @if ($played->isNotEmpty())
        <h2>Ya salieron</h2>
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
