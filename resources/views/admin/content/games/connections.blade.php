@include('admin.content.err', ['k' => 'groups'])
@include('admin.content.err', ['k' => 'levels'])
@include('admin.content.err', ['k' => 'words'])
<p class="muted" style="margin-top:0">4 grupos de 4 palabras, cada uno con un nivel distinto. Tiene que haber <b>al menos 2 trampas</b>: palabras que parezcan de otro grupo.</p>
@for ($g = 0; $g < 4; $g++)
    <fieldset>
        <legend>Grupo {{ $g + 1 }}</legend>
        <div class="cols">
            <label class="field"><span>Nombre del grupo</span><input name="payload[groups][{{ $g }}][name]" value="{{ $p['groups'][$g]['name'] ?? '' }}">@include('admin.content.err', ['k' => "groups.$g.name"])</label>
            <label class="field"><span>Nivel</span>
                <select name="payload[groups][{{ $g }}][level]">
                    @foreach ([1 => '🟨 Fácil', 2 => '🟩 Medio', 3 => '🟦 Difícil', 4 => '🟪 Muy difícil'] as $v => $l)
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
<label class="field"><span>Las trampas (no las ve el jugador): qué palabras parecen de otro grupo y por qué. Al menos 2.</span>
    <textarea name="payload[trap_note]" rows="3">{{ $p['trap_note'] ?? '' }}</textarea>
    @include('admin.content.err', ['k' => 'trap_note'])
</label>
