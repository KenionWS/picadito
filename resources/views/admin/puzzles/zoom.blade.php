@extends('admin.layout')

@section('title', $name)

@push('head')
<style>
    .pick { position: relative; display: inline-block; margin-top: 12px; max-width: 100%; cursor: crosshair; }
    .pick img { display: block; max-width: 100%; max-height: 420px; border-radius: 10px; }
    .pick i { position: absolute; width: 22px; height: 22px; margin: -11px 0 0 -11px; border: 3px solid #fff; border-radius: 50%; box-shadow: 0 0 0 2px #14213D; pointer-events: none; }
    .steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-top: 12px; }
    .steps canvas { width: 100%; border-radius: 8px; display: block; }
    [hidden] { display: none !important; }
</style>
@endpush

@section('content')
    @php($payload = $puzzle->payload)
    <h1>{{ $name }}</h1>
    @foreach (['answer', 'x', 'y'] as $field)
        @error($field)<p class="field-error">{{ $message }}</p>@enderror
    @endforeach
    <form method="POST" enctype="multipart/form-data" action="{{ $action }}">
        @csrf
        @if ($puzzle->exists) @method('PUT') @endif
        <input type="hidden" name="x" id="x" value="{{ old('x', $payload['x'] ?? 0.5) }}">
        <input type="hidden" name="y" id="y" value="{{ old('y', $payload['y'] ?? 0.5) }}">

        <div class="card" style="margin-bottom:16px">
            <label class="field"><span>Foto</span>
                <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" @required(! $puzzle->exists)></label>
            <p class="muted" style="margin:0">Funcionan bien los objetos de todos los días con buena textura: una frutilla, un cierre, un cepillo. Usá una foto grande y nítida, tuya o de uso libre.</p>
            <div id="picker" hidden>
                <p style="margin:12px 0 0"><b>Tocá la foto</b> donde empieza el detalle. Abajo ves los {{ count(\App\Telegram\CloseUp::LEVELS) }} pasos.</p>
                <div class="pick" id="pick"><img id="photo" alt="" @if ($puzzle->exists) src="{{ route('photo', $payload['image']) }}" @endif><i id="mark"></i></div>
                <div class="steps" id="steps"></div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px">
            <label class="field"><span>Pregunta</span>
                <input type="text" name="question" maxlength="100" value="{{ old('question', $payload['question'] ?? '¿Qué es?') }}"></label>
            <label class="field"><span>Respuesta</span>
                <input type="text" name="answer" maxlength="60" required value="{{ old('answer', $payload['answer'] ?? '') }}" placeholder="Frutilla"></label>
            <label class="field"><span>También vale (separado por comas, opcional)</span>
                <input type="text" name="aliases" maxlength="500" value="{{ old('aliases', implode(', ', $payload['aliases'] ?? [])) }}" placeholder="Fresa"></label>
            <p class="muted" style="margin:0">Da igual escribir con mayúsculas, tildes, en singular o plural.</p>
        </div>

        <div class="row"><button class="btn">Guardar</button><a href="{{ route('admin.photos') }}">Cancelar</a></div>
    </form>
@endsection

@push('scripts')
<script>
    const levels = @js(\App\Telegram\CloseUp::LEVELS), photo = document.getElementById('photo');
    const x = document.getElementById('x'), y = document.getElementById('y'), steps = document.getElementById('steps');
    levels.forEach(() => steps.append(document.createElement('canvas')));
    function draw() {
        const W = photo.naturalWidth, H = photo.naturalHeight;
        if (! W) return;
        document.getElementById('picker').hidden = false;
        const mark = document.getElementById('mark');
        mark.style.left = x.value * 100 + '%';
        mark.style.top = y.value * 100 + '%';
        // El mismo recorte que hace el servidor al guardar.
        levels.forEach((part, i) => {
            const w = W * part, h = H * part, canvas = steps.children[i];
            canvas.width = 260;
            canvas.height = Math.round(260 * H / W);
            canvas.getContext('2d').drawImage(photo, Math.min(W - w, Math.max(0, x.value * W - w / 2)), Math.min(H - h, Math.max(0, y.value * H - h / 2)), w, h, 0, 0, canvas.width, canvas.height);
        });
    }
    photo.addEventListener('load', draw);
    draw();
    document.getElementById('pick').addEventListener('click', e => {
        const box = photo.getBoundingClientRect();
        x.value = Math.min(1, Math.max(0, (e.clientX - box.left) / box.width)).toFixed(4);
        y.value = Math.min(1, Math.max(0, (e.clientY - box.top) / box.height)).toFixed(4);
        draw();
    });
    document.getElementById('image').addEventListener('change', e => {
        if (! e.target.files[0]) return;
        x.value = y.value = 0.5;
        photo.src = URL.createObjectURL(e.target.files[0]);
    });
</script>
@endpush
