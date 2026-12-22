{{-- Lo propio del Reversi en la página del duelo: las fichas encerradas se dan vuelta. --}}
@push('head')
<style>
    .duel .stage { width: min(22vw, 12vh, 110px); }
    .board { gap: 5px; width: min(88vw, 46vh, 420px); }
    .board button { border-width: 2px; border-radius: 12px; }
    .board button.last { border-color: #fff; }
    .piece { inset: 8%; }
    .piece.flip { animation: flip .45s ease-out; }
    /* Dónde se puede jugar, con tu color */
    .board.mine button.free::after { content: ""; position: absolute; inset: 36%; border-radius: 50%; background: #7F9BFF; }
    .orange .board.mine button.free::after { background: #FFB547; }
    @keyframes flip { from { transform: rotateY(180deg) scale(.7); } 50% { transform: rotateY(90deg) scale(1.1); } }
    @media (max-height: 700px) { .board { width: min(86vw, 45vh); gap: 4px; } }
</style>
@endpush

@push('scripts')
<script>
window.juego = (() => {
    const owner = (s, cell) => s.marks[0].includes(cell) ? 0 : s.marks[1].includes(cell) ? 1 : null;

    const COLORS = ['azul', 'naranja'];

    return {
        size: 6,
        flip: true,
        free: (s, cell) => s.moves.includes(cell),
        score: s => s.marks.map(marks => marks.length),
        note: (s, seat) => s.wins[0] + s.wins[1] ? ' · ' + s.wins[seat] + (s.wins[seat] === 1 ? ' ganada' : ' ganadas') : '',
        last: s => s.last,
        turn: s => s.passed === null ? 'Te toca. Sos ' + COLORS[s.me] + ': encerrá las ' + ['azules', 'naranjas'][1 - s.me] + '.' : s.names[s.passed] + ' no puede jugar. Te toca otra vez: sos ' + COLORS[s.me] + '.',
        wait: s => s.passed === null ? 'Sos ' + COLORS[s.me] + '. Le toca a ' + s.names[1 - s.me] + '…' : 'No tenés dónde jugar: le toca otra vez a ' + s.names[1 - s.me] + '…',
        talk(before, s) {
            if (before.status !== 'playing') return null;
            const won = s.marks[s.me].length - before.marks[s.me].length;
            return won > 4 ? '¡Qué jugada!' : won < -2 ? 'Uh, te dio vuelta ' + -won : null;
        },
        cell(s, cell) {
            const seat = owner(s, cell);
            return {
                piece: seat,
                css: cell === s.last ? 'last' : '',
                label: seat === null ? (s.turn === s.me && s.moves.includes(cell) ? 'podés jugar acá' : 'vacía') : seat === s.me ? 'tu ficha' : 'ficha de ' + s.names[seat],
            };
        },
        tap(button, s) { button.classList.remove('free'); button.innerHTML = '<span class="piece p' + s.me + '"></span>'; },
    };
})();
</script>
@endpush
