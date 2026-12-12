@extends('admin.layout')

@section('title', $user->displayName())

@push('head')
<style>
    .conv { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
    @media (max-width: 900px) { .conv { grid-template-columns: 1fr; } }
    .chat { background: var(--fondo-wa); border-radius: 12px; padding: 14px; height: 62vh; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
    .msg { max-width: 75%; padding: 7px 10px 18px; border-radius: 8px; white-space: pre-wrap; word-wrap: break-word; position: relative; font-size: 14px; box-shadow: 0 1px 1px rgba(0,0,0,.08); }
    .msg.in { background: #fff; align-self: flex-start; }
    .msg.out { background: #d9fdd3; align-self: flex-end; }
    .msg.admin { background: #fff3c9; }
    .msg.failed { outline: 2px solid var(--rojo); }
    .msg .meta { position: absolute; right: 8px; bottom: 3px; font-size: 11px; color: var(--gris); }
    .msg .btns { display: flex; flex-direction: column; gap: 3px; margin-top: 6px; }
    .msg .btns span { background: rgba(255,255,255,.7); border-radius: 6px; text-align: center; padding: 4px; color: #027eb5; font-weight: 600; font-size: 13px; }
    .msg img { display: block; max-width: 100%; border-radius: 6px; margin-bottom: 4px; }
    .msg.sticker { background: transparent; box-shadow: none; padding: 0 0 16px; }
    .msg.sticker img { width: 120px; height: 120px; }
    .msg.not-understood { outline: 2px dashed var(--bocho-casi); }
    .marker { align-self: center; background: rgba(20,33,61,.75); color: #fff; font-size: 12px; padding: 3px 10px; border-radius: 999px; margin: 6px 0; }
    .side .card + .card { margin-top: 12px; }
</style>
@endpush

@section('content')
    <p><a href="{{ route('admin.conversations') }}">← Conversaciones</a></p>
    <div class="row" style="justify-content:space-between;margin-bottom:12px">
        <div>
            <h1 style="margin:0">{{ $user->alias ?? '(sin alias)' }}</h1>
            <div class="muted">{{ $user->profile_name }} · {{ $user->is_test ? 'usuario del simulador' : auth('admin')->user()->phone($user->wa_id) }}</div>
        </div>
        <div>@include('admin.conversations.status', ['user' => $user])</div>
    </div>

    <div class="conv">
        <div>
            <div class="chat" id="chat">
                @if ($olderUrl)
                    <a class="marker" style="text-decoration:none" href="{{ $olderUrl }}">Ver mensajes anteriores</a>
                @endif
            </div>

            @if (auth('admin')->user()->canEdit())
                <form method="POST" action="{{ route('admin.conversations.reply', $user) }}" style="margin-top:10px">
                    @csrf
                    <div class="row" style="align-items:stretch">
                        <textarea name="text" rows="2" maxlength="1000" placeholder="Responder a mano…" style="flex:1;min-height:44px" @disabled(! $windowEndsAt?->isFuture())>{{ old('text') }}</textarea>
                        <button class="btn" @disabled(! $windowEndsAt?->isFuture())>Enviar</button>
                    </div>
                    <div class="muted" id="window" style="margin-top:4px"></div>
                </form>
            @endif
        </div>

        <div class="side">
            <div class="card">
                <b>Usuario</b>
                <p class="muted" style="margin:6px 0 0">
                    Racha: {{ $user->current_streak }} (máx. {{ $user->best_streak }})<br>
                    Código de referido: {{ $user->referral_code }}<br>
                    Resumen diario: {{ $user->notify_results ? 'sí' : 'no' }}<br>
                    Aviso del juego: {{ $user->notify_daily ? 'sí' : 'no' }}<br>
                    Alta: {{ $user->created_at?->format('d/m/Y') }}
                </p>
            </div>

            @if (auth('admin')->user()->canEdit())
                <div class="card">
                    <form method="POST" action="{{ route('admin.conversations.pause', $user) }}">
                        @csrf
                        <button class="btn {{ $user->bot_paused ? '' : 'ghost' }}" style="width:100%">{{ $user->bot_paused ? 'Reanudar el bot' : 'Pausar el bot' }}</button>
                    </form>
                    <p class="muted">Con el bot pausado, los mensajes del usuario llegan acá pero el bot no contesta.</p>
                    <form method="POST" action="{{ route('admin.conversations.block', $user) }}"
                          onsubmit="return confirm('{{ $user->status === 'blocked' ? '¿Desbloquear a este usuario?' : '¿Bloquear a este usuario? El bot deja de responderle.' }}')">
                        @csrf
                        <button class="btn {{ $user->status === 'blocked' ? 'ghost' : 'danger' }}" style="width:100%">{{ $user->status === 'blocked' ? 'Desbloquear' : 'Bloquear' }}</button>
                    </form>
                </div>
            @endif

            <div class="card">
                <b>Últimas partidas</b>
                @forelse ($plays as $play)
                    <div class="muted" style="margin-top:6px">
                        {{ $play->challenge->snapshot['_meta']['name'] ?? '' }} #{{ $play->challenge->number }}
                        ({{ $play->challenge->game_day->format('d/m') }}):
                        {{ ['won' => 'ganó', 'lost' => 'perdió', 'in_progress' => 'jugando', 'abandoned' => 'abandonó', 'voided' => 'anulada'][$play->status] ?? $play->status }}
                        @if ($play->score !== null) · {{ $play->score }} pts @endif
                        @if (auth('admin')->user()->canEdit() && $play->challenge->game_day->toDateString() === $today)
                            <form method="POST" action="{{ route('admin.conversations.reset_play', [$user, $play]) }}" style="margin-top:4px"
                                  onsubmit="return confirm('¿Borrar esta partida? Vuelve a jugar el desafío de hoy desde cero y se le recalcula la racha.')">
                                @csrf
                                <button class="btn ghost small">Resetear partida</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="muted">Todavía no jugó.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    const chat = document.getElementById('chat');
    const pollUrl = @json(route('admin.conversations.poll', $user));
    const isLatestPage = @json(! request()->has('before'));
    let lastId = 0;
    let windowEndsAt = @json($windowEndsAt?->toIso8601String());

    const MARKERS = { play_start: '▶ Empezó una partida', play_finished: '🏁 Terminó la partida', day_changed: '📅 Cambio de día' };

    function render(m) {
        const el = document.createElement('div');
        el.className = 'msg ' + m.direction + (m.sent_by === 'admin' ? ' admin' : '') + (m.delivery === 'failed' ? ' failed' : '')
            + (m.direction === 'in' && m.understood === false ? ' not-understood' : '') + (m.sticker ? ' sticker' : '');
        el.title = [m.intent ? 'intent: ' + m.intent : null, m.sent_by === 'admin' ? 'respuesta manual' : null,
            m.delivery ? 'entrega: ' + m.delivery : null, m.error ? 'error: ' + m.error : null].filter(Boolean).join(' · ');
        if (m.image_url) {
            const img = document.createElement('img');
            img.src = m.image_url; img.alt = '';
            el.appendChild(img);
        }
        el.appendChild(document.createTextNode(m.body));
        if (m.buttons && m.buttons.length) {
            const box = document.createElement('div');
            box.className = 'btns';
            m.buttons.forEach(t => { const s = document.createElement('span'); s.textContent = t; box.appendChild(s); });
            el.appendChild(box);
        }
        const meta = document.createElement('span');
        meta.className = 'meta';
        meta.textContent = m.time + (m.direction === 'out' ? ' ' + ({ read: '✓✓', delivered: '✓✓', sent: '✓', failed: '⚠', queued: '…' }[m.delivery] || '') : '');
        el.appendChild(meta);

        if (MARKERS[m.intent] && m.intent !== 'play_finished') addMarker(MARKERS[m.intent]);
        chat.appendChild(el);
        if (m.intent === 'play_finished') addMarker(MARKERS.play_finished);
        lastId = Math.max(lastId, m.id);
    }

    function addMarker(text) {
        const d = document.createElement('div');
        d.className = 'marker'; d.textContent = text;
        chat.appendChild(d);
    }

    function updateWindow() {
        const box = document.getElementById('window');
        if (!box) return;
        if (!windowEndsAt) { box.textContent = 'El usuario nunca escribió: no se le puede mandar un mensaje libre.'; return; }
        const ms = new Date(windowEndsAt) - new Date();
        if (ms <= 0) { box.textContent = '⏱ Ventana de 24 h cerrada: WhatsApp no deja escribirle hasta que vuelva a mandar un mensaje.'; return; }
        const h = Math.floor(ms / 3600000), min = Math.floor(ms % 3600000 / 60000);
        box.textContent = `⏱ Podés responder durante ${h} h ${min} min más.`;
    }

    @json($messages).forEach(render);
    chat.scrollTop = chat.scrollHeight;
    updateWindow();
    setInterval(updateWindow, 30000);

    if (isLatestPage) {
        setInterval(async () => {
            try {
                const res = await fetch(pollUrl + '?after=' + lastId, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                const atBottom = chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
                data.messages.forEach(render);
                windowEndsAt = data.window_ends_at;
                updateWindow();
                if (data.messages.length && atBottom) chat.scrollTop = chat.scrollHeight;
            } catch (e) { /* sin conexión: reintenta en el próximo ciclo */ }
        }, 10000);
    }
</script>
@endpush
