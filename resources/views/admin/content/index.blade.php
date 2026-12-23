@extends('admin.layout')

@section('title', 'Juegos del día')

@section('content')
    <div class="row" style="justify-content:space-between">
        <h1>Juegos del día</h1>
        @if (auth('admin')->user()->canEdit())
            <div class="row">
                <a class="btn ghost" href="{{ route('admin.content.import') }}">Importar CSV</a>
                <a class="btn" href="{{ route('admin.content.create', $game ? ['game' => $game->code] : []) }}">Nuevo contenido</a>
            </div>
        @endif
    </div>

    <div class="tabs">
        <a href="{{ route('admin.content', array_filter(['status' => $status, 'q' => $q])) }}" class="{{ $game ? '' : 'on' }}">Todos</a>
        @foreach ($games as $g)
            <a href="{{ route('admin.content', array_filter(['game' => $g->code, 'status' => $status, 'q' => $q])) }}" class="{{ $game?->id === $g->id ? 'on' : '' }}">
                {{ $g->emoji }} {{ $g->name }} <span class="muted">({{ $counts[$g->id] ?? 0 }} listos)</span>
            </a>
        @endforeach
    </div>

    <form method="GET" class="row" style="margin-bottom:14px">
        @if ($game)<input type="hidden" name="game" value="{{ $game->code }}">@endif
        <select name="status">
            <option value="">Todos menos archivados</option>
            @foreach (['draft' => 'Borrador', 'approved' => 'Aprobado', 'scheduled' => 'Asignado a una fecha', 'used' => 'Usado', 'archived' => 'Archivado'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="search" name="q" value="{{ $q }}" placeholder="Buscar en el contenido o tags">
        <button class="btn ghost">Filtrar</button>
    </form>

    <table class="list">
        <thead><tr><th>#</th><th>Juego</th><th>Contenido</th><th>Dificultad</th><th>Tags</th><th>Estado</th><th>Fecha</th></tr></thead>
        <tbody>
        @forelse ($items as $item)
            <tr>
                <td><a href="{{ route('admin.content.edit', $item) }}">#{{ $item->id }}</a></td>
                <td>{{ $item->gameType->emoji }} {{ $item->gameType->name }}</td>
                <td><a href="{{ route('admin.content.edit', $item) }}">{{ \App\Admin\ContentSummary::of($item) }}</a></td>
                <td>{{ ['', 'Fácil', 'Media', 'Difícil'][$item->difficulty] ?? $item->difficulty }}</td>
                <td class="muted">{{ $item->tags }}</td>
                <td>@include('admin.content.status', ['status' => $item->status])</td>
                <td class="muted">
                    @if (isset($usedOn[$item->id])) Jugado el {{ \Carbon\Carbon::parse($usedOn[$item->id])->format('d/m/Y') }}
                    @elseif (isset($assignedTo[$item->id])) Para el {{ \Carbon\Carbon::parse($assignedTo[$item->id])->format('d/m/Y') }}
                    @else — @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">No hay contenido con esos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $items->links('admin.pagination') }}
@endsection
