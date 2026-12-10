@include('admin.content.err', ['k' => 'groups'])
@include('admin.content.err', ['k' => 'levels'])
@include('admin.content.err', ['k' => 'words'])
@for ($g = 0; $g < 3; $g++)
    <fieldset>
        <legend>Grupo {{ $g + 1 }}</legend>
        <div class="cols">
            <label class="field"><span>Nombre del grupo</span><input name="payload[groups][{{ $g }}][name]" value="{{ $p['groups'][$g]['name'] ?? '' }}">@include('admin.content.err', ['k' => "groups.$g.name"])</label>
            <label class="field"><span>Nivel</span>
                <select name="payload[groups][{{ $g }}][level]">
                    @foreach ([1 => '🟨 Fácil', 2 => '🟩 Medio', 3 => '🟪 Difícil'] as $v => $l)
                        <option value="{{ $v }}" @selected((int) ($p['groups'][$g]['level'] ?? $g + 1) === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="cols">
            @for ($w = 0; $w < 4; $w++)
                <label class="field"><span>Palabra {{ $w + 1 }}</span><input name="payload[groups][{{ $g }}][words][{{ $w }}]" value="{{ $p['groups'][$g]['words'][$w] ?? '' }}" maxlength="14"></label>
            @endfor
        </div>
        @include('admin.content.err', ['k' => "groups.$g.words"])
    </fieldset>
@endfor
<label class="field"><span>La trampa (no la ve el jugador): qué palabra parece de otro grupo y por qué</span>
    <textarea name="payload[trap_note]" rows="2">{{ $p['trap_note'] ?? '' }}</textarea>
</label>
