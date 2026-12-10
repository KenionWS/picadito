<fieldset>
    <legend>Respuesta</legend>
    <div class="cols">
        <label class="field"><span>Respuesta</span><input name="payload[answer]" value="{{ $p['answer'] ?? '' }}" placeholder="{{ $example['answer'] ?? '' }}">@include('admin.content.err', ['k' => 'answer'])</label>
        <label class="field"><span>Categoría</span><input name="payload[category]" value="{{ $p['category'] ?? '' }}" placeholder="{{ $example['category'] ?? '' }}">@include('admin.content.err', ['k' => 'category'])</label>
    </div>
    <label class="field"><span>Otras formas válidas (una por línea)</span>
        <textarea name="payload[aliases]" rows="3">{{ implode("\n", (array) ($p['aliases'] ?? [])) }}</textarea>
        @include('admin.content.err', ['k' => 'aliases'])
    </label>
</fieldset>
<fieldset>
    <legend>5 pistas, de la más difícil a la más fácil</legend>
    @include('admin.content.err', ['k' => 'clues'])
    @for ($i = 0; $i < 5; $i++)
        <label class="field"><span>Pista {{ $i + 1 }}</span><input name="payload[clues][{{ $i }}]" value="{{ $p['clues'][$i] ?? '' }}">@include('admin.content.err', ['k' => "clues.$i"])</label>
    @endfor
</fieldset>
