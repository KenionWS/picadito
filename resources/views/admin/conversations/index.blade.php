@extends('admin.layout')

@section('title', $selected ? $selected->displayName() : 'Conversaciones')
@section('body_class', 'inbox-page')

@push('head')
<style>
    /* La bandeja ocupa toda la pantalla: lista | chat | datos del contacto (esta última, solo al tocar el nombre). */
    body.inbox-page { height: 100vh; height: 100dvh; display: flex; flex-direction: column; overflow: hidden; }
    .inbox-page .subnav { margin-bottom: 12px; }
    .inbox-page main { flex: 1; min-height: 0; width: 100%; max-width: none; padding: 14px 16px; display: flex; flex-direction: column; }
    .inbox-page .flash { flex: none; margin-bottom: 10px; }
    .inbox { flex: 1; min-height: 0; display: grid; grid-template-columns: 360px minmax(0, 1fr); gap: 14px; }
    .box { background: #fff; border: 1px solid var(--borde); border-radius: 14px; overflow: hidden; min-width: 0; min-height: 0; }

    /* Lista */
    .inbox-list { display: flex; flex-direction: column; }
    .list-head { padding: 14px 14px 10px; border-bottom: 1px solid var(--borde); }
    .list-head h1 { font-size: 18px; margin: 0 0 10px; }
    .list-head input[type=search] { width: 100%; background: #f6f3ec; }
    .pills { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; margin-top: 10px; }
    .pills::-webkit-scrollbar { display: none; }
    .pills a { flex: none; padding: 4px 10px; border-radius: 999px; border: 1px solid var(--borde); font-size: 12px; font-weight: 500; color: var(--gris); text-decoration: none; }
    .pills a.on { background: var(--bocho-noche); border-color: var(--bocho-noche); color: #fff; }
    #list { flex: 1; min-height: 0; overflow-y: auto; }
    #list .pagination { padding: 10px 14px; margin: 0; }
    .contact { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-bottom: 1px solid #f1ece1; color: inherit; text-decoration: none; position: relative; }
    .contact:hover { background: #faf6ee; }
    .contact.active { background: #eef2ff; }
    .contact.active::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--bocho-azul); }
    .avatar { flex: none; width: 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 700; font-size: 14px; background: #64708c; }
    .avatar.red { background: var(--rojo); } .avatar.green { background: #1f7d53; } .avatar.gray { background: #a7adba; }
    .contact-body { flex: 1; min-width: 0; }
    .contact-body > div { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
    .contact-body b { font-size: 15px; } .contact-body b, .contact-body .last { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .contact-body .last { color: var(--gris); font-size: 13px; } .contact-body time { flex: none; color: var(--gris); font-size: 12px; }
    .dot { flex: none; align-self: center; width: 9px; height: 9px; border-radius: 50%; }
    .dot.red { background: var(--rojo); } .dot.green { background: #1f7d53; }

    /* Chat */
    .pane { min-width: 0; min-height: 0; }
    .empty { height: 100%; display: grid; place-content: center; text-align: center; color: var(--gris); font-size: 15px; }
    .empty span { font-size: 40px; }
    .conv { height: 100%; display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; position: relative; }
    .conv.info-open { grid-template-columns: minmax(0, 1fr) 310px; }
    .window { display: flex; flex-direction: column; }
    .chat-head { flex: none; display: flex; align-items: center; gap: 10px; padding: 9px 14px; background: var(--bocho-noche); color: #fff; }
    .chat-head .back { display: none; color: #fff; text-decoration: none; font-size: 22px; padding: 0 4px; }
    .who-btn { flex: 1; min-width: 0; display: flex; align-items: center; gap: 12px; background: none; border: 0; border-radius: 8px; padding: 3px; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .who-btn:hover b { text-decoration: underline; }
    .who-btn .avatar { background: var(--bocho-azul); }
    .who-btn span.txt { min-width: 0; } .who-btn b, .who-btn small { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .who-btn small { color: #b9c1d4; font-size: 12px; }
    .chat-head form { flex: none; }
    .hbtn { border: 1px solid rgba(255,255,255,.3); background: transparent; color: #fff; border-radius: 999px; padding: 6px 12px; font: inherit; font-size: 13px; cursor: pointer; white-space: nowrap; }
    .hbtn:hover { background: rgba(255,255,255,.12); } .hbtn.main { background: var(--bocho-azul); border-color: var(--bocho-azul); font-weight: 700; } .hbtn.danger { color: #ff9d9d; border-color: #ff9d9d; }

    .chat { flex: 1; min-height: 0; overflow-y: auto; background: var(--fondo-wa); padding: 16px 5%; display: flex; flex-direction: column; gap: 5px; }
    .msg { max-width: 72%; padding: 7px 10px 5px; border-radius: 9px; font-size: 14px; line-height: 1.4; box-shadow: 0 1px 1px rgba(0,0,0,.08); overflow-wrap: anywhere; }
    .msg .txt { white-space: pre-wrap; }
    .msg .txt a { color: #027eb5; }
    .msg.in { background: #fff; align-self: flex-start; border-top-left-radius: 2px; }
    .msg.out { background: #d9fdd3; align-self: flex-end; border-top-right-radius: 2px; }
    .msg.admin { background: #fff3c9; }
    .msg .from { font-size: 11px; font-weight: 700; color: #7a5800; }
    .msg.failed { outline: 2px solid var(--rojo); }
    .msg .meta { text-align: right; font-size: 11px; color: var(--gris); margin-top: 1px; }
    .msg .meta .read { color: #027eb5; }
    .msg .btns { margin: 6px -10px 0; border-top: 1px solid rgba(0,0,0,.08); }
    .msg .btns span { display: block; text-align: center; padding: 6px; color: #027eb5; font-weight: 500; font-size: 13px; border-bottom: 1px solid rgba(0,0,0,.06); }
    .msg img { display: block; max-width: 100%; border-radius: 6px; margin-bottom: 4px; }
    .msg.sticker { background: transparent; box-shadow: none; padding: 0; }
    .msg.sticker img { width: 120px; height: 120px; }
    .msg.not-understood { outline: 2px dashed var(--bocho-casi); }
    .date, .marker { align-self: center; font-size: 12px; padding: 4px 11px; border-radius: 8px; margin: 8px 0; }
    .date { background: #fff; color: var(--gris); box-shadow: 0 1px 1px rgba(0,0,0,.08); }
    .marker { background: rgba(20,33,61,.75); color: #fff; border-radius: 999px; margin: 5px 0; }
    .older { align-self: center; }

    .confused { flex: none; display: flex; align-items: center; justify-content: space-between; gap: 6px 12px; flex-wrap: wrap; background: #fff1d9; color: #7a4a00; font-size: 14px; padding: 8px 14px; }
    .confused[hidden] { display: none; }
    .composer { flex: none; background: #f6f3ec; border-top: 1px solid var(--borde); padding: 9px 12px; }
    .composer form { display: flex; align-items: flex-end; gap: 8px; background: #fff; border: 1px solid var(--borde); border-radius: 14px; padding: 5px 5px 5px 13px; }
    .composer textarea { flex: 1; min-height: 0; height: 38px; max-height: 130px; border: 0; outline: 0; resize: none; padding: 9px 0; line-height: 20px; }
    .composer button { flex: none; width: 40px; height: 38px; border: 0; border-radius: 11px; background: var(--bocho-azul); color: #fff; cursor: pointer; display: grid; place-items: center; }
    .composer button:disabled { opacity: .45; cursor: default; }
    .composer .note { font-size: 12px; color: var(--gris); margin: 5px 4px 0; }
    .composer .note.bad { color: var(--rojo); }

    /* Datos del contacto */
    .info { display: none; overflow-y: auto; position: relative; }
    .conv.info-open .info { display: block; }
    .info .close { position: absolute; top: 10px; right: 10px; border: 0; background: none; font-size: 20px; line-height: 1; padding: 6px; color: var(--gris); cursor: pointer; }
    .info-top { text-align: center; padding: 22px 16px 16px; }
    .info-top .avatar { width: 64px; height: 64px; font-size: 20px; margin: 0 auto 8px; background: var(--bocho-azul); }
    .info section { border-top: 1px solid var(--borde); padding: 14px 16px; }
    .info h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--gris); margin: 0 0 8px; }
    .kv { display: flex; justify-content: space-between; gap: 10px; font-size: 14px; padding: 3px 0; } .kv span { color: var(--gris); }
    .play { font-size: 13px; padding: 6px 0; } .play + .play { border-top: 1px solid #f1ece1; }

    @media (max-width: 1100px) { .inbox { grid-template-columns: 300px minmax(0, 1fr); } .conv.info-open { grid-template-columns: minmax(0, 1fr); } .conv.info-open .info { position: absolute; inset: 0 0 0 auto; width: min(340px, 100%); z-index: 5; box-shadow: -8px 0 24px rgba(0,0,0,.18); } }
    @media (max-width: 760px) {
        .inbox-page main { padding: 0 !important; } .inbox-page .subnav { margin: 0; padding: 10px 14px; } .inbox { grid-template-columns: minmax(0, 1fr); gap: 0; } .inbox .box { border-radius: 0; border-width: 0; }
        .inbox.open .inbox-list, .inbox:not(.open) .pane { display: none; }
        .chat-head .back { display: block; } .chat-head { padding: 8px; gap: 6px; } .chat-head .hbtn { padding: 6px 9px; font-size: 12px; } .msg { max-width: 85%; }
        .inbox-page:has(.inbox.open) :is(header.top, .subnav) { display: none; }
        body.inbox-page:has(.inbox.open) { padding-bottom: 0; }
    }
</style>
@endpush

@section('content')
<div class="inbox {{ $selected ? 'open' : '' }}" id="inbox">
    <div class="box inbox-list">
        <div class="list-head">
            <h1>Conversaciones</h1>
            <form method="GET" action="{{ route('admin.conversations') }}" id="search">
                @if ($filter)<input type="hidden" name="estado" value="{{ $filter }}">@endif
                @if ($channel)<input type="hidden" name="canal" value="{{ $channel }}">@endif
                <input type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre, teléfono o código" aria-label="Buscar" autocomplete="off">
            </form>
            <div class="pills" aria-label="Por dónde juega">
                @foreach (['' => 'Todas', 'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram'] as $key => $label)
                    <a href="{{ route('admin.conversations', array_filter(['canal' => $key, 'estado' => $filter, 'q' => $q])) }}" class="{{ $channel === $key ? 'on' : '' }}">{{ $label }}</a>
                @endforeach
            </div>
            <div class="pills" aria-label="Estado">
                @foreach (['' => 'Cualquier estado', 'sin_responder' => 'Para responder', 'sin_entender' => 'Sin entender', 'pausadas' => 'Bot pausado', 'bloqueadas' => 'Bloqueadas', 'prueba' => 'De prueba'] as $key => $label)
                    <a href="{{ route('admin.conversations', array_filter(['estado' => $key, 'canal' => $channel, 'q' => $q])) }}" class="{{ $filter === $key ? 'on' : '' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div id="list">@include('admin.conversations.list')</div>
    </div>

    <div class="pane" id="pane">
        @if ($selected)
            @include('admin.conversations.pane', ['user' => $selected])
        @else
            <div class="box empty"><div><span>💬</span><br>Elegí una conversación de la lista para verla acá.</div></div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const inbox = document.getElementById('inbox'), pane = document.getElementById('pane'), list = document.getElementById('list');
    const listUrl = @json($listUrl), homeUrl = @json($homeUrl);
    const MARKERS = { play_start: '▶ Empezó una partida', play_finished: '🏁 Terminó la partida', day_changed: '📅 Cambio de día' };
    const TICKS = { read: '✓✓', delivered: '✓✓', sent: '✓', failed: '⚠', queued: '…' };
    const json = { headers: { Accept: 'application/json' } };
    let conv = null;      // conversación abierta: { messages, urls, chat... }
    let opening = 0;      // para descartar la respuesta si se tocó otra mientras cargaba

    // --- Mensajes -----------------------------------------------------------------------------

    // Formato de WhatsApp: *negrita*, _cursiva_, ~tachado~ y links. Siempre se escapa antes.
    function format(text) {
        const box = document.createElement('div');
        box.textContent = text;
        return box.innerHTML
            .replace(/(^|[^\w*])\*(\S(?:[^\n]*?\S)??)\*(?![\w*])/g, '$1<strong>$2</strong>')
            .replace(/(^|[^\w_])_([^\s_](?:[^\n_]*[^\s_])?)_(?![\w_])/g, '$1<em>$2</em>')
            .replace(/(^|[^\w~])~(\S(?:[^\n]*?\S)??)~(?![\w~])/g, '$1<del>$2</del>')
            .replace(/https?:\/\/[^\s<"]+/g, u => `<a href="${u}" target="_blank" rel="noopener">${u}</a>`);
    }

    function el(tag, className, text) {
        const e = document.createElement(tag);
        if (className) e.className = className;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function bubble(m) {
        const box = el('div', ['msg', m.direction, m.sent_by === 'admin' && 'admin', m.delivery === 'failed' && 'failed',
            m.direction === 'in' && m.understood === false && 'not-understood', m.sticker && 'sticker'].filter(Boolean).join(' '));
        box.title = [m.intent && 'intent: ' + m.intent, m.delivery && 'entrega: ' + m.delivery, m.channel === 'telegram' && 'por Telegram', m.error && 'error: ' + m.error].filter(Boolean).join(' · ');
        if (m.sent_by === 'admin') box.append(el('div', 'from', 'Respuesta a mano'));
        if (m.image_url) { const img = el('img'); img.src = m.image_url; img.alt = ''; box.append(img); }
        if (m.body) { const t = el('div', 'txt'); t.innerHTML = format(m.body); box.append(t); }
        const meta = el('div', 'meta', m.time);
        if (m.direction === 'out') meta.append(' ', el('span', m.delivery === 'read' ? 'read' : '', TICKS[m.delivery] || ''));
        box.append(meta);
        if (m.buttons && m.buttons.length) { const b = el('div', 'btns'); m.buttons.forEach(t => b.append(el('span', '', t))); box.append(b); }
        return box;
    }

    function append(m) {
        if (m.day !== conv.lastDay) { conv.chat.append(el('div', 'date', m.day)); conv.lastDay = m.day; }
        if (MARKERS[m.intent] && m.direction === 'in' && m.intent !== 'play_finished') conv.chat.append(el('div', 'marker', MARKERS[m.intent]));
        conv.chat.append(bubble(m));
        conv.lastIntent = m.intent;
    }

    // El cartel para desmarcar, solo si lo último que escribió no se entendió.
    function updateConfused() {
        const form = pane.querySelector('#confused');
        if (!form) return;
        const last = conv.messages.findLast(m => m.direction === 'in');
        form.hidden = !last || last.understood !== false;
        form.message.value = last ? last.id : '';
    }

    function renderAll() {
        updateConfused();
        conv.chat.replaceChildren();
        conv.lastDay = null;
        if (conv.hasOlder) {
            const b = el('button', 'btn ghost small older', 'Ver mensajes anteriores');
            b.type = 'button'; b.onclick = loadOlder;
            conv.chat.append(b);
        }
        conv.messages.forEach((m, i) => {
            append(m);
            // El cartel de fin va después de la última burbuja de ese cierre.
            if (m.intent === 'play_finished' && m.direction === 'out' && conv.messages[i + 1]?.intent !== 'play_finished') conv.chat.append(el('div', 'marker', MARKERS.play_finished));
        });
    }

    // Las imágenes, los stickers y la tipografía cargan después y empujan el chat: se vuelve a bajar cuando terminan.
    function toBottom(chat) {
        const down = () => { chat.scrollTop = chat.scrollHeight; };
        down();
        requestAnimationFrame(down);
        document.fonts?.ready.then(down);
        chat.querySelectorAll('img').forEach(img => { if (!img.complete) img.addEventListener('load', down, { once: true }); });
    }

    async function loadOlder() {
        const c = conv, first = c.messages[0];
        const res = await fetch(c.urls.messages + '?before=' + first.id, json);
        if (!res.ok || c !== conv) return;
        const data = await res.json(), fromBottom = c.chat.scrollHeight - c.chat.scrollTop;
        c.messages = [...data.messages, ...c.messages];
        c.hasOlder = data.has_older;
        renderAll();
        c.chat.scrollTop = c.chat.scrollHeight - fromBottom;
    }

    async function poll(forceBottom = false) {
        const c = conv;
        if (!c || c.polling) return;
        c.polling = true;
        try {
            const after = c.messages.length ? c.messages[c.messages.length - 1].id : 0;
            const res = await fetch(c.urls.messages + '?after=' + after, json);
            if (!res.ok || c !== conv) return;
            const data = await res.json();
            c.windowEndsAt = data.window_ends_at;
            updateWindow();
            if (data.messages.length) {
                const atBottom = c.chat.scrollHeight - c.chat.scrollTop - c.chat.clientHeight < 80, top = c.chat.scrollTop;
                c.messages.push(...data.messages);
                renderAll();
                if (atBottom || forceBottom) toBottom(c.chat); else c.chat.scrollTop = top;
            }
        } catch (e) { /* sin conexión: reintenta en el próximo ciclo */ } finally { c.polling = false; }
    }

    // --- Responder a mano ---------------------------------------------------------------------

    function note(text, bad = false) {
        const n = pane.querySelector('#note');
        if (n) { n.textContent = text; n.classList.toggle('bad', bad); }
    }

    function updateWindow() {
        const form = pane.querySelector('#reply');
        if (!conv || !form) return;
        const telegram = conv.channel === 'telegram';
        const ms = conv.windowEndsAt ? new Date(conv.windowEndsAt) - new Date() : 0, open = telegram ? !conv.telegramBlocked : ms > 0;
        form.text.disabled = !open;
        form.querySelector('button').disabled = !open;
        if (conv.error) return note(conv.error, true);
        if (telegram) return note(open ? 'Le llega por Telegram.' : 'Bloqueó el bot en Telegram: no se le puede escribir hasta que vuelva a escribir.');
        if (!conv.windowEndsAt) return note('Nunca escribió: WhatsApp no deja mandarle un mensaje libre.');
        if (!open) return note('⏱ Pasaron más de 24 h desde su último mensaje: WhatsApp no deja escribirle hasta que vuelva a escribir.');
        note(`⏱ Podés responderle durante ${Math.floor(ms / 3600000)} h ${Math.floor(ms % 3600000 / 60000)} min más.`);
    }

    async function reply(form) {
        const c = conv, text = form.text.value.trim();
        if (!text || c.sending || form.text.disabled) return;
        c.sending = true;
        c.error = null;
        try {
            const res = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) });
            const data = await res.json().catch(() => ({}));
            if (c !== conv) return;
            if (res.ok) { form.text.value = ''; grow(form.text); }
            else c.error = data.message || 'No se pudo enviar (error ' + res.status + ').';
        } catch (e) { c.error = 'No hay conexión: el mensaje no se envió.'; } finally { c.sending = false; }
        updateWindow();
        await poll(true);
        refreshList();
    }

    function grow(t) { t.style.height = '38px'; t.style.height = Math.min(130, t.scrollHeight) + 'px'; }

    // --- Abrir conversaciones -----------------------------------------------------------------

    function init() {
        const data = pane.querySelector('#conv-data');
        if (!data) { conv = null; return; }
        const d = JSON.parse(data.textContent);
        conv = { id: d.id, messages: d.messages, hasOlder: d.has_older, windowEndsAt: d.window_ends_at, channel: d.channel, telegramBlocked: d.telegram_blocked, urls: d.urls, chat: pane.querySelector('#chat') };
        renderAll();
        toBottom(conv.chat);
        updateWindow();
        document.title = d.name + ' · Bocho';
        mark();
    }

    function mark() {
        list.querySelectorAll('.contact').forEach(a => a.classList.toggle('active', !!conv && Number(a.dataset.id) === conv.id));
    }

    async function open(href, push = true) {
        const turn = ++opening, url = new URL(href, location.href);
        url.searchParams.set('panel', '1');
        try {
            const res = await fetch(url);
            if (turn !== opening) return;
            if (!res.ok || res.redirected) throw new Error();
            pane.innerHTML = await res.text();
        } catch (e) { location.href = href; return; }
        if (push) history.pushState({}, '', href);
        inbox.classList.add('open');
        init();
        if (matchMedia('(min-width: 761px)').matches) pane.querySelector('#reply textarea')?.focus();
    }

    function close() {
        opening++;
        conv = null;
        inbox.classList.remove('open');
        mark();
    }

    list.addEventListener('click', e => {
        const a = e.target.closest('.contact');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        open(a.href);
    });
    window.addEventListener('popstate', () => {
        if (/\/conversaciones\/\d+$/.test(location.pathname)) open(location.href, false); else location.reload();
    });

    pane.addEventListener('click', e => {
        const layout = pane.querySelector('.conv');
        if (e.target.closest('[data-info]')) {
            const on = layout.classList.toggle('info-open');
            pane.querySelector('.who-btn').setAttribute('aria-expanded', on);
        }
        if (e.target.closest('.back')) { e.preventDefault(); history.pushState({}, '', homeUrl); close(); }
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') pane.querySelector('.conv')?.classList.remove('info-open'); });
    pane.addEventListener('submit', e => { if (e.target.id === 'reply') { e.preventDefault(); reply(e.target); } });
    pane.addEventListener('input', e => { if (e.target.name === 'text') { grow(e.target); if (conv.error) { conv.error = null; updateWindow(); } } });
    pane.addEventListener('keydown', e => {
        if (e.target.name === 'text' && e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); e.target.form.requestSubmit(); }
    });

    // --- La lista se actualiza sola -----------------------------------------------------------

    async function refreshList() {
        try {
            const res = await fetch(listUrl);
            if (res.ok && !res.redirected) { list.innerHTML = await res.text(); mark(); }
        } catch (e) { /* reintenta en el próximo ciclo */ }
    }

    let timer;
    const search = document.getElementById('search');
    search.q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => search.submit(), 450); });
    if (search.q.value) { search.q.focus(); search.q.setSelectionRange(999, 999); }

    document.querySelector('.pills .on')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });

    init();
    setInterval(() => { if (!document.hidden) poll(); }, 8000);
    setInterval(() => { if (!document.hidden) refreshList(); }, 15000);
    setInterval(updateWindow, 30000);
})();
</script>
@endpush
