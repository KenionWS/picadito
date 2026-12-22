{{-- Los juegos 1 vs 1 para elegir: en la portada y en /duelos. Con $spent, ya usó el de hoy: se ven apagados. --}}
@push('head')
<style>
    .duels { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
    .versus { display: flex; align-items: center; gap: 16px; padding: 18px; border: 2px solid #FFB547; border-radius: 18px; background: #1B2B50; color: #D6DEF2; font-size: 16px; line-height: 1.35; text-decoration: none; }
    .versus .emoji { font-size: 28px; white-space: nowrap; }
    .versus.off { border-color: #35497D; opacity: .6; }
    .versus b { display: block; color: #fff; font-size: 22px; }
</style>
@endpush

<div class="duels">
    @foreach ([
        ['tateti', '🔵🟠', 'Tateti', 'Tres fichas, y la más vieja se borra.'],
        ['buscaminas', '💣', 'Buscaminas', 'Gana quien encuentra más minas.'],
        ['cuatro-en-linea', '🔴', '4 en línea', 'La ficha cae: juntá cuatro seguidas.'],
        ['codigo-secreto', '🔐', 'Código secreto', 'Escondé tu número y descubrí el del otro.'],
        ['reversi', '⚪', 'Reversi', 'Encerrá sus fichas y te las quedás.'],
    ] as [$code, $emoji, $name, $about])
        @if ($spent ?? null)
            <div class="versus off"><span class="emoji">{{ $emoji }}</span><span><b>{{ $name }}</b>{{ $about }}</span></div>
        @else
            <a class="versus" data-soon href="{{ route('duels.create', $code) }}"><span class="emoji">{{ $emoji }}</span><span><b>{{ $name }}</b>{{ $about }}</span></a>
        @endif
    @endforeach
</div>
