{{-- Lo propio del buscaminas en la página del duelo. En s.cells: null tapada, 0 a 8 abierta, -1 y -2 mina de cada uno, -3 mina que quedó. --}}
@push('head')
<style>
    .duel .stage { width: min(22vw, 12vh, 110px); }
    .board { gap: 5px; width: min(90vw, 47vh, 420px); }
    .board button { border-width: 2px; border-radius: 10px; color: #fff; font: 700 clamp(16px, 5vw, 22px)/1 "DM Sans", system-ui, sans-serif; }
    .board button.free { background: #2C4275; border-color: #4A64A3; }
    .board button.open { background: #101A31; border-color: #22335C; }
    .board button.last { border-color: #fff; }
    .board button.tapped { animation: tapped .5s ease-in-out infinite alternate; }
    .n1 { color: #9DB4FF !important; } .n2 { color: #7FE0B0 !important; } .n3 { color: #FFC9BD !important; }

    /* Las minas son caritas con forma de bomba, del color de quien la encontró: tapa, mecha y chispa */
    .board .piece { inset: 24% 14% 4%; aspect-ratio: 1; margin: auto; }
    .board .piece i { position: absolute; inset: -36% -14% 0 -14%; background: url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Cpath d=%22M64 28Q70 8 84 15%22 fill=%22none%22 stroke=%22%23E9E2D2%22 stroke-width=%226%22 stroke-linecap=%22round%22/%3E%3Crect x=%2250%22 y=%2220%22 width=%2224%22 height=%2214%22 rx=%224%22 fill=%22%23C3CEE8%22 transform=%22rotate(28 62 27)%22/%3E%3C/svg%3E") center / 100% 100% no-repeat; }
    .board .piece i::after { content: ""; position: absolute; left: 68%; top: -4%; width: 34%; aspect-ratio: 1; background: url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 40 40%22%3E%3Cpath d=%22M20 0l4 12 11-6-6 11 11 3-11 4 6 11-11-6-4 11-4-11-11 6 6-11-11-4 11-3-6-11 11 6z%22 fill=%22%23FF5A36%22/%3E%3Ccircle cx=%2220%22 cy=%2220%22 r=%227%22 fill=%22%23FFE9A8%22/%3E%3C/svg%3E") center / contain no-repeat; animation: spark .45s steps(2, jump-none) infinite alternate; }
    .piece::before { clip-path: polygon(0 0, 100% 38%, 100% 100%, 0 100%); }
    .piece::after { clip-path: polygon(0 38%, 100% 0, 100% 100%, 0 100%); }
    @keyframes spark { from { transform: scale(.7) rotate(0); } to { transform: scale(1.1) rotate(40deg); } }

    /* La que nadie encontró: apagada y dormida */
    .p2 { --c: #5F6F99; }
    .board .p2 i::after { display: none; }
    .p2.piece::before, .p2.piece::after { height: 6%; top: 43%; background: #fff; clip-path: none; }
    @keyframes tapped { to { transform: scale(.86); } }
    @media (max-height: 700px) { .board { width: min(88vw, 46vh); gap: 4px; } }
</style>
@endpush

@push('scripts')
<script>
window.juego = {
    size: 7,
    free: (s, cell) => s.cells[cell] === null,
    score: s => s.found,
    note: (s, seat) => s.wins[0] + s.wins[1] ? ' · ' + s.wins[seat] + (s.wins[seat] === 1 ? ' ganada' : ' ganadas') : '',
    last: s => s.last,
    turn: () => 'Te toca: buscá una mina.',
    talk(before, s) {
        if (before.status !== 'playing' || before.turn !== s.turn) return null;
        return s.turn === s.me ? ['¡Mina! Seguís', '¡Otra! Seguís'][+(s.found[s.me] > 1)] : 'Uy, encontró una';
    },
    cell(s, cell) {
        const value = s.cells[cell], last = cell === s.last ? ' last' : '';
        if (value === null) return { label: 'tapada' };
        if (value < 0) return { piece: -value - 1, css: 'open' + last, label: value === -3 ? 'mina que nadie encontró' : -value - 1 === s.me ? 'mina tuya' : 'mina de ' + s.names[-value - 1] };
        return { text: value || '', css: 'open n' + value + last, label: value ? value + ' alrededor' : 'sin minas alrededor' };
    },
    tap: button => button.classList.add('tapped'),
};
</script>
@endpush
