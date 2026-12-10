@extends('admin.layout')

@section('title', 'Conversaciones')

@section('content')
    <h1>Conversaciones</h1>

    <form method="GET" class="row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ $q }}" placeholder="Buscar por alias, nombre o teléfono" style="min-width:300px">
        <label class="row muted" style="gap:6px"><input type="checkbox" name="test" value="1" @checked($showTest)> Incluir usuarios de test</label>
        <button class="btn ghost">Buscar</button>
    </form>

    <table class="list">
        <thead><tr><th>Usuario</th><th>Teléfono</th><th>Estado</th><th>Último mensaje</th><th></th></tr></thead>
        <tbody>
        @forelse ($users as $user)
            <tr>
                <td>
                    <a href="{{ route('admin.conversations.show', $user) }}"><b>{{ $user->alias ?? '(sin alias)' }}</b></a>
                    @if ($user->profile_name)<div class="muted">{{ $user->profile_name }}</div>@endif
                </td>
                <td class="muted">{{ $user->is_test ? 'simulador' : auth('admin')->user()->phone($user->wa_id) }}</td>
                <td>
                    @include('admin.conversations.status', ['user' => $user])
                </td>
                <td>
                    <div style="max-width:420px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $user->last_body }}</div>
                    <div class="muted">{{ $user->last_message_at ? \Carbon\Carbon::parse($user->last_message_at)->format('d/m H:i') : '—' }}</div>
                </td>
                <td><a class="btn ghost small" href="{{ route('admin.conversations.show', $user) }}">Abrir</a></td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">No hay conversaciones{{ $q !== '' ? ' para esa búsqueda' : '' }}.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $users->links('admin.pagination') }}
@endsection
