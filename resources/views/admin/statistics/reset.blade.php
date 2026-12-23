{{-- Empezar de cero, plegado: se usa muy de vez en cuando. --}}
    @if (auth('admin')->user()->canEdit())
        <details class="card" style="margin-top:16px">
            <summary>🧹 Empezar de cero y qué cuentas no cuentan</summary>
            <p>Para que tus pruebas no se mezclen con lo que hace la gente: las estadísticas pasan a contar solo desde ahora. No se borra nada y lo podés deshacer. Los rankings, las rachas y las cuentas quedan igual.</p>
            <p class="muted">@if ($excluded->isNotEmpty())No cuentan: @foreach ($excluded as $u)<a href="{{ route('admin.conversations.show', $u) }}">{{ $u->displayName() }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach @endif Para que una cuenta tuya no cuente nunca, abrila en Conversaciones y tocá <b>No contar en estadísticas</b>.</p>
            <form method="POST" action="{{ route('admin.statistics.restart') }}" onsubmit="return confirm('¿Contar solo desde ahora? Lo que hizo la gente hasta este momento también deja de sumar. Se puede deshacer.')">@csrf<button class="btn">Contar desde ahora</button></form>
        </details>
    @endif
