@extends('admin.layout')

@section('title', 'Difusión')

@php($canEdit = auth('admin')->user()->canEdit())

@push('head')
<style>
    @media (min-width: 761px) { table.list td.num, table.list th.num { text-align: right; } }
    .copies { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px; }
</style>
@endpush

@section('content')
    <h1>Difusión</h1>
    <p class="muted" style="margin-top:0">
        Creá un link para cada lugar donde publiques y vas a ver cuánta gente trajo.
        @if ($since)Cuenta desde el {{ $since->format('d/m/Y') }}.@endif
    </p>

    @if ($canEdit)
        <form method="POST" action="{{ route('admin.sources.store') }}" class="card row" style="margin-bottom:16px">
            @csrf
            <input name="name" value="{{ old('name') }}" placeholder="Por ejemplo: Reddit devsarg" aria-label="Dónde vas a publicar" maxlength="60" required style="flex:1;min-width:200px">
            <button class="btn">Crear links</button>
        </form>
    @endif

    @if ($rows->isEmpty())
        <p class="card muted">Todavía no hay links. Creá uno por cada lugar: así después sabés cuál funcionó.</p>
    @else
        <table class="list stack">
            <thead><tr><th>Lugar</th><th class="num">Visitas</th><th class="num">Duelos armados</th><th class="num">Aceptados</th><th class="num">Nuevos en el bot</th><th class="num">Jugaron</th><th class="num">Volvieron</th>@if ($canEdit)<th></th>@endif</tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>
                        <b>{{ $row->source->name }}</b>
                        <div class="copies">
                            @foreach ($links($row->source) as $title => $url)<button type="button" class="btn ghost small" data-copy="{{ $url }}" title="{{ $url }}">Copiar: {{ $title }}</button>@endforeach
                        </div>
                    </td>
                    @foreach (['Visitas' => 'visits', 'Duelos armados' => 'duels', 'Aceptados' => 'accepted', 'Nuevos en el bot' => 'joined', 'Jugaron' => 'played', 'Volvieron' => 'returned'] as $label => $key)
                        <td class="num" data-label="{{ $label }}">{{ $row->$key }}</td>
                    @endforeach
                    @if ($canEdit)
                        <td>@if ($unused($row->source))<form method="POST" action="{{ route('admin.sources.destroy', $row->source) }}">@csrf @method('DELETE')<button class="btn ghost small">Borrar</button></form>@endif</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="muted">
            <b>Visitas:</b> navegadores que abrieron el link, una vez por día cada uno. <b>Duelos:</b> los que armó esa gente en los 30 días siguientes, o cuando sea si ya tiene cuenta.
            <b>Nuevos en el bot:</b> entraron a Telegram desde ahí, o porque los retó alguien que vino de ahí. <b>Jugaron:</b> terminaron algún juego del día o extra. <b>Volvieron:</b> jugaron dos días o más.
        </p>
    @endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    const text = button.textContent;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        button.textContent = '¡Copiado!';
        setTimeout(() => button.textContent = text, 1500);
    } catch {
        prompt('Copiá el link:', button.dataset.copy);
    }
}));
</script>
@endpush
