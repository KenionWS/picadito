{{-- Lo propio del Código secreto en la página del duelo. La mesa está en duel-codigo-secreto-mesa. --}}
@push('head')
<style>
    .duel .stage { width: min(20vw, 10vh, 96px); }
    .pad { max-width: 350px; margin: 8px auto 0; }
    .slots { display: flex; justify-content: center; gap: 8px; }
    .slots span { display: grid; place-content: center; width: 46px; height: 52px; border: 2px solid #5D77B8; border-radius: 12px; background: #1B2B50; font-size: 28px; font-weight: 700; }
    .slots span.next { border-color: #fff; }
    .keys { display: grid; grid-template-columns: repeat(10, 1fr); gap: 7px; margin-top: 12px; }
    .keys button { grid-column: span 2; height: 48px; padding: 0; border: 0; border-radius: 12px; background: #2C4275; color: #fff; font: 700 20px "DM Sans", system-ui, sans-serif; cursor: pointer; touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
    .keys button:active { background: #3A5493; }
    .keys button:focus-visible { outline: 3px solid #fff; outline-offset: 2px; }
    .keys .wide { grid-column: span 5; font-size: 17px; }
    .keys .send { background: #FFB547; color: #14213D; }
    .keys button:disabled { opacity: .4; cursor: default; }
    .tries { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; max-width: 400px; margin: 18px auto 0; }
    .tries h2 { margin: 0; font-size: 15px; line-height: 1.25; overflow-wrap: anywhere; }
    .tries p { min-height: 20px; margin: 2px 0 8px; font-size: 14px; color: #C3CEE8; }
    .tries p b { color: #fff; letter-spacing: .12em; }
    .tries ol { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
    .tries li { display: flex; justify-content: center; gap: 4px; }
    .tries li span { display: grid; place-content: center; width: 32px; height: 32px; border-radius: 8px; background: #0E1730; color: #A9B7DA; font-size: 17px; font-weight: 700; }
    .tries li .g { background: #4ADE9B; color: #14213D; }
    .tries li .y { background: #FFE066; color: #14213D; border-radius: 50%; }
    .legend { margin-top: 14px; }
</style>
@endpush

@push('scripts')
<script>
window.juego = (() => {
    const $ = s => document.querySelector(s), pad = $('.pad'), slots = [...pad.querySelectorAll('.slots span')], columns = [...document.querySelectorAll('.tries section')];
    const KIND = { '🟢': ['g', 'en su lugar'], '🟡': ['y', 'en otro lugar'], '⚫': ['n', 'no está'] };
    let draft = '', tried = [], mine = false;

    function slotsDraw() {
        slots.forEach((slot, i) => { slot.textContent = draft[i] ?? ''; slot.className = i === draft.length ? 'next' : ''; });
        $('.slots').setAttribute('aria-label', draft ? 'Marcaste ' + [...draft].join(' ') : 'Todavía no marcaste nada');
        $('[data-key=erase]').disabled = ! draft;
        $('[data-key=send]').disabled = draft.length < 4 || tried.includes(draft);
        $('[data-key=send]').textContent = tried.includes(draft) ? 'Ya lo probaste' : 'Listo';
    }

    function list(ol, tries) {
        ol.replaceChildren(...tries.map(([guess, marks]) => {
            const li = document.createElement('li'), kinds = [...marks].map(m => KIND[m]);
            [...guess].forEach((digit, i) => {
                const span = document.createElement('span');
                span.className = kinds[i][0];
                span.textContent = digit;
                span.setAttribute('role', 'img');
                span.setAttribute('aria-label', digit + ' ' + kinds[i][1]);
                li.append(span);
            });
            return li;
        }).reverse()); // el último, arriba
    }

    return {
        size: 1,
        free: () => false,
        score: s => s.wins,
        note: () => '',
        last: () => null,
        turn: s => s.hiding ? 'Elegí tu número secreto: 4 cifras, se pueden repetir.' : s.chance ? '¡Ya descubrió el tuyo! Tenés un intento para empatar.' : 'Te toca: ¿cuál es el número de ' + s.names[1 - s.me] + '?',
        wait: s => s.hiding ? s.names[1 - s.me] + ' está escondiendo su número…' : s.chance ? '¡Lo descubriste! Le queda un intento para empatar…' : null,
        talk(before, s) {
            const now = s.tries[s.me], hits = now.length > before.tries[s.me].length ? [...now.at(-1)[1]].filter(m => m === '🟢').length : 0;
            return s.hiding ? (s.turn === s.me ? 'Shhh… elegí uno' : 'No lo digas') : s.chance ? (s.turn === s.me ? '¡Última chance!' : '¡Lo tenés!') : hits === 3 ? '¡Te falta uno!' : null;
        },
        draw(s, isMine) {
            const rival = 1 - s.me, over = s.status === 'finished';
            if (! isMine) draft = '';
            mine = isMine;
            tried = s.hiding ? [] : s.tries[s.me].map(t => t[0]);
            pad.hidden = ! isMine;
            slotsDraw();
            [s.me, rival].forEach((seat, i) => {
                const [title, note, ol] = columns[i].children, secret = s.secrets[1 - seat];
                title.textContent = seat === s.me ? 'Vos probaste' : s.names[rival] + ' probó';
                note.textContent = seat === s.me ? (over ? 'El suyo: ' : s.tries[seat].length + ' de ' + s.max) : 'Tu número: ';
                if (secret !== null) note.append(Object.assign(document.createElement('b'), { textContent: secret }));
                list(ol, s.tries[seat]);
            });
            $('.tries').hidden = s.hiding && s.secrets[s.me] === null;
            $('.legend').hidden = ! s.tries[0].length && ! s.tries[1].length;
        },
        start(canPlay, play) {
            const press = key => {
                if (! mine || ! canPlay()) return;
                if (key === 'erase') draft = draft.slice(0, -1);
                else if (key !== 'send') draft = (draft + key).slice(0, 4);
                else if (draft.length === 4 && ! tried.includes(draft)) return play(+draft);
                slotsDraw();
            };
            pad.addEventListener('click', e => { const key = e.target.closest('button')?.dataset.key; if (key) press(key); });
            document.addEventListener('keydown', e => {
                if (e.ctrlKey || e.metaKey || e.altKey || ! mine) return;
                const key = /^\d$/.test(e.key) ? e.key : { Backspace: 'erase' }[e.key] ?? (e.key === 'Enter' && draft.length === 4 ? 'send' : null);
                if (key) { e.preventDefault(); press(key); }
            });
        },
    };
})();
</script>
@endpush
