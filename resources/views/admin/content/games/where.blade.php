<fieldset>
    <legend>País secreto</legend>
    <label class="field"><span>País</span>
        <select name="payload[country]">
            <option value="">Elegí…</option>
            @foreach (\App\Games\Countries::names() as $country)<option @selected(($p['country'] ?? '') === $country)>{{ $country }}</option>@endforeach
        </select>
        @include('admin.content.err', ['k' => 'country'])
    </label>
    <label class="field"><span>Pista (se muestra si la piden)</span><input name="payload[hint]" value="{{ $p['hint'] ?? '' }}" placeholder="{{ $example['hint'] ?? '' }}">@include('admin.content.err', ['k' => 'hint'])</label>
</fieldset>
