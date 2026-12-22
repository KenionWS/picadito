{{-- Lo propio del 4 en línea en la página del duelo: las fichas caen por la columna. --}}
@push('head')
<style>
    .duel .stage { width: min(22vw, 12vh, 110px); }
    .board { gap: 0; padding: 6px; width: min(88vw, 52vh, 440px); border-radius: 18px; background: #2C4275; overflow: hidden; }
    .board button, .board.mine button.free { border: 0; border-radius: 0; background: none; }
    .board button::before { content: ""; position: absolute; inset: 8%; border-radius: 50%; background: #101A31; }
    .board.mine button.free:active { background: rgba(255, 255, 255, .12); }
    .board button.win { z-index: 1; }
    .piece { inset: 8%; animation: drop calc(.16s + var(--row) * .06s) cubic-bezier(.5, 0, .9, .6); }
    .last .piece, .win .piece { box-shadow: 0 0 0 3px #fff; }
    @media (hover: hover) { .board.mine button.free:hover::before { background: #1D2D55; } }
    @keyframes drop { from { transform: translateY(calc((var(--row) + 1) * -120%)); } }
    @media (max-height: 700px) { .board { width: min(88vw, 48vh); gap: 0; } }
</style>
@endpush

@push('scripts')
<script>
window.juego = (() => {
    const owner = (s, cell) => s.marks[0].includes(cell) ? 0 : s.marks[1].includes(cell) ? 1 : null;
    document.querySelectorAll('.board button').forEach((button, cell) => button.style.setProperty('--row', Math.floor(cell / 7)));

    return {
        size: 7,
        free: (s, cell) => owner(s, cell % 7) === null, // vale toda la columna, mientras no esté llena
        score: s => s.wins,
        note: () => '',
        last: s => s.last,
        turn: () => 'Te toca: elegí una columna.',
        cell(s, cell) {
            const seat = owner(s, cell);
            return {
                piece: seat,
                css: s.line.includes(cell) ? 'win' : cell === s.last ? 'last' : '',
                label: seat === null ? 'vacía' : seat === s.me ? 'tu ficha' : 'ficha de ' + s.names[seat],
            };
        },
        tap(button, s, cells) {
            let cell = 35 + cells.indexOf(button) % 7;
            while (owner(s, cell) !== null) cell -= 7;
            cells[cell].innerHTML = '<span class="piece p' + s.me + '"></span>';
        },
    };
})();
</script>
@endpush
