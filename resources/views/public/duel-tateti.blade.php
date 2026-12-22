{{-- Lo propio del tateti en la página del duelo: cómo se ve cada casilla y qué se dice. --}}
@push('head')
<style>
    /* La ficha que se va cierra los ojos y late */
    .fading .piece { opacity: .45; animation: fade 1.1s ease-in-out infinite alternate; }
    .fading .piece::before, .fading .piece::after { height: 5%; top: 43%; background: #fff; }
    @keyframes fade { to { transform: scale(.82); } }
</style>
@endpush

@push('scripts')
<script>
window.juego = (() => {
    const owner = (s, cell) => s.marks[0].includes(cell) ? 0 : s.marks[1].includes(cell) ? 1 : null;

    return {
        size: 3,
        free: (s, cell) => owner(s, cell) === null,
        score: s => s.wins,
        note: () => '',
        last: (s, mine) => s.marks[mine ? 1 - s.me : s.me].at(-1),
        turn: s => s.fading === null ? 'Te toca: elegí una casilla.' : 'Te toca. Se borra tu ficha que late.',
        cell(s, cell) {
            const seat = owner(s, cell), fading = cell === s.fading;
            return {
                piece: seat,
                css: (fading ? 'fading ' : '') + (s.line.includes(cell) ? 'win' : ''),
                label: (seat === null ? 'vacía' : seat === s.me ? 'tu ficha' : 'ficha de ' + s.names[seat]) + (fading ? ', se borra en esta jugada' : ''),
            };
        },
        tap(button, s, cells) {
            button.innerHTML = '<span class="piece p' + s.me + '"></span>';
            if (s.fading !== null) cells[s.fading].replaceChildren();
        },
    };
})();
</script>
@endpush
