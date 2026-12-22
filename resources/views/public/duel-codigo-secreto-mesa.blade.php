{{-- La mesa del Código secreto: en vez de un tablero, el teclado y los intentos de los dos. --}}
<div class="pad" hidden>
    <div class="slots" role="img"><span></span><span></span><span></span><span></span></div>
    <div class="keys">
        @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 0] as $digit)<button type="button" data-key="{{ $digit }}">{{ $digit }}</button>@endforeach
        <button type="button" class="wide" data-key="erase">Borrar</button><button type="button" class="wide send" data-key="send">Listo</button>
    </div>
</div>
<div class="tries">
    @foreach ([0, 1] as $column)<section><h2></h2><p></p><ol></ol></section>@endforeach
</div>
<p class="hint legend">Verde: está en su lugar. Amarillo redondo: está, pero en otro lugar.</p>
