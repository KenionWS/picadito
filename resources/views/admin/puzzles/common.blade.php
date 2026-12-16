@extends('admin.layout')

@section('title', $name)

@push('head')
<style>
    .three { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 8px; }
</style>
@endpush

@section('content')
    <h1>{{ $name }}</h1>
    <p class="muted" style="margin-top:0">
        Son {{ \App\Telegram\CommonWord::ROUNDS }} rondas para un día, de la más fácil a la más difícil. La respuesta tiene que ir con las tres palabras: dulce, café y dientes → leche.
        La pista se arma sola, con la primera letra y la cantidad de letras.
    </p>
    @error('answer')<p class="field-error">{{ $message }}</p>@enderror
    @error('rounds')<p class="field-error">{{ $message }}</p>@enderror
    <form method="POST" action="{{ $action }}">
        @csrf
        @if ($puzzle->exists) @method('PUT') @endif

        @for ($r = 0; $r < \App\Telegram\CommonWord::ROUNDS; $r++)
            @php($round = $puzzle->payload['rounds'][$r] ?? [])
            <fieldset class="card" style="margin:0 0 12px">
                <b>Ronda {{ $r + 1 }}</b>
                <div class="three" style="margin-top:8px">
                    @for ($w = 0; $w < 3; $w++)
                        <label class="field"><span>Palabra {{ $w + 1 }}</span>
                            <input type="text" name="rounds[{{ $r }}][words][{{ $w }}]" maxlength="30" required value="{{ old("rounds.$r.words.$w", $round['words'][$w] ?? '') }}"></label>
                    @endfor
                </div>
                <div class="three">
                    <label class="field"><span>Respuesta</span>
                        <input type="text" name="rounds[{{ $r }}][answer]" maxlength="30" required value="{{ old("rounds.$r.answer", $round['answer'] ?? '') }}"></label>
                    <label class="field"><span>También vale (separado por comas, opcional)</span>
                        <input type="text" name="rounds[{{ $r }}][aliases]" maxlength="300" value="{{ old("rounds.$r.aliases", implode(', ', $round['aliases'] ?? [])) }}"></label>
                </div>
                <label class="field"><span>Por qué (se muestra después de responder)</span>
                    <input type="text" name="rounds[{{ $r }}][explanation]" maxlength="200" value="{{ old("rounds.$r.explanation", $round['explanation'] ?? '') }}" placeholder="Dulce de leche, café con leche y dientes de leche."></label>
            </fieldset>
        @endfor

        <div class="row"><button class="btn">Guardar</button><a href="{{ route('admin.photos') }}">Cancelar</a></div>
    </form>
@endsection
