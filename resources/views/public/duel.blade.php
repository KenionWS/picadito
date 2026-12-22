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
    /* De qué color es cada uno: su ficha al lado del nombre, siempre, y la carita grande con el tuyo */
    .score .who::before { content: ""; display: block; width: 38px; height: 38px; margin: 0 auto 5px; border-radius: 50%;
        background: radial-gradient(circle at 34% 45%, var(--bocho-noche) 0 7%, #fff 8% 14%, transparent 15%), radial-gradient(circle at 70% 45%, var(--bocho-noche) 0 7%, #fff 8% 14%, transparent 15%), var(--c); }
    .orange .face circle[fill="#2F5BFF"], .orange .face .lid { fill: #FFB547; }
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
    .ends a, .ends button { padding: 14px 8px; font-size: 18px; }
    .ends [hidden] { display: none; }
    .ends .second { background: #263B6B; color: #fff; box-shadow: 0 5px 0 #0A1328; }
    @media (max-height: 700px) { .duel .stage { margin-top: 32px; } .board { width: 36vh; gap: 8px; }
        .score .who::before { display: inline-block; width: 20px; height: 20px; margin: 0 6px 0 0; vertical-align: -4px; } }
    .buzz { margin: 12px 0 0; }
    .buzz button { min-height: 44px; padding: 0 20px; border: 2px solid #5D77B8; border-radius: 22px; background: #1B2B50; color: #fff; font: 700 15px "DM Sans", system-ui, sans-serif; cursor: pointer; touch-action: manipulation; }
    .buzz button:active { background: #263B6B; }
    .buzz button:focus-visible { outline: 3px solid #fff; outline-offset: 2px; }
    .buzz button:disabled { opacity: .55; cursor: default; }
    .buzz.off { visibility: hidden; } /* guarda el lugar: así la página no salta en cada turno */
    .shaking { animation: shake .1s linear 8; }
    @keyframes shake { 0%, 100% { transform: none; } 20% { transform: translate(-9px, 5px) rotate(-.7deg); } 40% { transform: translate(8px, -6px) rotate(.6deg); } 60% { transform: translate(-7px, -5px) rotate(.5deg); } 80% { transform: translate(9px, 6px) rotate(-.6deg); } }
    .link { display: inline-block; margin-top: 14px; padding: 8px 4px; background: none; border: 0; color: #fff; font: 500 15px "DM Sans", system-ui, sans-serif; text-decoration: underline; cursor: pointer; }
</style>
@endpush

@section('content')
<div class="hero duel">
    @include('public.face', ['rest' => 'mira', 'lines' => [$duel->status === 'waiting' ? '¿Vendrá?' : '¡A jugar!', 'Yo miro, nomás', '¿Se arrugó?']])

    <div data-waiting>
        <h1>Mandale el duelo a tu rival</h1>
        <p class="today">Cuando acepte, el tablero aparece solo en esta página. Es al mejor de 3.</p>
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
        <p class="buzz off"><button type="button" data-buzz>📳 Mandar un zumbido</button></p>
    </div>

    @if ($telegramUrl)
        <p class="hint" data-telegram>¿Vas a salir de esta página? <a href="{{ $telegramUrl }}">Seguilo en Telegram</a> y te avisa cuando te toque.</p>
    @endif
    <p class="hint" data-tomorrow hidden>La revancha es en este mismo link. Mientras, Bocho tiene un juego distinto cada día.</p>
</div>

<div class="go" data-waiting><a href="{{ $inviteUrl }}" target="_blank" rel="noopener">Mandar por WhatsApp<small>Elegís a quién</small></a></div>
<div class="go" data-finished hidden>
    <div class="ends"><button type="button" data-rematch>Revancha</button><a data-tomorrow href="{{ $dailyUrl }}">Juego del día</a><a class="second" data-share target="_blank" rel="noopener">Contarlo</a></div>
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
        show('[data-telegram]', ! state.over);
        show('[data-tomorrow]', state.rematch === 'tomorrow');
        show('[data-rematch]', state.rematch !== 'tomorrow');
        $('[data-rematch]').textContent = state.rematch === 'next' ? 'Siguiente' : 'Revancha';
        if (status === 'waiting') return;
        $('.duel').classList.toggle('orange', me === 1);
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
        drawBuzz(status === 'playing' && ! mine);
        // Un zumbido solo no es una jugada: la carita no la comenta.
        const buzzed = state.buzz && state.buzz.at !== before?.buzz?.at;
        if (before?.v !== state.v && ! (buzzed && before && state.v - before.v === 1)) react(before, mine);
        if (buzzed && before) state.buzz.from === me ? carita.say('Bzzz… enviado', true, ['A ver si se despierta', 'Paciencia…']) : buzz();
        else if (buzzed && state.buzz.wait > 0 && state.buzz.from !== me) setTimeout(buzz, 900); // abrió la página por el zumbido
    }

    // El botón espera unos segundos entre uno y otro, y alcanza para tres por turno.
    let ready;
    function drawBuzz(can) {
        const button = $('[data-buzz]'), last = state.buzz?.from === state.me ? state.buzz : null;
        clearTimeout(ready);
        $('.buzz').classList.toggle('off', ! can);
        button.disabled = ! can || !! last && (last.wait > 0 || last.left < 1);
        button.textContent = ! last ? '📳 Mandar un zumbido' : last.left < 1 ? 'Ya le mandaste ' + last.n + ' zumbidos' : last.wait > 0 ? '📳 Zumbido enviado' : '📳 Mandar otro zumbido';
        if (last && last.wait > 0) ready = setTimeout(() => { last.wait = 0; drawBuzz(can); }, last.wait * 1000);
    }

    // Llegó uno: tiembla, vibra y suena, como en el MSN. Con la página tapada, tiembla al volver.
    let missed = false, audio;
    function buzz() {
        const table = $('.duel'), active = navigator.userActivation?.hasBeenActive;
        missed = document.hidden;
        document.title = '📳 ¡Zumbido! · Bocho';
        table.classList.remove('shaking');
        void table.offsetWidth;
        table.classList.add('shaking');
        carita.say('¡Bzzz! ¡Te toca!', true, ['¿Estás ahí?', 'Te están esperando', 'Dale, jugá']);
        if (! active) return; // sin haber tocado la página, el navegador no deja vibrar ni sonar
        navigator.vibrate?.([90, 40, 90, 40, 90, 40, 220]);
        try {
            audio ??= new AudioContext();
            audio.resume();
            const tone = audio.createOscillator(), volume = audio.createGain(), now = audio.currentTime;
            tone.type = 'sawtooth';
            tone.frequency.value = 95;
            for (let i = 0; i < 9; i++) volume.gain.setValueAtTime(i % 2 ? 0 : .12, now + i * .08);
            tone.connect(volume).connect(audio.destination);
            tone.start(now);
            tone.stop(now + .72);
        } catch {} // sin sonido, igual tiembla
    }

    function react(before, mine) {
        const { me, status, winner } = state, played = game.last(state, mine);
        if (played != null) carita.lookAt(cells[played]);
        if (status === 'finished') {
            carita.rest(winner === null ? 'mira' : winner === me ? 'feliz' : 'plano');
            const streak = state.result.streak;
            const [mine, theirs] = [state.wins[me], state.wins[1 - me]];
            if (state.over && ! streak) carita.say(mine > theirs ? '¡Te llevaste el duelo!' : mine < theirs ? 'Se lo llevó…' : 'Quedaron iguales', true, ['Mañana hay revancha', 'Qué partidazo']);
            else if (winner === null) carita.say('Empate', true, ['¿Desempatan?']);
            else if (winner === me) carita.say(streak ? '¡Lo tenés de hijo!' : '¡Ganaste!', true, [state.over ? 'Mañana, otra' : '¿Otra?', 'Contalo, dale', 'Qué bocho, eh']);
            else carita.say(streak ? 'Uh… otra vez' : 'Uy…', true, state.over ? ['Mañana hay revancha', 'No pasa nada'] : ['Todavía hay partido', 'Esta la das vuelta', 'No pasa nada']);
        } else {
            carita.rest(mine ? 'reto' : 'mira');
            carita.say(! before ? (mine ? '¡Te toca!' : 'A ver qué hace…') : before.status === 'waiting' ? '¡Aceptó!' : before.status === 'finished' ? (before.over ? '¡Revancha!' : '¡Va la siguiente!') : game.talk?.(before, state) ?? (mine ? '¡Te toca!' : 'A ver qué hace…'), before?.status !== 'playing',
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

    // Pregunta si jugó el otro: seguido al principio y cada vez menos. Con la página tapada, solo los primeros 10 minutos.
    async function ask() {
        clearTimeout(timer);
        if (document.hidden && Date.now() - since > 600000) return;
        if (! sending) {
            try {
                // Con el duelo terminado, pregunta igual: al otro día aparece la revancha.
                const response = await fetch(url + '/estado?v=' + (state.rematch === 'tomorrow' ? 0 : state.v), { headers: { Accept: 'application/json' } });
                if (response.status === 200) update(await response.json());
            } catch {} // sin conexión: prueba en la próxima
        }
        wait();
    }
    function wait() {
        clearTimeout(timer);
        const quiet = Date.now() - since;
        timer = setTimeout(ask, document.hidden ? 10000 : quiet < 60000 ? 1500 : quiet < 300000 ? 4000 : 15000);
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return wait();
        since = Date.now();
        if (missed) buzz();
        ask();
    });

    const canPlay = () => ! sending && state.status === 'playing' && state.turn === state.me;
    board?.addEventListener('click', e => {
        const button = e.target.closest('button'), cell = cells.indexOf(button);
        if (cell < 0 || ! canPlay() || ! game.free(state, cell)) return;
        game.tap(button, state, cells); // se ve enseguida; lo que manda es lo que contesta el servidor
        send('/jugar', { cell });
    });
    game.start?.(canPlay, cell => send('/jugar', { cell }));
    $('[data-buzz]').addEventListener('click', e => { e.target.disabled = true; send('/zumbido'); });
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
