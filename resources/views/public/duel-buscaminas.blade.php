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
    .p2 { --c: #5F6F99; }
    .p2.piece::before, .p2.piece::after { height: 6%; top: 43%; background: #fff; }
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
