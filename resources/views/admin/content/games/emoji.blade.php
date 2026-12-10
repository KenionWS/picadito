<fieldset>
    <legend>Emojis y respuesta</legend>
    <label class="field"><span>Emojis</span><input name="payload[emojis]" value="{{ $p['emojis'] ?? '' }}" placeholder="{{ $example['emojis'] ?? '' }}" style="font-size:22px">@include('admin.content.err', ['k' => 'emojis'])</label>
    <div class="cols">
        <label class="field"><span>Título</span><input name="payload[answer]" value="{{ $p['answer'] ?? '' }}" placeholder="{{ $example['answer'] ?? '' }}">@include('admin.content.err', ['k' => 'answer'])</label>
        <label class="field"><span>Categoría</span><input name="payload[category]" value="{{ $p['category'] ?? '' }}" placeholder="Película, canción…">@include('admin.content.err', ['k' => 'category'])</label>
    </div>
    <label class="field"><span>Otras formas válidas (una por línea)</span>
        <textarea name="payload[aliases]" rows="3">{{ implode("\n", (array) ($p['aliases'] ?? [])) }}</textarea>
    </label>
</fieldset>
<fieldset>
    <legend>2 pistas</legend>
    @include('admin.content.err', ['k' => 'hints'])
    @for ($i = 0; $i < 2; $i++)
        <label class="field"><span>Pista {{ $i + 1 }}</span><input name="payload[hints][{{ $i }}]" value="{{ $p['hints'][$i] ?? '' }}"></label>
    @endfor
</fieldset>
