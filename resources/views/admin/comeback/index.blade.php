@extends('admin.layout')

@section('title', 'Reactivar')

@push('head')
<style>
    .tpl { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 10px 14px; margin: 12px 0 18px; font-size: 14px; }
    .tpl dt { color: var(--gris); } .tpl dd { margin: 0; overflow-wrap: anywhere; }
    .tpl pre { margin: 0; white-space: pre-wrap; font: inherit; background: #f6f3ec; border-radius: 8px; padding: 10px 12px; }
    @media (max-width: 600px) { .tpl { grid-template-columns: 1fr; gap: 4px; } .tpl dd { margin-bottom: 8px; } }
    @media (max-width: 760px) { #send tr { position: relative; padding-left: 48px !important; } #send .pick { position: absolute; left: 16px; top: 14px; } #send .pick input { width: 20px; height: 20px; margin: 0; } }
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

    @if ($results['sent'] + $results['failed'] > 0)
        <h2 style="margin-top:0">Cómo les fue a las de los últimos {{ $days }} días</h2>
        <div class="grid stats" style="margin-bottom:16px">
            <div class="stat"><b>{{ $results['sent'] }}</b><span>enviadas{{ $results['failed'] ? ' · '.$results['failed'].' fallaron' : '' }}</span></div>
            <div class="stat"><b>{{ $results['read'] }}</b><span>leídas</span></div>
            <div class="stat"><b>{{ $results['played'] }}</b><span>volvieron a jugar</span></div>
            <div class="stat"><b>{{ $results['telegram'] }}</b><span>pasaron a Telegram</span></div>
        </div>
    @endif

    @php($canSend = $canEdit && $template !== '' && $telegram)
    @php($checked = array_map('intval', (array) old('users', [])))
    @if ($template === '')
        <p class="card muted">Para poder mandar, primero creá la plantilla en Meta y cargá su nombre más abajo.</p>
    @elseif (! $telegram)
        <p class="card field-error">El bot de Telegram no está conectado.</p>
    @endif

    <form method="POST" action="{{ route('admin.comeback.send') }}" id="send">
        @csrf
        <div class="row" style="justify-content:space-between;margin:16px 0 8px">
            <b>{{ $people->count() }} {{ $people->count() === 1 ? 'persona' : 'personas' }} para invitar</b>
            @if ($canSend && $people->isNotEmpty())
                <span class="row">
                    <button type="button" class="btn ghost small" data-mark="1">Marcar todas las que no tienen aviso</button>
                    <button type="button" class="btn ghost small" data-mark="0">Desmarcar</button>
                </span>
            @endif
        </div>
        @error('users')<div class="field-error" style="margin-bottom:8px">{{ $message }}</div>@enderror

        @if ($people->isEmpty())
            <p class="card muted">No hay nadie para invitar ahora.</p>
        @else
            <p class="muted" style="margin:0 0 8px">
                <span class="badge orange">¿Ya en Telegram?</span> marca a quien tiene un nombre parecido al de una cuenta de Telegram. Pasa cuando alguien entra allá sin su link personal: queda con dos cuentas.
                Es una sospecha por el nombre, no una certeza, y puede haber otras que no se detecten.
            </p>
            <div>
            <table class="list stack">
                <thead><tr>@if ($canSend)<th></th>@endif<th>Persona</th><th>Último mensaje</th><th>Partidas</th><th></th></tr></thead>
                <tbody>
                @foreach ($people as $person)
                    <tr>
                        @if ($canSend)<td class="pick"><input type="checkbox" name="users[]" value="{{ $person->id }}" id="u{{ $person->id }}" @checked(in_array($person->id, $checked, true)) @if ($person->possible_telegram) data-maybe @endif></td>@endif
                        <td><label for="u{{ $person->id }}"><b>{{ $person->displayName() }}</b></label>
                            <div class="muted">{{ auth('admin')->user()->phone($person->wa_id) }}@if ($person->profile_name && $person->profile_name !== $person->alias) · {{ $person->profile_name }}@endif</div></td>
                        <td data-label="Último mensaje">{{ $person->last_inbound_at->format('d/m/Y') }}</td>
                        <td data-label="Partidas">{{ $person->plays_count }}</td>
                        <td><a href="{{ route('admin.conversations.show', $person) }}" target="_blank">Ver chat</a>
                            @if ($other = $person->possible_telegram)
                                <div style="margin-top:4px"><span class="badge orange">¿Ya en Telegram?</span> <a href="{{ route('admin.conversations.show', $other) }}" target="_blank">{{ $other->displayName() }}</a></div>
                            @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            @if ($canSend)
                <div class="card row" style="position:sticky;bottom:var(--abajo, 0);border-color:var(--borde);margin-top:12px;justify-content:space-between">
                    <span id="total" class="muted"></span>
                    <button class="btn" id="go">Mandar por WhatsApp</button>
                </div>
            @endif
        @endif
    </form>

    <details class="card" style="margin-top:12px" @if ($template === '' || $errors->has('template')) open @endif>
        <summary>La plantilla de Meta{{ $template !== '' ? ': '.$template : '' }}</summary>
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
    </details>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('send'), go = document.getElementById('go');
    if (! go) return;
    const boxes = [...form.querySelectorAll('[name="users[]"]')], rate = @json($rate), max = @json(\App\Http\Controllers\Admin\ComebackController::MAX_PER_SEND);
    const count = () => boxes.filter(b => b.checked).length;
    const people = n => n + (n === 1 ? ' persona' : ' personas');
    const cost = n => 'unos US$ ' + (n * rate).toFixed(2).replace('.', ',');
    function refresh() {
        const n = count();
        go.disabled = n === 0 || n > max;
        document.getElementById('total').textContent = n === 0 ? 'Elegí a quiénes mandarles.' : people(n) + ' · ' + cost(n) + (n > max ? ' · el máximo por vez es ' + max : '');
    }
    form.addEventListener('change', refresh);
    form.querySelectorAll('[data-mark]').forEach(b => b.addEventListener('click', () => {
        boxes.forEach(box => { box.checked = b.dataset.mark === '1' && ! ('maybe' in box.dataset); });
        refresh();
    }));
    form.addEventListener('submit', e => {
        if (! confirm('¿Mandar la plantilla a ' + people(count()) + ' por WhatsApp? Meta cobra ' + cost(count()) + '.')) return e.preventDefault();
        go.disabled = true;
    });
    refresh();
})();
</script>
@endpush
