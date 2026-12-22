@extends('public.night')

@section('title', $copy['name'].': '.$duel->name(0).' contra '.($duel->status === 'waiting' ? 'quien se anime' : $duel->name(1)))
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

    .board { display: grid; grid-template-columns: repeat(var(--size, 3), 1fr); gap: 10px; width: min(82vw, 42vh, 350px); margin: 8px auto 0; }
    .board button { position: relative; aspect-ratio: 1; padding: 0; border: 3px solid #35497D; border-radius: 20px; background: #1B2B50; cursor: default; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .board.mine button.free { cursor: pointer; border-color: #5D77B8; }
    .board.mine button.free:active { background: #263B6B; }
    .board button:focus-visible { outline: 3px solid #fff; outline-offset: 2px; }
    .board button.win { border-color: #fff; }

    /* Las fichas y las minas son caritas */
    .piece { position: absolute; inset: 11%; border-radius: 50%; background: var(--c); animation: land .3s cubic-bezier(.2, 1.7, .4, 1); }
    .piece::before, .piece::after { content: ""; position: absolute; top: 33%; width: 24%; height: 24%; border-radius: 30%; background: radial-gradient(circle at 62% 55%, var(--bocho-noche) 0 38%, #fff 42%); }
    .piece::before { left: 22%; } .piece::after { right: 22%; }
    .p0 { --c: #2F5BFF; } .p1 { --c: #FFB547; }
    .win .piece { animation: party .6s calc(var(--n) * .1s) cubic-bezier(.3, 0, .3, 1) 3; }
    @keyframes land { from { transform: scale(.2); } }
    @keyframes party { 40% { transform: translateY(-16%) scale(1.06, .98); } }

    .say { min-height: 44px; margin: 8px 0 0; font-size: 16px; line-height: 22px; color: #D6DEF2; display: grid; place-content: center; }
    .say b { color: #fff; }
    .ends { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; max-width: 440px; margin: 0 auto; }
    .ends .second { background: #263B6B; color: #fff; box-shadow: 0 5px 0 #0A1328; }
    @media (max-height: 700px) { .duel .stage { margin-top: 32px; } .board { width: 36vh; gap: 8px; } }
    .link { display: inline-block; margin-top: 14px; padding: 8px 4px; background: none; border: 0; color: #fff; font: 500 15px "DM Sans", system-ui, sans-serif; text-decoration: underline; cursor: pointer; }
</style>
@endpush

@section('content')
<div class="hero duel">
    @include('public.face', ['rest' => 'mira', 'lines' => [$duel->status === 'waiting' ? '¿Vendrá?' : '¡A jugar!', 'Yo miro, nomás', '¿Se arrugó?']])

    <div data-waiting>
        <h1>Mandale el duelo a tu rival</h1>
        <p class="today">Cuando acepte, el tablero aparece solo en esta página.</p>
        <button type="button" class="link" data-copy="{{ $duel->url() }}">Copiar el link</button>
    </div>

    <div data-table hidden>
        <div class="score">
            <div class="who p0"><span></span><small></small></div>
            <output></output>
            <div class="who p1"><span></span><small></small></div>
        </div>
        <p class="say" aria-live="polite"></p>
        @if (view()->exists('public.duel-'.$duel->game.'-mesa'))
            @include('public.duel-'.$duel->game.'-mesa')
        @else
            <div class="board">
                @for ($cell = 0; $cell < $duel->rules()::CELLS; $cell++)<button type="button" data-cell="{{ $cell }}"></button>@endfor
            </div>
        @endif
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

@include('public.duel-'.$duel->game)

@push('scripts')
<script>
(() => {
    const $ = s => document.querySelector(s), all = s => document.querySelectorAll(s);
    const url = @json($duel->url()), token = @json(csrf_token());
    const game = window.juego, cells = [...all('.board button')], board = $('.board'), say = $('.say');
    board?.style.setProperty('--size', game.size); // el Código secreto no tiene tablero: dibuja su mesa en game.draw
    let state = @json($state), sending = false, timer, since = Date.now();

    const show = (selector, on) => all(selector).forEach(el => el.hidden = ! on);
    const place = cell => 'fila ' + (Math.floor(cell / game.size) + 1) + ', columna ' + (cell % game.size + 1);

    function draw(before) {
        const { me, status } = state, rival = 1 - me, mine = status === 'playing' && state.turn === me;
        show('[data-waiting]', status === 'waiting');
        show('[data-table]', status !== 'waiting');
        show('[data-finished]', status === 'finished');
        show('[data-telegram]', status !== 'finished');
        if (status === 'waiting') return;
        document.title = mine ? '¡Te toca! · Bocho' : @json($copy['name'].': ') + state.names.join(' contra ');

        [0, 1].forEach(seat => {
            const who = $('.who.p' + seat);
            who.firstElementChild.textContent = state.names[seat];
            who.lastElementChild.textContent = (seat === me ? 'Vos' : 'Tu rival') + game.note(state, seat);
            who.classList.toggle('on', status === 'playing' && state.turn === seat);
        });
        $('.score output').textContent = game.score(state).join(' – ');

        board?.classList.toggle('mine', mine);
        game.draw?.(state, mine);
        cells.forEach((button, cell) => {
            const { piece = null, text = '', css = '', label } = game.cell(state, cell), old = button.querySelector('.piece');
            // La ficha que ya estaba no se toca: así no repite la animación de entrada.
            if (piece === null) button.textContent = text;
            else if (old && game.flip) old.className = 'piece p' + piece + (old.classList.contains('p' + piece) ? '' : ' flip');
            else if (! old?.classList.contains('p' + piece)) button.innerHTML = '<span class="piece p' + piece + '"><i></i></span>';
            button.className = css + (game.free(state, cell) ? ' free' : '');
            button.style.setProperty('--n', state.line?.indexOf(cell) ?? 0);
            button.setAttribute('aria-disabled', ! mine || ! game.free(state, cell));
            button.setAttribute('aria-label', place(cell) + ': ' + label);
        });

        if (status === 'finished') {
            say.innerHTML = '<span>' + state.result.html + '</span>'; // lo arma el servidor, ya escapado
            $('[data-share]').href = state.result.share;
        } else {
            say.textContent = ! mine ? game.wait?.(state) ?? 'Le toca a ' + state.names[rival] + '…' : game.turn(state);
        }
        if (before?.v !== state.v) react(before, mine);
    }

    function react(before, mine) {
        const { me, status, winner } = state, played = game.last(state, mine);
        if (played != null) carita.lookAt(cells[played]);
        if (status === 'finished') {
            carita.rest(winner === null ? 'mira' : winner === me ? 'feliz' : 'plano');
            const streak = state.result.streak;
            if (winner === null) carita.say('Empate', true, ['¿Desempatan?']);
            else if (winner === me) carita.say(streak ? '¡Lo tenés de hijo!' : '¡Ganaste!', true, ['¿Otra?', 'Contalo, dale', 'Qué bocho, eh']);
            else carita.say(streak ? 'Uh… otra vez' : 'Uy…', true, ['Pedile revancha', 'Esta la das vuelta', 'No pasa nada']);
        } else {
            carita.rest(mine ? 'reto' : 'mira');
            carita.say(! before ? (mine ? '¡Te toca!' : 'A ver qué hace…') : before.status === 'waiting' ? '¡Aceptó!' : before.status === 'finished' ? '¡Revancha!' : game.talk?.(before, state) ?? (mine ? '¡Te toca!' : 'A ver qué hace…'), before?.status !== 'playing',
                mine ? ['Pensalo bien', 'Usá el bocho', 'Sin apuro…', '¿Y? ¿Jugás?'] : ['Está pensando…', 'Yo miro, nomás', 'Se la ve difícil', '¿Se durmió?']);
        }
        if (before && mine && before.turn !== me && navigator.userActivation?.hasBeenActive) navigator.vibrate?.(60);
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

    const canPlay = () => ! sending && state.status === 'playing' && state.turn === state.me;
    board?.addEventListener('click', e => {
        const button = e.target.closest('button'), cell = cells.indexOf(button);
        if (cell < 0 || ! canPlay() || ! game.free(state, cell)) return;
        game.tap(button, state, cells); // se ve enseguida; lo que manda es lo que contesta el servidor
        send('/jugar', { cell });
    });
    game.start?.(canPlay, cell => send('/jugar', { cell }));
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
