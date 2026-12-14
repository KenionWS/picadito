{{-- Mensajes de WhatsApp del mes contra los gratis de Meta. --}}
@php($n = fn ($v, $d = 0) => number_format($v, $d, ',', '.'))
@php($tone = $usage['extra'] > 0 ? 'var(--rojo)' : ($usage['percent'] >= 80 ? 'var(--bocho-ambar)' : 'var(--bocho-acierto)'))
<div class="card" style="margin-bottom:16px">
    <div class="row" style="justify-content:space-between">
        <b>Mensajes de WhatsApp este mes</b>
        <span class="muted">Vuelve a cero el {{ $usage['resets']->format('d/m') }}</span>
    </div>
    <div style="margin:6px 0"><b style="font-size:26px">{{ $n($usage['total']) }}</b> <span class="muted">de {{ $n($usage['free']) }} gratis</span></div>
    <div style="background:#f4ede3;border-radius:99px;height:10px;overflow:hidden"><div style="height:100%;width:{{ $usage['percent'] }}%;background:{{ $tone }}"></div></div>
    <p class="muted" style="margin:8px 0 0">
        Hoy: {{ $n($usage['today']) }}@if ($usage['per_person']) ({{ $n($usage['per_person'], 1) }} por persona)@endif ·
        @if ($usage['extra'] > 0)
            {{ $n($usage['extra']) }} pasados los gratis, unos US$ {{ $n($usage['cost'], 2) }} (US$ {{ $n($usage['rate'], 3) }} cada uno)
        @else
            quedan {{ $n($usage['left']) }} gratis; después, US$ {{ $n($usage['rate'], 3) }} cada uno
        @endif
        @if ($usage['billed'] > 0) · Meta confirmó {{ $n($usage['billed']) }} cobrados @endif
        @if ($usage['failed'] > 0) · {{ $n($usage['failed']) }} fallaron @endif
        @if ($usage['telegram'] > 0) · aparte, {{ $n($usage['telegram']) }} por Telegram, que no se cobran @endif
    </p>
    @if ($usage['percent'] >= 80)
        <p class="field-error">⚠️ Sin un medio de pago cargado en Meta, pasados los {{ $n($usage['free']) }} el bot deja de contestar hasta el mes que viene.</p>
    @endif
</div>
