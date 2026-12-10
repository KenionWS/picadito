@extends('admin.layout', ['hideErrorSummary' => true])

@section('title', ($item->exists ? 'Contenido #'.$item->id : 'Nuevo contenido').' · '.$game->name)

@push('head')
<style>
    .editor { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 18px; align-items: start; }
    @media (max-width: 960px) { .editor { grid-template-columns: 1fr; } }
    .editor .preview { position: sticky; top: 16px; }
    fieldset { border: 1px solid var(--borde); border-radius: 10px; padding: 12px 14px 4px; margin: 0 0 14px; }
    legend { font-weight: 700; font-size: 13px; padding: 0 6px; }
    .cols { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <p><a href="{{ route('admin.content', ['game' => $game->code]) }}">← Contenido de {{ $game->name }}</a></p>

    <div class="row" style="justify-content:space-between;margin-bottom:10px">
        <h1 style="margin:0">{{ $game->emoji }} {{ $item->exists ? 'Contenido #'.$item->id : 'Nuevo contenido' }} · {{ $game->name }}</h1>
        @if ($item->exists)
            <div class="row">
                @include('admin.content.status', ['status' => $item->status])
                @if ($usedOn)<span class="muted">jugado el {{ \Carbon\Carbon::parse($usedOn)->format('d/m/Y') }}</span>@endif
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="flash err">
            @if ($errors->has('duplicate')) {{ $errors->first('duplicate') }} @else Revisá los campos marcados en rojo. @endif
        </div>
    @endif

    <div class="editor">
        <form method="POST" id="content-form" action="{{ $item->exists ? route('admin.content.update', $item) : route('admin.content.store') }}" class="card">
            @csrf
            @if ($item->exists) @method('PUT') @endif
            <input type="hidden" name="game" value="{{ $game->code }}">

            @include('admin.content.games.'.$game->code, ['p' => $p])

            <fieldset>
                <legend>Datos internos</legend>
                <div class="cols">
                    <label class="field"><span>Dificultad</span>
                        <select name="difficulty">
                            @foreach ([1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'] as $v => $l)
                                <option value="{{ $v }}" @selected((int) old('difficulty', $item->difficulty) === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field"><span>Tags (separados por coma)</span>
                        <input name="tags" value="{{ old('tags', $item->tags) }}" maxlength="200">
                    </label>
                    @unless ($item->exists)
                        <label class="field"><span>Estado</span>
                            <select name="status">
                                <option value="draft" @selected(old('status') === 'draft')>Borrador</option>
                                <option value="approved" @selected(old('status') === 'approved')>Aprobado</option>
                            </select>
                        </label>
                    @endunless
                </div>
            </fieldset>

            @if ($canEdit)
                <button class="btn">{{ $item->exists ? 'Guardar cambios' : 'Crear' }}</button>
            @endif
        </form>

        <div class="preview">
            <div class="card">
                <b>Vista previa</b>
                <p class="muted" style="margin:4px 0 10px">Así lo ve el jugador. Se actualiza mientras escribís.</p>
                <div class="wa-preview" id="preview"><span class="muted">Completá el formulario…</span></div>
                <div id="preview-notes" style="margin-top:8px"></div>
            </div>

            @if ($item->exists && $canEdit && $item->status !== 'used')
                <div class="card" style="margin-top:12px">
                    <b>Estado</b>
                    <div class="row" style="margin-top:10px">
                        @foreach (['approved' => ['Aprobar', ''], 'draft' => ['Pasar a borrador', 'ghost'], 'archived' => ['Archivar', 'ghost']] as $to => [$label, $class])
                            @if ($item->status !== $to && ! ($item->status === 'scheduled' && $to === 'approved'))
                                <form method="POST" action="{{ route('admin.content.status', $item) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $to }}">
                                    <button class="btn small {{ $class }}">{{ $label }}</button>
                                </form>
                            @endif
                        @endforeach
                    </div>
                    @if ($item->status === 'scheduled')
                        <p class="muted">Está asignado a una fecha en el calendario.</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const form = document.getElementById('content-form');
    const preview = document.getElementById('preview');
    const notes = document.getElementById('preview-notes');
    const url = @json(route('admin.content.preview'));
    let timer = null;

    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    async function refresh() {
        const data = new FormData(form);
        data.delete('_method');
        try {
            const res = await fetch(url, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const json = await res.json();
            if (json.ok) {
                preview.innerHTML = json.html;
                notes.innerHTML = Object.values(json.warnings || {}).map(w => '<p class="muted">⚠️ ' + esc(w) + '</p>').join('');
            } else {
                notes.innerHTML = Object.values(json.errors).map(e => '<p class="field-error">' + esc(e) + '</p>').join('');
            }
        } catch (e) { /* reintenta con el próximo cambio */ }
    }

    form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refresh, 500); });
    refresh();
</script>
@endpush
