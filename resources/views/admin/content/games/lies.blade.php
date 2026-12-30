@include('admin.content.err', ['k' => 'rounds'])
@for ($i = 0; $i < 3; $i++)
    @php($r = $p['rounds'][$i] ?? [])
    <fieldset>
        <legend>Ronda {{ $i + 1 }}</legend>
        @include('admin.content.err', ['k' => "rounds.$i.facts"])
        @for ($n = 0; $n < 3; $n++)
            <label class="field"><span>Dato {{ $n + 1 }}</span><input name="payload[rounds][{{ $i }}][facts][{{ $n }}]" value="{{ $r['facts'][$n] ?? '' }}" placeholder="{{ $example['rounds'][$i]['facts'][$n] ?? '' }}"></label>
        @endfor
        <label class="field"><span>¿Cuál es el verso?</span>
            <select name="payload[rounds][{{ $i }}][lie]">
                <option value="">Elegí…</option>
                @for ($n = 1; $n <= 3; $n++)<option value="{{ $n }}" @selected((string) ($r['lie'] ?? '') === (string) $n)>Dato {{ $n }}</option>@endfor
            </select>
            @include('admin.content.err', ['k' => "rounds.$i.lie"])
        </label>
        <label class="field"><span>Explicación (se muestra al terminar)</span><input name="payload[rounds][{{ $i }}][explanation]" value="{{ $r['explanation'] ?? '' }}" placeholder="{{ $example['rounds'][$i]['explanation'] ?? '' }}">@include('admin.content.err', ['k' => "rounds.$i.explanation"])</label>
    </fieldset>
@endfor
