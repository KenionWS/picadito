@extends('admin.layout')

@section('title', 'Desafío del día')

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <div class="row" style="justify-content:space-between">
        <h1>Desafío del día</h1>
        <form method="GET" class="row">
            <a href="{{ route('admin.statistics', ['dia' => $day]) }}">Estadísticas y rankings</a>
            <select name="day" onchange="this.form.submit()">
                @if (! $challenge || ! $recent->contains('id', $challenge->id))
                    <option value="{{ $day }}" selected>{{ \Carbon\Carbon::parse($day)->format('d/m/Y') }} (sin publicar)</option>
                @endif
                @foreach ($recent as $c)
                    <option value="{{ $c->game_day->toDateString() }}" @selected($challenge?->id === $c->id)>
                        {{ $c->game_day->format('d/m') }} · #{{ $c->number }} {{ $c->gameType->name }}{{ $c->status === 'voided' ? ' (anulado)' : '' }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    @if (! $challenge)
        <div class="card">
            <p>No hay desafío publicado para el {{ \Carbon\Carbon::parse($day)->format('d/m/Y') }}.</p>
            <p class="muted">Se publica solo a la hora de salida (o cuando alguien escribe JUGAR). Si no sale, revisá en el <a href="{{ route('admin.calendar') }}">calendario</a> que el día tenga juego y contenido aprobado.</p>
        </div>
    @else
        @php($statusLabels = ['live' => ['En juego', 'green'], 'closed' => ['Cerrado', 'gray'], 'voided' => ['Anulado', 'red'], 'scheduled' => ['Programado', 'yellow']])
        <div class="row" style="margin-bottom:14px">
            <b style="font-size:18px">{{ $challenge->gameType->emoji }} {{ $challenge->gameType->name }} #{{ $challenge->number }}</b>
            <span class="badge {{ $statusLabels[$challenge->status][1] }}">{{ $statusLabels[$challenge->status][0] }}</span>
            <span class="muted">{{ $challenge->game_day->translatedFormat('l d/m/Y') }} · contenido <a href="{{ route('admin.content.edit', $challenge->contentItem) }}">#{{ $challenge->content_item_id }}</a></span>
        </div>

        @if ($notices->isNotEmpty() || $noticePending !== null)
            <div class="card row" style="margin-bottom:16px;justify-content:space-between">
                <div>
                    <b>🔔 Aviso del juego</b>
                    <div class="muted">
                        {{ $notices['sent'] ?? 0 }} enviados{{ ($notices['failed'] ?? 0) ? ', '.$notices['failed'].' fallidos' : '' }}@if ($noticePending !== null) · {{ $noticePending }} por avisar (se les puede escribir y no jugaron hoy)@endif
                    </div>
                    @error('notice')<div class="field-error">{{ $message }}</div>@enderror
                </div>
                @if ($canEdit && $noticePending !== null)
                    <form method="POST" action="{{ route('admin.challenge.notice', $challenge) }}" onsubmit="if (! confirm('¿Mandar el juego de hoy a {{ $noticePending }} {{ $noticePending === 1 ? 'persona' : 'personas' }}?')) return false; this.querySelector('button').disabled = true;">
                        @csrf
                        <button class="btn" @disabled($noticePending === 0)>Mandar el juego de hoy</button>
                    </form>
                @endif
            </div>
        @endif

        <div class="grid stats" style="margin-bottom:16px">
            <div class="stat"><b>{{ $stats['players'] }}</b><span>jugadores</span></div>
            <div class="stat"><b>{{ $stats['finished'] }}</b><span>terminaron</span></div>
            <div class="stat"><b>{{ $stats['in_progress'] }}</b><span>jugando ahora</span></div>
            <div class="stat"><b>{{ $stats['win_pct'] ?? '—' }}{{ $stats['win_pct'] !== null ? '%' : '' }}</b><span>ganaron</span></div>
            <div class="stat"><b>{{ $stats['avg_score'] ?? '—' }}</b><span>puntaje promedio</span></div>
        </div>

        <div class="grid two">
            <div class="card">
                <b>Contenido</b>
                <div class="wa-preview" style="margin-top:10px">{!! app(\App\Games\GameRegistry::class)->get($challenge->gameType->code)->adminPreview($challenge->contentItem->payload) !!}</div>
            </div>

            <div class="card">
                <b>Distribución de puntajes</b>
                @php($max = max(1, max($stats['buckets'])))
                @foreach ($stats['buckets'] as $range => $n)
                    <div class="row" style="margin-top:8px;flex-wrap:nowrap">
                        <span class="muted" style="width:60px">{{ $range }}</span>
                        <div style="flex:1;background:#f4ede3;border-radius:4px"><div class="bar" style="width:{{ $n / $max * 100 }}%"></div></div>
                        <span style="width:30px;text-align:right">{{ $n }}</span>
                    </div>
                @endforeach

                <h2>Respuestas incorrectas más comunes</h2>
                @forelse ($stats['wrong'] as $w)
                    <div class="row" style="justify-content:space-between;border-top:1px solid var(--borde);padding:6px 0">
                        <span>{{ $w['input'] }} <span class="muted">× {{ $w['count'] }}</span></span>
                        @if ($canAccept && $canEdit && $challenge->status !== 'voided')
                            <button type="button" class="btn ghost small" onclick="acceptAnswer(@js($w['input']))">Aceptar como válida</button>
                        @endif
                    </div>
                @empty
                    <p class="muted">Todavía no hay respuestas incorrectas.</p>
                @endforelse

                @if ($stats['fuzzy'])
                    <h2>Aceptadas por parecido</h2>
                    <p class="muted">El bot las dio por buenas por un typo leve.</p>
                    @foreach ($stats['fuzzy'] as $f)
                        <div class="muted">{{ $f['input'] }} × {{ $f['count'] }}</div>
                    @endforeach
                @endif
            </div>
        </div>

        @if ($challenge->status !== 'voided')
            <h2 id="resumen">Resumen de resultados</h2>
            <div class="card">
                <div class="row" style="justify-content:space-between">
                    <div class="row">
                        <span class="badge green">{{ $counts['eligible'] }} por recibir</span>
                        <span class="badge gray">{{ $counts['received'] }} ya lo recibieron</span>
                        <span class="badge yellow">{{ $counts['window_closed'] }} fuera de la ventana de 24 h</span>
                        <span class="badge gray">{{ $counts['opted_out'] }} con el resumen desactivado o pausados</span>
                    </div>
                    @if ($canEdit)
                        <button type="button" class="btn" onclick="document.getElementById('results-dialog').showModal()">Enviar resultados</button>
                    @endif
                </div>

                <table class="list" style="margin-top:14px" id="broadcasts">
                    <thead><tr><th>Hora</th><th>Origen</th><th>Estado</th><th>Elegibles</th><th>Enviados</th><th>Salteados</th><th>Fallidos</th></tr></thead>
                    <tbody>
                    @forelse ($broadcasts as $b)
                        <tr><td>{{ $b->started_at?->format('H:i:s') ?? '—' }}</td><td>{{ $b->triggered_by === 'cron' ? 'automático' : 'admin' }}</td><td>{{ $b->status }}</td><td>{{ $b->eligible }}</td><td>{{ $b->sent }}</td><td>{{ $b->skipped }}</td><td>{{ $b->failed }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="muted">Todavía no se mandó el resumen de este día.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <dialog id="results-dialog">
                <form method="POST" action="{{ route('admin.challenge.results', $challenge) }}">
                    @csrf
                    <h2 style="margin-top:0">Enviar el resumen de resultados</h2>
                    <p>Le llega a <b>{{ $counts['eligible'] }}</b> {{ $counts['eligible'] === 1 ? 'persona' : 'personas' }}. Quien ya lo recibió hoy no lo recibe de nuevo.</p>
                    <p class="muted">Vista previa (con un jugador de ejemplo):</p>
                    <div class="wa-preview"><div class="wa-bubble">{{ $preview }}</div></div>
                    <div class="row" style="justify-content:flex-end;margin-top:14px">
                        <button type="button" class="btn ghost" onclick="this.closest('dialog').close()">Cancelar</button>
                        <button class="btn" @disabled($counts['eligible'] === 0)>Confirmar envío</button>
                    </div>
                </form>
            </dialog>
        @endif

        @if ($canEdit && $challenge->status !== 'voided')
            <h2>Correcciones</h2>
                @if ($canAccept)
                    <form method="POST" action="{{ route('admin.challenge.accept', $challenge) }}" class="card" id="accept-form">
                        @csrf
                        <b>Aceptar una respuesta</b>
                        <p class="muted">Se suma como alias del contenido y se recalculan las partidas que con ella ganan. A los que se les puede escribir (en WhatsApp, hasta 24 h después de su último mensaje) se les avisa.</p>
                        <div class="row">
                            <input name="answer" id="accept-input" maxlength="100" placeholder="Ej.: Ginobili" required style="flex:1">
                            <button class="btn">Aceptar</button>
                        </div>
                    </form>
                @endif
            <details class="card" id="cambiar" style="margin-top:12px" @if ($errors->has('content_item_id')) open @endif>
            <summary>Cambiar el juego{{ $isToday ? ' de hoy' : '' }}</summary>
            <form method="POST" action="{{ route('admin.challenge.replace', $challenge) }}">
                @csrf
                <p class="muted" style="margin-top:0">
                    Elegí otro contenido aprobado, del mismo juego o de otro: el desafío se vuelve a publicar con ese y el próximo que escriba <b>JUGAR</b> juega el nuevo.
                    Para elegir el de un día que todavía no salió, usá <a href="{{ route('admin.calendar') }}">Elegir juego en el Calendario</a>.
                </p>
                <div class="row">
                    <select name="content_item_id" required style="flex:1;min-width:260px">
                        @foreach ($replacements->groupBy('game_type_id') as $items)
                            <optgroup label="{{ $items->first()->gameType->emoji }} {{ $items->first()->gameType->name }}">
                                @foreach ($items as $item)
                                    @continue($item->id === $challenge->content_item_id)
                                    <option value="{{ $item->id }}">#{{ $item->id }} {{ \App\Admin\ContentSummary::of($item) }} · {{ [1 => 'Fácil', 2 => 'Media', 3 => 'Difícil'][$item->difficulty] ?? '' }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <button class="btn" onclick="return confirm('¿Cambiar el juego de este día?')">Cambiar</button>
                </div>
                @if ($realPlays > 0)
                    <label class="row" style="margin-top:10px;align-items:flex-start">
                        <input type="checkbox" name="discard_plays" value="1" required>
                        <span>Ya {{ $realPlays === 1 ? 'jugó 1 persona' : 'jugaron '.$realPlays.' personas' }}. Entiendo que <b>se borran esas partidas</b> (salen del ranking, se les recalcula la racha) y pueden jugar el nuevo.</span>
                    </label>
                @else
                    <p class="muted" style="margin-bottom:0">Todavía no jugó nadie (las partidas del simulador se borran).</p>
                @endif
                @error('content_item_id')<p class="field-error">{{ $message }}</p>@enderror
            </form>
            </details>
            <details class="card" style="margin-top:12px" @if ($errors->has('reason')) open @endif>
                <summary>Anular el desafío</summary>
                <form method="POST" action="{{ route('admin.challenge.void', $challenge) }}" onsubmit="return confirm('¿Anular el desafío? No se puede deshacer.')">
                    @csrf
                    <p class="muted">Para errores graves (respuesta equivocada, contenido roto). No cuenta para rankings ni corta rachas.</p>
                    <div class="row">
                        <input name="reason" maxlength="200" placeholder="Motivo" required style="flex:1">
                        <button class="btn danger">Anular</button>
                    </div>
                </form>
            </details>
        @endif
    @endif

    <div id="mensajes" style="margin-top:28px">@include('admin.challenge.usage')</div>
@endsection

@push('scripts')
<script>
    // El calendario enlaza a #cambiar, que está plegado.
    if (location.hash === '#cambiar') document.getElementById('cambiar')?.setAttribute('open', '');

    function acceptAnswer(text) {
        const input = document.getElementById('accept-input');
        input.value = text;
        input.scrollIntoView({ behavior: 'smooth', block: 'center' });
        input.focus();
    }

    @if ($challenge && $challenge->status !== 'voided')
    (function () {
        const url = @json(route('admin.challenge.broadcasts', $challenge));
        const body = document.querySelector('#broadcasts tbody');
        const labels = { cron: 'automático', admin: 'admin' };
        async function refresh() {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const rows = await res.json();
            if (!rows.length) return;
            body.innerHTML = '';
            rows.forEach(b => {
                const tr = document.createElement('tr');
                [b.started_at || '—', labels[b.triggered_by], b.status, b.eligible, b.sent, b.skipped, b.failed].forEach(v => {
                    const td = document.createElement('td'); td.textContent = v; tr.appendChild(td);
                });
                body.appendChild(tr);
            });
            if (rows.some(b => b.status === 'queued' || b.status === 'sending')) setTimeout(refresh, 3000);
        }
        @if ($broadcasts->contains(fn ($b) => in_array($b->status, ['queued', 'sending'])))
            setTimeout(refresh, 3000);
        @endif
    })();
    @endif
</script>
@endpush
