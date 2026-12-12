@extends('admin.layout')

@section('title', 'Simulador')

@push('head')
<style>
    .sim { display: grid; grid-template-columns: minmax(0, 420px) 1fr; gap: 24px; align-items: start; }
    @media (max-width: 800px) { .sim { grid-template-columns: 1fr; } }
    .phone { background: #efeae2; border-radius: 16px; border: 1px solid var(--borde); overflow: hidden; display: flex; flex-direction: column; height: 72vh; min-height: 480px; }
    .phone-head { background: var(--bocho-noche); color: var(--bocho-crema); padding: 10px 14px; display: flex; align-items: center; gap: 10px; }
    .phone-head img { width: 32px; height: 32px; border-radius: 50%; }
    .phone-head small { display: block; color: #aeb6c9; }
    .chat { flex: 1; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 6px; }
    .bubble { max-width: 85%; padding: 8px 10px; border-radius: 10px; white-space: pre-wrap; word-wrap: break-word; font-size: 14px; line-height: 1.35; box-shadow: 0 1px 0 rgba(0,0,0,.06); }
    .bubble.in { align-self: flex-end; background: #d9fdd3; }
    .bubble.out { align-self: flex-start; background: #fff; }
    .bubble.sticker { background: transparent; box-shadow: none; padding: 0; }
    .bubble.sticker img { width: 128px; height: 128px; }
    .bubble .intent { display: block; font-size: 11px; color: var(--gris); margin-top: 4px; }
    .buttons { align-self: flex-start; display: flex; flex-direction: column; gap: 4px; max-width: 85%; width: 85%; }
    .buttons button { background: #fff; border: 0; border-radius: 10px; padding: 8px; color: #027eb5; font-weight: 600; cursor: pointer; font-size: 14px; }
    .buttons button:disabled { color: var(--gris); cursor: default; }
    .composer { display: flex; gap: 8px; padding: 10px; background: #f8f4ec; border-top: 1px solid var(--borde); }
    .composer input { flex: 1; }
    .side { display: grid; gap: 16px; }
    .side h2 { font-size: 16px; margin: 0 0 8px; }
    .side ul { margin: 0; padding-left: 18px; font-size: 14px; }
    code { background: var(--bocho-crema); padding: 1px 5px; border-radius: 4px; }
</style>
@endpush

@section('content')
<div class="sim">
    <div class="phone">
        <div class="phone-head">
            <img src="{{ route('brand', 'icon.svg') }}" alt="">
            <div><strong>Bocho</strong><small id="mode"></small></div>
        </div>
        <div class="chat" id="chat" aria-live="polite"></div>
        <form class="composer" id="composer">
            <input id="text" autocomplete="off" placeholder="Escribí un mensaje" maxlength="500" aria-label="Mensaje">
            <button class="btn" type="submit">Enviar</button>
        </form>
    </div>

    <div class="side">
        <div class="card">
            <h2>Probar cualquier juego</h2>
            <label class="field"><span>Juego</span><select id="game">
                @foreach ($games as $i => $g)<option value="{{ $i }}">{{ $g['name'] }} ({{ count($g['items']) }})</option>@endforeach
            </select></label>
            <label class="field"><span>Contenido</span><select id="content"></select></label>
            <div class="row">
                <button class="btn" id="try" type="button">Jugar este</button>
                <button class="btn ghost" id="leave" type="button" hidden>Salir de la prueba</button>
            </div>
            <p class="muted" style="margin-bottom:0">Sirve con todo el contenido, haya salido o no, y lo podés repetir. No publica nada, no gasta el contenido ni cambia el calendario. El puesto y el número del final son de mentira.</p>
        </div>
        <div class="card">
            <h2>El bot real, en otra fecha</h2>
            <select id="date" style="width:100%">
                <option value="">Hoy ({{ $today }})</option>
                @foreach ($challenges as $c)
                    <option value="{{ $c->game_day->toDateString() }}">
                        {{ $c->game_day->toDateString() }} · #{{ $c->number }} {{ $c->gameType->name }} ({{ $c->status }})
                    </option>
                @endforeach
            </select>
            <p class="muted" style="margin-bottom:0">Para ver el recorrido completo (JUGAR, ranking, racha) con un desafío que ya salió. No publica ni cierra nada.</p>
        </div>
        <div class="card">
            <h2>Usuario de test</h2>
            <p class="muted" style="margin-top:0">{{ $testUser->wa_id }} · no cuenta en rankings ni métricas.</p>
            <button class="btn ghost" id="reset" type="button">Reiniciar (vuelve al onboarding)</button>
        </div>
        <div class="card">
            <h2>Para probar</h2>
            <ul>
                <li><code>hola</code> la primera vez arranca el onboarding</li>
                <li><code>JUGAR</code>, <code>MENU</code>, <code>REGLAS</code>, <code>PISTA</code>, <code>RACHA</code>, <code>AYUDA</code></li>
                <li><code>BAJA</code> / <code>ALTA</code></li>
            </ul>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const chat = document.getElementById('chat');
    const input = document.getElementById('text');
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const history = @json($history);

    function bubble(direction, body, intent, imageUrl, sticker) {
        const el = document.createElement('div');
        el.className = 'bubble ' + direction + (sticker ? ' sticker' : '');
        if (imageUrl) {
            const img = document.createElement('img');
            img.src = imageUrl;
            img.alt = '';
            img.style.cssText = 'display:block;max-width:100%;border-radius:6px;margin-bottom:4px';
            el.appendChild(img);
        }
        el.appendChild(document.createTextNode(body ?? ''));
        if (intent && direction === 'out') {
            const tag = document.createElement('span');
            tag.className = 'intent';
            tag.textContent = intent;
            el.appendChild(tag);
        }
        chat.appendChild(el);
    }

    function buttons(list) {
        if (!list || !list.length) return;
        const box = document.createElement('div');
        box.className = 'buttons';
        list.forEach(b => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = b.title ?? b.reply?.title;
            btn.onclick = () => send(b.id ?? b.reply?.id, btn.textContent);
            box.appendChild(btn);
        });
        chat.appendChild(box);
    }

    // --- Probar cualquier juego ---
    const games = @json($games);
    const game = document.getElementById('game'), content = document.getElementById('content');
    const tryBtn = document.getElementById('try'), leave = document.getElementById('leave'), mode = document.getElementById('mode');

    function fillContent() {
        const items = games[game.value]?.items ?? [];
        content.replaceChildren(...items.map(i => new Option(i.label, i.id)));
        if (!items.length) content.add(new Option('No hay contenido cargado', ''));
        tryBtn.disabled = !items.length;
    }
    function setMode(name) {
        mode.textContent = name ? 'Probando ' + name : 'Simulador · usuario de test';
        leave.hidden = !name;
    }
    function post(url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body ?? {}) });
    }
    async function show(res) {
        const data = await res.json().catch(() => ({}));
        if (!res.ok) { bubble('out', '⚠️ ' + (data.message || data.error || 'Error ' + res.status)); scroll(); return; }
        if (!data.replies.length) bubble('out', '(sin respuesta)', data.intent);
        data.replies.forEach((r, i) => {
            bubble('out', r.body, i === data.replies.length - 1 ? data.intent : null, r.image_url, r.sticker);
            buttons(r.buttons);
        });
        setMode(data.previewing);
        scroll();
    }
    game.addEventListener('change', fillContent);
    tryBtn.addEventListener('click', async () => {
        document.getElementById('date').value = '';
        tryBtn.disabled = true;
        await show(await post(@json(route('admin.simulator.preview')), { content_item_id: content.value }));
        tryBtn.disabled = false;
        input.focus();
    });
    leave.addEventListener('click', async () => { await post(@json(route('admin.simulator.preview.stop'))); setMode(null); });
    fillContent();
    setMode(@json($previewing));

    function scroll() { chat.scrollTop = chat.scrollHeight; }

    history.forEach(m => { bubble(m.direction, m.body, m.intent, m.image_url, m.sticker); if (m.direction === 'out') buttons(m.buttons); });
    scroll();

    async function send(text, title) {
        bubble('in', title || text);
        scroll();
        await show(await post(@json(route('admin.simulator.send')), { text, title: title || null, date: document.getElementById('date').value || null }));
    }

    document.getElementById('composer').addEventListener('submit', e => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;
        input.value = '';
        send(text);
    });

    document.getElementById('reset').addEventListener('click', async () => {
        if (!confirm('¿Borrar las partidas y mensajes del usuario de test?')) return;
        await fetch(@json(route('admin.simulator.reset')), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
        chat.innerHTML = '';
        setMode(null);
    });
})();
</script>
@endpush
