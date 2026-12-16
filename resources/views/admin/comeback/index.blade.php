@extends('admin.layout')

@section('title', 'Reactivar')

@push('head')
<style>
    .tpl { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 10px 14px; margin: 12px 0 18px; font-size: 14px; }
    .tpl dt { color: var(--gris); } .tpl dd { margin: 0; overflow-wrap: anywhere; }
    .tpl pre { margin: 0; white-space: pre-wrap; font: inherit; background: #f6f3ec; border-radius: 8px; padding: 10px 12px; }
    @media (max-width: 600px) { .tpl { grid-template-columns: 1fr; gap: 4px; } .tpl dd { margin-bottom: 8px; } }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    @php($days = \App\WhatsApp\Comeback::COOLDOWN_DAYS)
    <h1>Reactivar</h1>
    <p class="muted" style="margin-top:0">
        Invita a volver a quien jugó por WhatsApp, no escribe hace más de 24 horas y todavía no está en Telegram. Pasado ese plazo Meta solo deja mandar una plantilla aprobada, y cobra cada una.
        No les llega a los que apagaron los avisos, se dieron de baja o están bloqueados, ni dos veces a la misma persona en {{ $days }} días.
    </p>

    <div class="card">
        <b>{{ $pending }} {{ $pending === 1 ? 'persona' : 'personas' }} para invitar</b>
        @if ($template === '')
            <p class="muted" style="margin:6px 0 0">Para poder mandar, primero creá la plantilla en Meta y cargá su nombre acá abajo.</p>
        @elseif (! $telegram)
            <p class="field-error">El bot de Telegram no está conectado.</p>
        @else
            <p class="muted" style="margin:6px 0 12px">Empieza por los que escribieron más recientemente. Cada una sale unos US$ {{ number_format($rate, 3, ',', '.') }}; invitar a todos, unos US$ {{ number_format($pending * $rate, 2, ',', '.') }}. Probá primero con pocas.</p>
            @if ($canEdit)
                <form method="POST" action="{{ route('admin.comeback.send') }}" class="row"
                      onsubmit="if (! confirm('¿Mandar la plantilla por WhatsApp? Cantidad: ' + this.limit.value + '. Meta cobra cada una.')) return false; this.querySelector('button').disabled = true;">
                    @csrf
                    <label class="row">Cuántas <input type="number" name="limit" min="1" max="{{ \App\Http\Controllers\Admin\ComebackController::MAX_PER_SEND }}" value="{{ old('limit', max(1, min($pending, 10))) }}" required style="width:90px"></label>
                    <button class="btn" @disabled($pending === 0)>Mandar por WhatsApp</button>
                </form>
            @endif
        @endif
        @error('limit')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    @if ($results['sent'] + $results['failed'] > 0)
        <div class="card" style="margin-top:12px">
            <b>Últimos {{ $days }} días</b>
            <p style="margin:6px 0 0">{{ $results['sent'] }} enviadas · {{ $results['read'] }} leídas · {{ $results['played'] }} volvieron a jugar · {{ $results['telegram'] }} pasaron a Telegram @if ($results['failed']) · {{ $results['failed'] }} fallaron @endif</p>
        </div>
    @endif

    <div class="card" style="margin-top:12px">
        <h2 style="margin-top:0">La plantilla</h2>
        <p class="muted" style="margin-top:0">Creala en el Administrador de WhatsApp de Meta, en Plantillas de mensajes, con estos datos. Meta la revisa antes de que se pueda usar. Respetá las variables y el orden de los botones: si cambian, el envío falla.</p>
        <dl class="tpl">
            <dt>Categoría</dt><dd>Marketing</dd>
            <dt>Nombre</dt><dd><code>bocho_volver</code></dd>
            <dt>Idioma</dt><dd>Español (Argentina) · <code>{{ \App\WhatsApp\Comeback::LANGUAGE }}</code></dd>
            <dt>Encabezado</dt><dd>Ninguno</dd>
            <dt>Cuerpo</dt><dd><pre>{{ \App\WhatsApp\Comeback::BODY }}</pre></dd>
            <dt>Ejemplos</dt><dd><code>@{{1}}</code>: Ana<br><code>@{{2}}</code>: 🔤 Palabra oculta</dd>
            <dt>Pie</dt><dd><pre>{{ \App\WhatsApp\Comeback::FOOTER }}</pre></dd>
            <dt>Botón 1</dt><dd>Ir al sitio web, con URL dinámica<br>Texto: <code>{{ \App\WhatsApp\Comeback::BUTTON_TELEGRAM }}</code><br>URL: <code>{{ $linkUrl }}</code><br>Ejemplo: <code>{{ url('/t/ejemplo') }}</code></dd>
            <dt>Botón 2</dt><dd>Respuesta rápida personalizada<br>Texto: <code>{{ \App\WhatsApp\Comeback::BUTTON_WHATSAPP }}</code></dd>
        </dl>
        <form method="POST" action="{{ route('admin.comeback.update') }}" class="row">
            @csrf
            <label class="row">Nombre de la plantilla aprobada <input type="text" name="template" value="{{ old('template', $template) }}" placeholder="bocho_volver" @disabled(! $canEdit)></label>
            @if ($canEdit)<button class="btn">Guardar</button>@endif
        </form>
        @error('template')<div class="field-error">{{ $message }}</div>@enderror
    </div>
@endsection
