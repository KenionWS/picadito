@extends('admin.layout')

@section('title', 'Configuración')

@push('head')
<style>
    .stickers { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin: 12px 0 16px; }
    .sticker { display: grid; grid-template-columns: 64px 1fr; gap: 12px; align-items: center; border: 1px solid var(--borde); border-radius: 10px; padding: 10px; }
    .sticker img { width: 64px; height: 64px; }
    .sticker label.field { margin: 0; }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <h1>Configuración</h1>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="card">
        @csrf
        <h2 style="margin-top:0">Stickers de reacción</h2>
        <p class="muted" style="margin-top:0">El bot manda la cara de la cabecita antes del resultado de cada partida y en la bienvenida. Si falla el envío, el resto de los mensajes sale igual.</p>

        <label class="row"><input type="checkbox" name="stickers_enabled" value="1" @checked($enabled) @disabled(! $canEdit)> <strong>Mandar stickers</strong></label>

        <div class="stickers">
            @foreach ($stickers as $name => $s)
                <div class="sticker">
                    <img src="{{ $s['preview'] }}" alt="Cara {{ $name }}">
                    <label class="field"><span>{{ ucfirst($name) }}</span>
                        <input name="sticker_{{ $name }}" value="{{ old('sticker_'.$name, $s['ref']) }}" placeholder="Vacío: public/stickers" @disabled(! $canEdit)>
                    </label>
                </div>
            @endforeach
        </div>
        <p class="muted">Vacío usa el archivo de <code>public/stickers</code> (servido desde <code>APP_URL</code>, que en producción tiene que ser HTTPS). También acepta otra URL HTTPS o un <code>media_id</code> de la API de Media de WhatsApp.</p>
        <p class="muted">Ganaste: ganó con 80 o más · Casi: ganó con menos de 80, o ¿Cuánto sale? con promedio entre 40 y 59 · Perdiste: perdió · Pensando: bienvenida.</p>

        @if ($canEdit)
            <button class="btn" type="submit">Guardar</button>
        @endif
    </form>
@endsection
