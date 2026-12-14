@extends('admin.layout')

@section('title', 'Ligas')

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <h1>Ligas</h1>
    <p class="muted" style="margin-top:0">
        Las crea la gente en Telegram y las comparte con un link. Suman el juego del día y los extras de Telegram, de lunes a domingo.
        Si un nombre es ofensivo, ocultala: nadie la ve ni puede entrar, y la podés volver a mostrar.
    </p>

    @if ($leagues->isEmpty())
        <p class="card muted">Todavía nadie creó una liga.</p>
    @else
        <table class="list">
            <thead><tr><th>Liga</th><th>La maneja</th><th>Personas</th><th>Creada</th><th></th></tr></thead>
            <tbody>
            @foreach ($leagues as $league)
                <tr>
                    <td>
                        <details>
                            <summary><b>{{ $league->name }}</b> @if ($league->status === 'hidden')<span class="badge gray">Oculta</span>@endif</summary>
                            <div class="muted" style="margin:6px 0 2px">Esta semana</div>
                            @foreach ($standings[$league->id] as $row)
                                <div class="row" style="justify-content:space-between;max-width:280px;padding:2px 0">
                                    <span>{{ $row->position }}. <a style="color:inherit" href="{{ route('admin.conversations.show', $row->user_id) }}">{{ $row->alias }}</a></span><span>{{ $row->points }}</span>
                                </div>
                            @endforeach
                        </details>
                    </td>
                    <td><a style="color:inherit" href="{{ route('admin.conversations.show', $league->owner_user_id) }}">{{ $league->owner->displayName() }}</a></td>
                    <td>{{ $league->members_count }}</td>
                    <td>{{ $league->created_at->format('d/m/Y') }}</td>
                    <td>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('admin.leagues.toggle', $league) }}">
                                @csrf
                                <button class="btn ghost small">{{ $league->status === 'active' ? 'Ocultar' : 'Mostrar' }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $leagues->links('admin.pagination') }}
    @endif
@endsection
