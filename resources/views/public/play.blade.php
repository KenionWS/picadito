@if ($telegramOnly)
<div class="ctas">
    <a class="cta" href="{{ $telegramUrl }}">Jugar en Telegram</a>
</div>
<p style="color:var(--gris)">¿Ya jugabas por WhatsApp? <a href="{{ $playUrl }}">Seguí por ahí</a>.</p>
@else
<div class="ctas">
    <a class="cta" href="{{ $playUrl }}">Jugar en WhatsApp</a>
    @if ($telegramUrl)<a class="cta alt" href="{{ $telegramUrl }}">Jugar en Telegram</a>@endif
</div>
@endif
