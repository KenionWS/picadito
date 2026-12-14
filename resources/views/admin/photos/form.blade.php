@extends('admin.layout')

@section('title', $photo->exists ? 'Editar foto' : 'Cargar foto')

@push('head')
<style>
    .preview { max-width: 100%; max-height: 320px; border-radius: 10px; display: block; margin-top: 12px; }
    .opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; margin-top: 8px; }
    .opts div { display: flex; align-items: center; gap: 8px; }
    .opts input[type=text] { flex: 1; min-width: 0; }
</style>
@endpush

@section('content')
    <h1>{{ $photo->exists ? 'Editar foto' : 'Cargar foto' }}</h1>
    <form method="POST" enctype="multipart/form-data" action="{{ $photo->exists ? route('admin.photos.update', $photo) : route('admin.photos.store') }}">
        @csrf
        @if ($photo->exists) @method('PUT') @endif

        <div class="card" style="margin-bottom:16px">
            <label class="field"><span>Foto</span>
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" @required(! $photo->exists)></label>
            <p class="muted" style="margin:0">Que tenga varios detalles para preguntar: colores, cantidades, carteles, lugares. Usá fotos tuyas o de uso libre.</p>
            <img class="preview" id="preview" alt="" @if ($photo->exists) src="{{ $photo->imageUrl() }}" @else hidden @endif>
        </div>

        @for ($q = 0; $q < \App\Telegram\PhotoFlash::QUESTIONS; $q++)
            @php($question = $photo->questions[$q] ?? [])
            <fieldset class="card" style="margin:0 0 12px">
                <label class="field"><span>Pregunta {{ $q + 1 }}</span>
                    <input type="text" name="questions[{{ $q }}][text]" maxlength="200" required value="{{ old("questions.$q.text", $question['text'] ?? '') }}" placeholder="¿De qué color era el auto?"></label>
                <div class="muted">Opciones (de 2 a 4). Marcá la correcta.</div>
                <div class="opts">
                    @for ($o = 0; $o < \App\Http\Controllers\Admin\PhotoGameController::OPTIONS; $o++)
                        <div>
                            <input type="radio" name="questions[{{ $q }}][answer]" value="{{ $o }}" required aria-label="La opción {{ $o + 1 }} es la correcta" @checked((string) old("questions.$q.answer", $question['answer'] ?? '') === (string) $o)>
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
    document.getElementById('image').addEventListener('change', e => {
        const img = document.getElementById('preview'), file = e.target.files[0];
        if (file) { img.src = URL.createObjectURL(file); img.hidden = false; }
    });
</script>
@endpush
