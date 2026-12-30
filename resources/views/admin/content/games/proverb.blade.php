<fieldset>
    <legend>Refrán</legend>
    <label class="field"><span>Dicho en difícil</span><input name="payload[phrase]" value="{{ $p['phrase'] ?? '' }}" placeholder="{{ $example['phrase'] ?? '' }}">@include('admin.content.err', ['k' => 'phrase'])</label>
    <label class="field"><span>El refrán</span><input name="payload[answer]" value="{{ $p['answer'] ?? '' }}" placeholder="{{ $example['answer'] ?? '' }}">@include('admin.content.err', ['k' => 'answer'])</label>
    <label class="field"><span>Otras versiones (una por línea)</span>
        <textarea name="payload[aliases]" rows="2">{{ implode("\n", (array) ($p['aliases'] ?? [])) }}</textarea>
    </label>
    <p class="muted">No hace falta que lo escriban exacto: vale con la mitad de las palabras importantes.</p>
</fieldset>
<fieldset>
    <legend>2 pistas</legend>
    @include('admin.content.err', ['k' => 'hints'])
    @for ($i = 0; $i < 2; $i++)
        <label class="field"><span>Pista {{ $i + 1 }}</span><input name="payload[hints][{{ $i }}]" value="{{ $p['hints'][$i] ?? '' }}" placeholder="{{ $example['hints'][$i] ?? '' }}"></label>
    @endfor
</fieldset>
