@extends('public.night')

@section('title', 'Tateti: '.$duel->name(0).' contra '.($duel->status === 'waiting' ? 'quien se anime' : $duel->name(1)))
@section('robots', 'noindex')

@push('head')
<style>
    .duel .stage { width: min(26vw, 15vh, 130px); margin-top: 40px; }
    .duel [hidden] { display: none; }
    .score { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 12px; margin-top: 6px; font-weight: 700; line-height: 1.2; }
    .score .who { overflow-wrap: anywhere; padding: 6px 4px; border-bottom: 4px solid transparent; transition: border-color .2s; }
    .score .who.on { border-color: var(--c); }
    .score .who small { display: block; font-size: 13px; font-weight: 500; color: #C3CEE8; }
    .score output { font-size: 34px; letter-spacing: -.02em; font-variant-numeric: tabular-nums; white-space: nowrap; }

    .board { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; width: min(82vw, 42vh, 350px); margin: 8px auto 0; }
    .board button { position: relative; aspect-ratio: 1; padding: 0; border: 3px solid #35497D; border-radius: 20px; background: #1B2B50; cursor: default; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .board.mine button.free { cursor: pointer; border-color: #5D77B8; }
    .board.mine button.free:active { background: #263B6B; }
    .board button:focus-visible { outline: 3px solid #fff; outline-offset: 2px; }
    .board button.win { border-color: #fff; }

    /* Las fichas son caritas: la que se va cierra los ojos y late */
    .piece { position: absolute; inset: 11%; border-radius: 50%; background: var(--c); animation: land .3s cubic-bezier(.2, 1.7, .4, 1); }
    .piece::before, .piece::after { content: ""; position: absolute; top: 33%; width: 24%; height: 24%; border-radius: 30%; background: radial-gradient(circle at 62% 55%, var(--bocho-noche) 0 38%, #fff 42%); }
    .piece::before { left: 22%; } .piece::after { right: 22%; }
    .p0 { --c: #2F5BFF; } .p1 { --c: #FFB547; }
    .fading .piece { opacity: .45; animation: fade 1.1s ease-in-out infinite alternate; }
    .fading .piece::before, .fading .piece::after { height: 5%; top: 43%; background: #fff; }
    .win .piece { animation: party .6s calc(var(--n) * .1s) cubic-bezier(.3, 0, .3, 1) 3; }
    @keyframes land { from { transform: scale(.2); } }
    @keyframes fade { to { transform: scale(.82); } }
    @keyframes party { 40% { transform: translateY(-16%) scale(1.06, .98); } }

    .say { min-height: 44px; margin: 8px 0 0; font-size: 16px; line-height: 22px; color: #D6DEF2; display: grid; place-content: center; }
    .say b { color: #fff; }
    .ends { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .ends .second { background: #263B6B; color: #fff; box-shadow: 0 5px 0 #0A1328; }
    @media (max-height: 700px) { .duel .stage { margin-top: 32px; } .board { width: 36vh; gap: 8px; } }
    .link { display: inline-block; margin-top: 14px; padding: 8px 4px; background: none; border: 0; color: #fff; font: 500 15px "DM Sans", system-ui, sans-serif; text-decoration: underline; cursor: pointer; }
</style>
@endpush

@section('content')
<div class="hero duel">
    @include('public.face', ['rest' => 'mira', 'lines' => [$duel->status === 'waiting' ? '¿Vendrá?' : '¡A jugar!', 'Yo miro, nomás', 'No le digas que te ayudo', '¡No me toques el ojo!']])

    <div data-waiting>
        <h1>Mandale el duelo a tu rival</h1>
        <p class="today">Cuando acepte, el tablero aparece solo en esta página.</p>
        <button type="button" class="link" data-copy="{{ route('duels.show', $duel->code) }}">Copiar el link</button>
    </div>

    <div data-table hidden>
        <div class="score">
            <div class="who p0"><span></span><small></small></div>
            <output></output>
            <div class="who p1"><span></span><small></small></div>
        </div>
        <p class="say" aria-live="polite"></p>
        <div class="board">
            @for ($cell = 0; $cell < 9; $cell++)<button type="button" data-cell="{{ $cell }}"></button>@endfor
        </div>
    </div>

    @if ($telegramUrl)
        <p class="hint" data-telegram>¿Vas a salir de esta página? <a href="{{ $telegramUrl }}">Seguilo en Telegram</a> y te avisa cuando te toque.</p>
        <p class="hint" data-finished hidden>Bocho tiene un juego distinto cada día. <a href="{{ $telegramUrl }}">Jugalo en Telegram</a>, es gratis.</p>
    @endif
</div>

<div class="go" data-waiting><a href="{{ $inviteUrl }}" target="_blank" rel="noopener">Mandar por WhatsApp<small>Elegís a quién</small></a></div>
<div class="go" data-finished hidden>
    <div class="ends"><button type="button" data-rematch>Revancha</button><a class="second" data-share target="_blank" rel="noopener">Contarlo</a></div>
</div>

@push('scripts')
<script>
(() => {
    const $ = s => document.querySelector(s), all = s => document.querySelectorAll(s);
    const url = @json(route('duels.show', $duel->code)), token = @json(csrf_token());
    const cells = [...all('.board button')], board = $('.board'), say = $('.say');
    let state = @json($state), sending = false, timer, since = Date.now();

    const show = (selector, on) => all(selector).forEach(el => el.hidden = ! on);
    const owner = cell => state.marks[0].includes(cell) ? 0 : state.marks[1].includes(cell) ? 1 : null;
    const place = cell => 'fila ' + (Math.floor(cell / 3) + 1) + ', columna ' + (cell % 3 + 1);

    function draw(before) {
        const { me, status } = state, rival = 1 - me, mine = status === 'playing' && state.turn === me;
        show('[data-waiting]', status === 'waiting');
        show('[data-table]', status !== 'waiting');
        show('[data-finished]', status === 'finished');
        show('[data-telegram]', status !== 'finished');
        if (status === 'waiting') return;
        document.title = mine ? '¡Te toca! · Bocho' : 'Tateti: ' + state.names.join(' contra ');

        [0, 1].forEach(seat => {
            const who = $('.who.p' + seat);
            who.firstElementChild.textContent = state.names[seat];
            who.lastElementChild.textContent = seat === me ? 'Vos' : 'Tu rival';
            who.classList.toggle('on', status === 'playing' && state.turn === seat);
        });
        $('.score output').textContent = state.wins[0] + ' – ' + state.wins[1];

        board.classList.toggle('mine', mine);
        cells.forEach((button, cell) => {
            const seat = owner(cell), piece = button.firstElementChild;
            if (seat === null) piece?.remove();
            else if (! piece || ! piece.classList.contains('p' + seat)) button.innerHTML = '<span class="piece p' + seat + '"></span>';
            button.className = [seat === null ? 'free' : '', cell === state.fading ? 'fading' : '', state.line.includes(cell) ? 'win' : ''].join(' ').trim();
            button.style.setProperty('--n', state.line.indexOf(cell));
            button.disabled = false;
            button.setAttribute('aria-disabled', ! mine || seat !== null);
            button.setAttribute('aria-label', place(cell) + ': ' + (seat === null ? 'vacía' : seat === me ? 'tu ficha' : 'ficha de ' + state.names[seat]) + (cell === state.fading ? ', se borra en esta jugada' : ''));
        });

        if (status === 'finished') {
            say.innerHTML = '<span>' + state.result.html + '</span>'; // lo arma el servidor, ya escapado
            $('[data-share]').href = state.result.share;
        } else {
            say.textContent = ! mine ? 'Le toca a ' + state.names[rival] + '…' : state.fading === null ? 'Te toca: elegí una casilla.' : 'Te toca. Se borra tu ficha que late.';
        }
        if (before?.v !== state.v) react(before, mine);
    }

    function react(before, mine) {
        const { me, status, winner } = state, played = state.marks[mine ? 1 - me : me].at(-1);
        if (played !== undefined) carita.lookAt(cells[played]);
        if (status === 'finished') {
            carita.rest(winner === null ? 'mira' : winner === me ? 'feliz' : 'plano');
            carita.say(winner === null ? 'Empate' : winner === me ? (state.result.streak ? '¡Lo tenés de hijo!' : '¡Ganaste!') : (state.result.streak ? 'Uh… otra vez' : 'Uy…'), true);
        } else {
            carita.rest(mine ? 'reto' : 'mira');
            if (before) carita.say(before.status === 'waiting' ? '¡Aceptó!' : before.status === 'finished' ? '¡Revancha!' : mine ? '¡Te toca!' : 'A ver qué hace…', before.status !== 'playing');
        }
        if (before && mine && navigator.userActivation?.hasBeenActive) navigator.vibrate?.(60);
    }

    function update(next) {
        if (next.v < state.v) return;
        const before = state;
        state = next;
        if (next.v !== before.v) since = Date.now();
        draw(before);
    }

    async function send(path, body) {
        if (sending) return;
        sending = true;
        try {
            const response = await fetch(url + path, { method: 'POST', body: JSON.stringify(body || {}), headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token } });
            if (response.status === 419) return location.reload(); // la página quedó abierta mucho tiempo
            if (! response.ok) throw 0;
            update(await response.json());
        } catch {
            draw(state);
            say.textContent = 'No se pudo enviar. Revisá tu conexión y tocá de nuevo.';
        } finally {
            sending = false;
            wait();
        }
    }

    // Pregunta si jugó el otro: seguido al principio y cada vez menos. Con la página tapada, no pregunta.
    async function ask() {
        clearTimeout(timer);
        if (document.hidden) return;
        if (! sending) {
            try {
                const response = await fetch(url + '/estado?v=' + state.v, { headers: { Accept: 'application/json' } });
                if (response.status === 200) update(await response.json());
            } catch {} // sin conexión: prueba en la próxima
        }
        wait();
    }
    function wait() {
        clearTimeout(timer);
        const quiet = Date.now() - since;
        timer = setTimeout(ask, quiet < 60000 ? 1500 : quiet < 300000 ? 4000 : 15000);
    }
    document.addEventListener('visibilitychange', () => { if (! document.hidden) { since = Date.now(); ask(); } });

    board.addEventListener('click', e => {
        const button = e.target.closest('button'), cell = cells.indexOf(button);
        if (cell < 0 || sending || state.status !== 'playing' || state.turn !== state.me || owner(cell) !== null) return;
        // La ficha aparece enseguida; lo que manda es lo que contesta el servidor.
        button.innerHTML = '<span class="piece p' + state.me + '"></span>';
        if (state.fading !== null) cells[state.fading].replaceChildren();
        send('/jugar', { cell });
    });
    $('[data-rematch]').addEventListener('click', () => send('/revancha'));
    $('[data-copy]').addEventListener('click', async e => {
        try {
            await navigator.clipboard.writeText(e.target.dataset.copy);
            e.target.textContent = '¡Copiado!';
        } catch {
            prompt('Copiá el link:', e.target.dataset.copy);
        }
    });

    draw();
    wait();
    if (state.status !== 'waiting') react(null, state.status === 'playing' && state.turn === state.me);
})();
</script>
@endpush
@endsection
