<fieldset>
    <legend>Código</legend>
    <label class="field"><span>Código de 4 dígitos, se pueden repetir (vacío = al azar al publicar)</span>
        <input name="payload[secret]" value="{{ $p['secret'] ?? '' }}" maxlength="4" inputmode="numeric" pattern="\d{4}" style="max-width:160px">
        @include('admin.content.err', ['k' => 'secret'])
    </label>
</fieldset>
