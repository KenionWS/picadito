@push('head')
<style>
    .week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 10px; }
    @media (max-width: 1100px) { .week { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); } }
    .week fieldset { border: 0; margin: 0; padding: 0; min-width: 0; display: grid; gap: 6px; }
    .week legend { font-weight: 700; padding: 0; margin-bottom: 4px; }
    .week label span { display: block; font-size: 12px; color: var(--gris); }
    .week select { width: 100%; padding: 8px 6px; }
    .month-head { display: flex; align-items: center; gap: 10px; margin: 26px 0 6px; }
    .month-head h2 { margin: 0; min-width: 230px; text-align: center; }
    .legend { display: flex; gap: 14px; flex-wrap: wrap; margin: 0 0 10px; }
    .dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; vertical-align: -1px; margin-right: 3px; }
    .dot.published, .slot.src-published { --tone: var(--bocho-acierto); }
    .dot.assigned, .slot.src-assigned { --tone: var(--bocho-casi); }
    .dot.auto, .slot.src-auto { --tone: #b8c3dd; }
    .dot.problem, .slot.src-problem { --tone: var(--rojo); }
    .dot { background: var(--tone); }
    .month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .dow { font-size: 13px; font-weight: 700; color: var(--gris); padding: 0 4px; }
    .cell { background: #fff; border-radius: 16px; padding: 10px; display: flex; flex-direction: column; gap: 8px; font-size: 13px; line-height: 1.35; min-width: 0; scroll-margin: 80px; }
    .cell.past { background: #fbf8f2; }
    .cell.today { outline: 2px solid var(--bocho-azul); }
    .cell:target { outline: 3px solid var(--bocho-ambar); }
    .slot { display: flex; flex-direction: column; gap: 4px; min-width: 0; overflow-wrap: anywhere; }
    .slot.extra { margin: auto -10px -10px; padding: 8px 10px 10px; background: #EAF5FB; border-radius: 0 0 16px 16px; }
    .slot-head { display: flex; align-items: center; gap: 4px; font-size: 12px; color: var(--gris); }
    .slot-head::after { content: ""; margin-left: auto; width: 10px; height: 10px; border-radius: 3px; background: var(--tone, transparent); }
    .ch { width: 15px; height: 15px; flex: none; vertical-align: -3px; }
    .week .ch, p .ch { margin-right: 2px; }
    .slot img { width: 100%; height: 48px; object-fit: cover; border-radius: 8px; }
    .slot .muted, .slot .field-error { font-size: 12px; margin: 0; }
    .cell-top { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
    .num { font-weight: 700; font-size: 15px; margin-right: auto; }
    .dow-inline { display: none; }
    .game { font: inherit; font-weight: 700; color: inherit; text-align: left; text-decoration: none; }
    .slot.extra .game { font-weight: 500; }
    button.game { background: none; border: 0; border-radius: 8px; padding: 3px 5px; margin: -3px -5px; cursor: pointer; }
    button.game::after { content: "\00a0\270E\FE0E"; color: var(--bocho-azul); }
    button.game:hover { background: #eef2ff; }
    a.game:hover { text-decoration: underline; }
    .content { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-decoration: none; }
    .content:hover { text-decoration: underline; }
    .meta { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .lvl { font-size: 11px; font-weight: 700; border-radius: 99px; padding: 1px 7px; }
    .lvl-1 { background: #dcf1e6; color: #1d6b47; }
    .lvl-2 { background: #fff1c2; color: #7a5800; }
    .lvl-3 { background: #fbdcdc; color: #a12b2b; }
    .warn { color: #8a4b00; font-size: 12px; }
    .note { font-style: italic; }
    @media (max-width: 900px) {
        .month { grid-template-columns: 1fr; }
        .dow { display: none; }
        .dow-inline { display: inline; }
    }

    /* Ventanas para elegir: tarjetas en lugar de listas desplegables */
    .picker { max-width: 860px; padding: 0; overflow: hidden; }
    .picker form { display: flex; flex-direction: column; max-height: min(88vh, 860px); max-height: min(88dvh, 860px); }
    .picker h2 { margin: 0; padding: 20px 22px 14px; }
    .picker h2 .ch { width: 22px; height: 22px; vertical-align: -4px; }
    .picker .scroll { overflow-y: auto; padding: 2px 22px 14px; }
    .picker .dialog-buttons { padding: 14px 22px; border-top: 1px solid var(--borde); }
    .picker fieldset { border: 0; margin: 0 0 20px; padding: 0; min-width: 0; }
    .picker legend { font-weight: 700; padding: 0; margin-bottom: 8px; }
    .picker [type=search] { width: 100%; margin-bottom: 8px; }
    .boxes { display: grid; grid-template-columns: repeat(auto-fill, minmax(185px, 1fr)); gap: 10px; }
    .boxes.items { grid-template-columns: repeat(auto-fill, minmax(235px, 1fr)); max-height: 300px; overflow-y: auto; padding: 2px; }
    .box { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 3px; padding: 12px; border: 2px solid var(--borde); border-radius: 16px; cursor: pointer; font-size: 14px; line-height: 1.35; overflow-wrap: anywhere; }
    .box:hover { border-color: #b8c3dd; }
    .box:has(:checked) { border-color: var(--bocho-azul); background: #eef2ff; }
    .box:has(:checked)::after { content: "✓"; position: absolute; top: 8px; right: 8px; width: 22px; height: 22px; border-radius: 50%; background: var(--bocho-azul); color: #fff; font-size: 13px; font-weight: 700; line-height: 22px; text-align: center; }
    .box:has(:focus-visible) { outline: 2px solid var(--bocho-azul); outline-offset: 2px; }
    .box:has(:disabled) { background: #f6f3ec; color: var(--gris); cursor: not-allowed; }
    .boxes.items .box > b { padding-right: 22px; }
    .box input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .box .emoji { font-size: 30px; line-height: 1.1; }
    .box .what { font-size: 13px; color: var(--gris); }
    .box small { margin-top: auto; padding-top: 4px; font-size: 12px; color: var(--gris); }
    .box em { font-style: normal; font-weight: 700; color: var(--rojo); }
    .box img { width: 100%; height: 110px; object-fit: cover; border-radius: 10px; }
    .box.auto { border-style: dashed; }
    #content-preview { margin-top: 10px; }
    @media (max-width: 560px) {
        .picker h2 { padding: 16px 16px 10px; } .picker .scroll { padding: 2px 16px 12px; } .picker .dialog-buttons { padding: 12px 16px; }
        .boxes, .boxes.items { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .box { padding: 10px; }
    }
</style>
@endpush
