@push('head')
<style>
    .week { display: grid; grid-template-columns: repeat(7, minmax(120px, 1fr)); gap: 8px; }
    @media (max-width: 900px) { .week { grid-template-columns: repeat(2, 1fr); } }
    .week label span { display: block; font-weight: 700; font-size: 13px; margin-bottom: 4px; }
    .week select { width: 100%; }
    .month-head { display: flex; align-items: center; gap: 10px; margin: 26px 0 6px; }
    .month-head h2 { margin: 0; min-width: 230px; text-align: center; }
    .legend { display: flex; gap: 14px; flex-wrap: wrap; margin: 0 0 10px; }
    .dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; vertical-align: -1px; margin-right: 3px; }
    .dot.published, .cell.src-published { --tone: var(--bocho-acierto); }
    .dot.assigned, .cell.src-assigned { --tone: var(--bocho-casi); }
    .dot.auto, .cell.src-auto { --tone: #b8c3dd; }
    .dot.problem, .cell.src-problem { --tone: var(--rojo); }
    .dot { background: var(--tone); }
    .month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .dow { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--gris); padding: 0 4px; }
    .cell { background: #fff; border: 1px solid var(--borde); border-left: 4px solid var(--tone, var(--borde)); border-radius: 10px; padding: 8px; min-height: 120px; display: flex; flex-direction: column; gap: 4px; font-size: 13px; min-width: 0; }
    .cell.out { background: transparent; border: 1px dashed var(--borde); }
    .cell.past { background: #fbf8f2; }
    .cell.src-none { --tone: var(--borde); }
    .cell.today { outline: 2px solid var(--bocho-azul); outline-offset: 1px; }
    .cell.src-problem { background: #fff6f6; }
    .cell-top { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
    .num { font-weight: 700; font-size: 15px; margin-right: auto; }
    .dow-inline { display: none; }
    .game { font-weight: 700; }
    .content { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-decoration: none; }
    .content:hover { text-decoration: underline; }
    .meta { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .lvl { font-size: 11px; font-weight: 700; border-radius: 99px; padding: 1px 7px; }
    .lvl-1 { background: #dcf1e6; color: #1d6b47; }
    .lvl-2 { background: #fff1c2; color: #7a5800; }
    .lvl-3 { background: #fbdcdc; color: #a12b2b; }
    .warn { color: #8a4b00; font-size: 12px; }
    .note { font-style: italic; }
    .cell-actions { margin-top: auto; display: flex; gap: 4px; flex-wrap: wrap; }
    .cell-actions form { display: inline; }
    @media (max-width: 900px) {
        .month { grid-template-columns: 1fr; }
        .dow, .cell.out { display: none; }
        .cell { min-height: 0; }
        .dow-inline { display: inline; }
    }
</style>
@endpush
