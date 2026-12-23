@extends('admin.layout')

@section('title', 'Importar contenido')

@section('content')
    <p><a href="{{ route('admin.content') }}">← Juegos del día</a></p>
    <h1>Importar CSV</h1>

    <div class="grid two">
        <form method="POST" action="{{ route('admin.content.import.store') }}" enctype="multipart/form-data" class="card">
            @csrf
            <label class="field"><span>Juego</span>
                <select name="game" required>
                    @foreach ($games as $g)
                        <option value="{{ $g->code }}" @selected(old('game') === $g->code)>{{ $g->emoji }} {{ $g->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Archivo CSV (hasta 500 filas)</span><input type="file" name="file" accept=".csv,text/csv" required></label>
            <label class="field"><span>Entran como</span>
                <select name="status">
                    <option value="draft">Borrador (los revisás antes de aprobar)</option>
                    <option value="approved">Aprobados (listos para el calendario)</option>
                </select>
            </label>
            <button class="btn">Importar</button>
        </form>

        <div class="card">
            <b>Cómo armar el archivo</b>
            <p class="muted">Bajá la plantilla del juego, completala en Excel o Google Sheets (una fila por contenido) y guardala como CSV. Acepta separador coma o punto y coma.</p>
            <ul class="muted">
                <li>Las listas de textos (alias, pistas, palabras) van en una celda separadas con <b>|</b>.</li>
                <li>Las columnas con número (<code>items.0.label</code>, <code>products.1.price_ars</code>) son cada ítem.</li>
                <li><code>difficulty</code>: 1 fácil, 2 media, 3 difícil.</li>
                <li>Las filas inválidas o repetidas se saltean y se informan abajo.</li>
            </ul>
            <div class="row">
                @foreach ($games as $g)
                    <a class="btn ghost small" href="{{ route('admin.content.template', $g) }}">{{ $g->emoji }} {{ $g->name }}</a>
                @endforeach
            </div>
        </div>
    </div>

    @if ($report)
        <h2>Resultado</h2>
        <table class="list">
            <thead><tr><th>Línea</th><th>Resultado</th><th>Detalle</th></tr></thead>
            <tbody>
            @foreach ($report as $row)
                <tr>
                    <td>{{ $row['line'] }}</td>
                    <td><span class="badge {{ ['ok' => 'green', 'duplicate' => 'yellow', 'error' => 'red'][$row['status']] }}">{{ ['ok' => 'Creado', 'duplicate' => 'Repetido', 'error' => 'Error'][$row['status']] }}</span></td>
                    <td>{{ $row['message'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
