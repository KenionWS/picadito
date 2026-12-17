@extends('admin.layout')

@section('title', $name)

@push('head')
<style>
    .pick { position: relative; display: inline-block; margin-top: 12px; max-width: 100%; cursor: crosshair; }
    .pick img { display: block; max-width: 100%; max-height: 420px; border-radius: 10px; }
    .pick i { position: absolute; width: 22px; height: 22px; margin: -11px 0 0 -11px; border: 3px solid #fff; border-radius: 50%; box-shadow: 0 0 0 2px #14213D; pointer-events: none; }
    .steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-top: 12px; }
    .steps input { width: 100%; }
    .steps small { display: block; min-height: 2.6em; }
    .steps canvas { width: 100%; border-radius: 8px; display: block; }
    [hidden] { display: none !important; }
</style>
@endpush

@section('content')
    @php($payload = $puzzle->payload)
    @php($presets = \App\Telegram\CloseUp::PRESETS)
    @php($levels = old('levels', $payload['levels'] ?? $presets[$puzzle->exists ? 'Fácil' : 'Difícil']))
    <h1>{{ $name }}</h1>
    @foreach (['image', 'answer', 'x', 'y', 'levels', 'gray'] as $field)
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
                <p style="margin:12px 0 0"><b>1. Tocá la foto</b> donde empieza el detalle. Conviene un lugar con textura, lejos de lo que la delata.</p>
                <div class="pick" id="pick"><img id="photo" alt="" @if ($puzzle->exists) src="{{ route('photo', $payload['image']) }}" @endif><i id="mark"></i></div>
                <p style="margin:16px 0 8px"><b>2. Elegí cuánto se ve en cada paso.</b> Podés partir de una dificultad y después ajustar cada uno.</p>
                <div class="row" id="presets">
                    @foreach ($presets as $label => $values)
                        <button type="button" class="btn ghost small" data-levels="{{ json_encode($values) }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="steps" id="steps">
                    @foreach (\App\Telegram\CloseUp::POINTS as $i => $points)
                        <label>
                            <b>Paso {{ $i + 1 }}</b> <span class="muted">· {{ $points }} puntos</span>
                            <canvas></canvas>
                            <input type="range" name="levels[{{ $i }}]" min="{{ 2 + $i }}" max="{{ 96 + $i }}" value="{{ $levels[$i] ?? $presets['Difícil'][$i] }}">
                            <small class="muted"></small>
                        </label>
                    @endforeach
                </div>
                <label class="field" style="margin-top:12px"><span>3. Blanco y negro (el color suele delatar qué es)</span>
                    <select name="gray" id="gray">
                        @foreach (['Siempre en color', 'Solo el paso 1', 'Los pasos 1 y 2', 'Los pasos 1 a 3', 'Los pasos 1 a 4', 'Todos los pasos'] as $n => $label)
                            <option value="{{ $n }}" @selected((int) old('gray', $payload['gray'] ?? 0) === $n)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                <p class="muted" style="margin:0">Al terminar, el jugador siempre ve la foto entera y en color.</p>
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
    const photo = document.getElementById('photo'), gray = document.getElementById('gray');
    const x = document.getElementById('x'), y = document.getElementById('y');
    const steps = [...document.querySelectorAll('#steps label')].map(el => ({
        canvas: el.querySelector('canvas'), range: el.querySelector('input'), note: el.querySelector('small'),
    }));
    function draw() {
        const W = photo.naturalWidth, H = photo.naturalHeight;
        if (! W) return;
        document.getElementById('picker').hidden = false;
        const mark = document.getElementById('mark');
        mark.style.left = x.value * 100 + '%';
        mark.style.top = y.value * 100 + '%';
        // El mismo recorte que hace el servidor al guardar.
        steps.forEach(({ canvas, range, note }, i) => {
            const part = range.value / 100, w = W * part, h = H * part;
            canvas.width = 360;
            canvas.height = Math.round(360 * H / W);
            canvas.style.filter = i < gray.value ? 'grayscale(1)' : '';
            canvas.getContext('2d').drawImage(photo, Math.min(W - w, Math.max(0, x.value * W - w / 2)), Math.min(H - h, Math.max(0, y.value * H - h / 2)), w, h, 0, 0, canvas.width, canvas.height);
            note.textContent = 'Se ve el ' + range.value + '%' + (part === 1 ? ': la foto entera' : '')
                + (Math.max(w, h) < 150 ? '. ⚠️ Se va a ver borroso: usá una foto más grande o mostrá más' : '');
        });
    }
    // Cada paso muestra más que el anterior: si uno se pasa, empuja a los otros.
    steps.forEach(({ range }, i) => range.addEventListener('input', () => {
        steps.forEach((step, j) => {
            const limit = +range.value + j - i;
            if (j < i && step.range.value > limit || j > i && step.range.value < limit) step.range.value = limit;
        });
        draw();
    }));
    document.querySelectorAll('[data-levels]').forEach(button => button.addEventListener('click', () => {
        JSON.parse(button.dataset.levels).forEach((level, i) => { steps[i].range.value = level; });
        draw();
    }));
    gray.addEventListener('change', draw);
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
