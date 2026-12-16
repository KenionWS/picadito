@extends('admin.layout')

@section('title', $photo->exists ? 'Editar foto' : 'Cargar foto')

@push('head')
<style>
    .preview { max-width: 100%; max-height: 320px; border-radius: 10px; display: block; margin-top: 12px; }
    .opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; margin-top: 8px; }
    .opts div { display: flex; align-items: center; gap: 8px; }
    .opts input[type=text] { flex: 1; min-width: 0; }
    .as-options .only-written, .as-written .only-options { display: none; }
</style>
@endpush

@section('content')
    <h1>{{ $photo->exists ? 'Editar foto' : 'Cargar foto' }}</h1>
    @php($first = $photo->questions[0] ?? null)
    @php($mode = old('mode', $first && isset($first['options']) ? 'options' : 'written'))
    <form method="POST" id="photo-form" class="as-{{ $mode }}" enctype="multipart/form-data" action="{{ $photo->exists ? route('admin.photos.update', $photo) : route('admin.photos.store') }}">
        @csrf
        @if ($photo->exists) @method('PUT') @endif

        <div class="card" style="margin-bottom:16px">
            <label class="field"><span>Foto</span>
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" @required(! $photo->exists)></label>
            <p class="muted" style="margin:0">Que tenga varios detalles para preguntar: colores, cantidades, carteles, lugares. Usá fotos tuyas o de uso libre.</p>
            <img class="preview" id="preview" alt="" @if ($photo->exists) src="{{ $photo->imageUrl() }}" @else hidden @endif>
        </div>

        <div class="card" style="margin-bottom:16px">
            <b>¿Cómo se contesta?</b>
            <div class="row" style="margin-top:8px">
                <label><input type="radio" name="mode" value="written" @checked($mode === 'written')> Escribiendo la respuesta</label>
                <label><input type="radio" name="mode" value="options" @checked($mode === 'options')> Eligiendo entre opciones</label>
            </div>
            <p class="muted only-written" style="margin:8px 0 0">Da igual escribir con mayúsculas, tildes, en singular o plural, "roja" o "rojo", y "tres" o "3". Conviene que la respuesta sea corta: un color, un número, un objeto.</p>
        </div>

        @for ($q = 0; $q < \App\Telegram\PhotoFlash::QUESTIONS; $q++)
            @php($question = $photo->questions[$q] ?? [])
            <fieldset class="card" style="margin:0 0 12px">
                <label class="field"><span>Pregunta {{ $q + 1 }}</span>
                    <input type="text" name="questions[{{ $q }}][text]" maxlength="200" required value="{{ old("questions.$q.text", $question['text'] ?? '') }}" placeholder="¿De qué color era el auto?"></label>
                @php($right = isset($question['options']) ? $question['options'][$question['answer']] : ($question['answer'] ?? ''))
                <div class="opts only-written">
                    <label class="field"><span>Respuesta</span>
                        <input type="text" name="questions[{{ $q }}][written]" maxlength="100" required value="{{ old("questions.$q.written", $right) }}" placeholder="Rojo"></label>
                    <label class="field"><span>También vale (separado por comas, opcional)</span>
                        <input type="text" name="questions[{{ $q }}][aliases]" maxlength="500" value="{{ old("questions.$q.aliases", implode(', ', $question['aliases'] ?? [])) }}" placeholder="Bordó, colorado"></label>
                </div>
                <div class="muted only-options">Opciones (de 2 a 4). Marcá la correcta.</div>
                <div class="opts only-options">
                    @for ($o = 0; $o < \App\Http\Controllers\Admin\PhotoGameController::OPTIONS; $o++)
                        <div>
                            <input type="radio" name="questions[{{ $q }}][answer]" value="{{ $o }}" required aria-label="La opción {{ $o + 1 }} es la correcta" @checked((string) old("questions.$q.answer", isset($question['options']) ? $question['answer'] : '') === (string) $o)>
                            <input type="text" name="questions[{{ $q }}][options][{{ $o }}]" maxlength="24" aria-label="Opción {{ $o + 1 }}" placeholder="Opción {{ $o + 1 }}" value="{{ old("questions.$q.options.$o", $question['options'][$o] ?? '') }}">
                        </div>
                    @endfor
                </div>
            </fieldset>
        @endfor

        <div class="row"><button class="btn">Guardar</button><a href="{{ route('admin.photos') }}">Cancelar</a></div>
    </form>
@endsection

@push('scripts')
<script>
    const form = document.getElementById('photo-form');
    function setMode() {
        const mode = form.querySelector('[name=mode]:checked').value;
        form.className = 'as-' + mode;
        // Lo que no se ve no se manda ni se exige.
        form.querySelectorAll('.only-written input').forEach(i => { i.disabled = mode !== 'written'; });
        form.querySelectorAll('.only-options input').forEach(i => { i.disabled = mode !== 'options'; });
    }
    form.querySelectorAll('[name=mode]').forEach(i => i.addEventListener('change', setMode));
    setMode();
    document.getElementById('image').addEventListener('change', e => {
        const img = document.getElementById('preview'), file = e.target.files[0];
        if (file) { img.src = URL.createObjectURL(file); img.hidden = false; }
    });
</script>
@endpush
