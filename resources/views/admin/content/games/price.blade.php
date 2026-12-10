@include('admin.content.err', ['k' => 'products'])
@for ($i = 0; $i < 3; $i++)
    <fieldset>
        <legend>Producto {{ $i + 1 }}</legend>
        <div class="cols">
            <label class="field"><span>Nombre</span><input name="payload[products][{{ $i }}][name]" value="{{ $p['products'][$i]['name'] ?? '' }}" placeholder="Kilo de asado de tira">@include('admin.content.err', ['k' => "products.$i.name"])</label>
            <label class="field"><span>Detalle</span><input name="payload[products][{{ $i }}][detail]" value="{{ $p['products'][$i]['detail'] ?? '' }}" placeholder="Carnicería de barrio en CABA"></label>
        </div>
        <div class="cols">
            <label class="field"><span>Precio (ARS)</span><input name="payload[products][{{ $i }}][price_ars]" value="{{ $p['products'][$i]['price_ars'] ?? '' }}" inputmode="decimal">@include('admin.content.err', ['k' => "products.$i.price_ars"])</label>
            <label class="field"><span>Fuente</span><input name="payload[products][{{ $i }}][source]" value="{{ $p['products'][$i]['source'] ?? '' }}">@include('admin.content.err', ['k' => "products.$i.source"])</label>
            <label class="field"><span>Fecha del precio</span><input type="date" name="payload[products][{{ $i }}][source_date]" value="{{ $p['products'][$i]['source_date'] ?? '' }}">@include('admin.content.err', ['k' => "products.$i.source_date"])</label>
        </div>
        <label class="field"><span>Foto (link https, opcional)</span><input name="payload[products][{{ $i }}][image_url]" value="{{ $p['products'][$i]['image_url'] ?? '' }}" placeholder="https://…">@include('admin.content.err', ['k' => "products.$i.image_url"])</label>
    </fieldset>
@endfor
