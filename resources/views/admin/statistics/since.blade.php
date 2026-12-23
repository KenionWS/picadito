{{-- Aviso de que se empezó de cero. --}}
    @if ($since)
        <div class="card row" style="justify-content:space-between;margin-bottom:14px">
            <span>🧹 Cuentan desde el <b>{{ $since->format('d/m/Y') }}</b> a las <b>{{ $since->format('H:i') }}</b>. Lo anterior no suma, pero sigue guardado.</span>
            @if (auth('admin')->user()->canEdit())
                <form method="POST" action="{{ route('admin.statistics.restart.undo') }}" onsubmit="return confirm('¿Volver a contar todo, también las pruebas?')">@csrf @method('DELETE')<button class="btn ghost small">Volver a contar todo</button></form>
            @endif
        </div>
    @endif
