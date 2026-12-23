{{-- Estilos de Números: gráficos, rankings y tablas. --}}
@push('head')
<style>
    :root { --serie-vuelven: #2F5BFF; --serie-nuevos: #D98200; }
    .daynav { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .daynav .off { opacity: .4; pointer-events: none; }
    .stat small { display: block; color: var(--gris); font-size: 12px; margin-top: 2px; }
    .card > h2:first-child, .card h2:first-child { margin-top: 0; }
    .funnel { display: grid; gap: 8px; margin-top: 12px; }
    .funnel > div { display: grid; grid-template-columns: 90px 1fr 92px; gap: 10px; align-items: center; font-size: 14px; }
    .track { background: #f4ede3; border-radius: 4px; }
    .num { text-align: right; font-variant-numeric: tabular-nums; }
    .ranking { max-height: 420px; overflow-y: auto; margin-top: 10px; }
    .ranking table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ranking td { padding: 7px 6px; border-top: 1px solid var(--borde); }
    .ranking tr:first-child td { border-top: 0; }
    .ranking td:first-child { width: 44px; color: var(--gris); }
    .ranking a { color: inherit; text-decoration: none; }
    .ranking a:hover { text-decoration: underline; }
    /* Gráficos de columnas */
    .cols { display: flex; align-items: flex-end; height: 150px; border-bottom: 1px solid var(--borde); margin-top: 28px; }
    .cols > * { flex: 1; max-width: 40px; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; position: relative; padding: 0 2px; text-decoration: none; }
    .cols > *:hover, .cols > *:focus-visible { background: #faf6ee; }
    .cols > .on { background: #eef2ff; }
    .cols i { display: block; flex: none; background: var(--serie-vuelven); border-radius: 4px 4px 0 0; }
    .cols i.new { background: var(--serie-nuevos); }
    .cols i.new + i { margin-top: 2px; border-radius: 0; }
    .cols em { font-style: normal; font-size: 12px; color: var(--bocho-noche); text-align: center; }
    .cols [data-tip]:hover::after, .cols [data-tip]:focus-visible::after { content: attr(data-tip); position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%); background: var(--bocho-noche); color: #fff; font-size: 12px; line-height: 1.4; padding: 6px 9px; border-radius: 6px; white-space: pre; z-index: 5; pointer-events: none; }
    .cols [data-tip]:nth-child(-n+3)::after { left: 0 !important; transform: none !important; }
    .cols [data-tip]:nth-last-child(-n+3):nth-child(n+8)::after { left: auto !important; right: 0; transform: none !important; }
    .axis { display: flex; font-size: 11px; color: var(--gris); margin-top: 4px; }
    .axis span { flex: 1; max-width: 40px; width: 0; display: flex; justify-content: center; white-space: nowrap; }
    .legend { display: flex; gap: 16px; font-size: 13px; color: var(--gris); }
    .legend span::before { content: ""; display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; background: var(--serie-vuelven); }
    .legend .new::before { background: var(--serie-nuevos); }
    .scroll-x { overflow-x: auto; }
    table.list tr.on td { background: #eef2ff; }
    table.list td.num, table.list th.num { text-align: right; }
    .rankings { grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); margin-bottom: 16px; }
    @media (min-width: 761px) { .grid.stats { grid-template-columns: repeat(auto-fit, minmax(128px, 1fr)); } }
    .card .stat { padding: 8px 0; }
    @media (max-width: 760px) { .grid.stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
@endpush
