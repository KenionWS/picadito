@include('admin.content.err', ['k' => 'series'])
@for ($i = 0; $i < 3; $i++)
    @php($s = $p['series'][$i] ?? [])
    <fieldset>
        <legend>Serie {{ $i + 1 }}</legend>
        <div class="cols">
            <label class="field"><span>Serie</span><input name="payload[series][{{ $i }}][sequence]" value="{{ $s['sequence'] ?? '' }}" placeholder="2 · 6 · 12 · 20 · 30 · ?">@include('admin.content.err', ['k' => "series.$i.sequence"])</label>
            <label class="field"><span>Respuesta</span><input name="payload[series][{{ $i }}][answer]" value="{{ $s['answer'] ?? '' }}" placeholder="42">@include('admin.content.err', ['k' => "series.$i.answer"])</label>
        </div>
        <label class="field"><span>Otras formas válidas (una por línea)</span><textarea name="payload[series][{{ $i }}][aliases]" rows="2">{{ implode("\n", (array) ($s['aliases'] ?? [])) }}</textarea></label>
        <label class="field"><span>Pista (se muestra si erra o la pide)</span><input name="payload[series][{{ $i }}][hint]" value="{{ $s['hint'] ?? '' }}" placeholder="Fijate cuánto aumenta cada vez.">@include('admin.content.err', ['k' => "series.$i.hint"])</label>
        <label class="field"><span>Explicación (se muestra al terminar la serie)</span><input name="payload[series][{{ $i }}][explanation]" value="{{ $s['explanation'] ?? '' }}" placeholder="Suma 4, 6, 8, 10 y después 12.">@include('admin.content.err', ['k' => "series.$i.explanation"])</label>
    </fieldset>
@endfor
