<fieldset>
    <legend>Palabra</legend>
    <div class="cols">
        <label class="field"><span>Palabra o frase</span><input name="payload[word]" value="{{ $p['word'] ?? '' }}" placeholder="{{ $example['word'] ?? '' }}">@include('admin.content.err', ['k' => 'word'])</label>
        <label class="field"><span>Categoría</span><input name="payload[category]" value="{{ $p['category'] ?? '' }}" placeholder="{{ $example['category'] ?? '' }}">@include('admin.content.err', ['k' => 'category'])</label>
    </div>
    <label class="field"><span>Pista (opcional, cuesta 10 puntos)</span><input name="payload[hint]" value="{{ $p['hint'] ?? '' }}">@include('admin.content.err', ['k' => 'hint'])</label>
</fieldset>
