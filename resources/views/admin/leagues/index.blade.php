@extends('admin.layout')

@section('title', 'Ligas')

@push('head')
<style>
    .leagues { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; align-items: start; }
    .leagues .name { font-size: 18px; overflow-wrap: anywhere; }
    .who-row { display: flex; justify-content: space-between; gap: 10px; padding: 4px 0; }
    .leagues summary { cursor: pointer; padding: 4px 0; }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <h1>Ligas</h1>
    <p class="muted" style="margin-top:0">
        Las crea la gente en Telegram y las comparte con un link. Suman el juego del día y los extras de Telegram, de lunes a domingo; acá se ve cómo van esta semana.
        Si un nombre es ofensivo, ocultala: nadie la ve ni puede entrar, y la podés volver a mostrar.
    </p>

    @if ($leagues->isEmpty())
        <p class="card muted">Todavía nadie creó una liga.</p>
    @else
        <div class="leagues">
            @foreach ($leagues as $league)
                @php($rows = $standings[$league->id])
                <div class="card">
                    <div class="row" style="justify-content:space-between;flex-wrap:nowrap;align-items:flex-start">
                        <b class="name">{{ $league->name }}</b>
                        @if ($league->status === 'hidden')<span class="badge gray">Oculta</span>@endif
                    </div>
                    <p class="muted" style="margin:2px 0 12px">{{ $league->members_count }} {{ $league->members_count === 1 ? 'persona' : 'personas' }} · la maneja <a style="color:inherit" href="{{ route('admin.conversations.show', $league->owner_user_id) }}">{{ $league->owner->displayName() }}</a> · creada el {{ $league->created_at->format('d/m/Y') }}</p>
                    @if ($rows->isEmpty())
                        <p class="muted" style="margin:0">Esta semana todavía no sumó nadie.</p>
                    @else
                        @foreach ([$rows->take(3), $rows->slice(3)] as $part)
                            @if ($loop->last && $part->isNotEmpty())<details><summary class="muted">Ver los otros {{ $part->count() }}</summary>@endif
                            @foreach ($part as $row)
                                <div class="who-row"><span>{{ [1 => '🥇', 2 => '🥈', 3 => '🥉'][$row->position] ?? $row->position.'.' }} <a style="color:inherit" href="{{ route('admin.conversations.show', $row->user_id) }}">{{ $row->alias }}</a></span><b>{{ $row->points }}</b></div>
                            @endforeach
                            @if ($loop->last && $part->isNotEmpty())</details>@endif
                        @endforeach
                    @endif
                    @if ($canEdit)
                        <form method="POST" action="{{ route('admin.leagues.toggle', $league) }}" style="margin-top:12px">
                            @csrf
                            <button class="btn ghost small">{{ $league->status === 'active' ? 'Ocultar' : 'Mostrar' }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
        {{ $leagues->links('admin.pagination') }}
    @endif
@endsection
