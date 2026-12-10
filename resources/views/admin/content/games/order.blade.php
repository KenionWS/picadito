<fieldset>
    <legend>Consigna</legend>
    <label class="field"><span>Consigna</span><input name="payload[instruction]" value="{{ $p['instruction'] ?? '' }}" placeholder="{{ $example['instruction'] ?? '' }}">@include('admin.content.err', ['k' => 'instruction'])</label>
    <label class="field"><span>Orden correcto</span>
        <select name="payload[direction]">
            <option value="asc" @selected(($p['direction'] ?? 'asc') === 'asc')>De menor a mayor valor</option>
            <option value="desc" @selected(($p['direction'] ?? '') === 'desc')>De mayor a menor valor</option>
        </select>
    </label>
</fieldset>
<fieldset>
    <legend>5 ítems (en cualquier orden: se ordenan por el valor)</legend>
    @include('admin.content.err', ['k' => 'items'])
    @for ($i = 0; $i < 5; $i++)
        <div class="cols">
            <label class="field"><span>Ítem {{ $i + 1 }}</span><input name="payload[items][{{ $i }}][label]" value="{{ $p['items'][$i]['label'] ?? '' }}">@include('admin.content.err', ['k' => "items.$i.label"])</label>
            <label class="field"><span>Valor para ordenar</span><input name="payload[items][{{ $i }}][value]" value="{{ $p['items'][$i]['value'] ?? '' }}" inputmode="decimal">@include('admin.content.err', ['k' => "items.$i.value"])</label>
            <label class="field"><span>Cómo se muestra (opcional)</span><input name="payload[items][{{ $i }}][value_display]" value="{{ $p['items'][$i]['value_display'] ?? '' }}" placeholder="≈ 83 mil"></label>
        </div>
    @endfor
</fieldset>
