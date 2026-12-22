{{-- Los juegos 1 vs 1 para elegir: en la portada y en /duelos --}}
@push('head')
<style>
    .duels { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
    .versus { display: flex; align-items: center; gap: 16px; padding: 18px; border: 2px solid #FFB547; border-radius: 18px; background: #1B2B50; color: #D6DEF2; font-size: 16px; line-height: 1.35; text-decoration: none; }
    .versus .emoji { font-size: 28px; white-space: nowrap; }
    .versus b { display: block; color: #fff; font-size: 22px; }
</style>
@endpush

<div class="duels">
    <a class="versus" data-soon href="{{ route('duels.create', 'tateti') }}"><span class="emoji">🔵🟠</span><span><b>Tateti</b>Tres fichas, y la más vieja se borra.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'buscaminas') }}"><span class="emoji">💣</span><span><b>Buscaminas</b>Gana quien encuentra más minas.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'cuatro-en-linea') }}"><span class="emoji">🔴</span><span><b>4 en línea</b>La ficha cae: juntá cuatro seguidas.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'codigo-secreto') }}"><span class="emoji">🔐</span><span><b>Código secreto</b>Escondé tu número y descubrí el del otro.</span></a>
    <a class="versus" data-soon href="{{ route('duels.create', 'reversi') }}"><span class="emoji">⚪</span><span><b>Reversi</b>Encerrá sus fichas y te las quedás.</span></a>
</div>
