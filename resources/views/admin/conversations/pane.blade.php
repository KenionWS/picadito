@php
    $canEdit = auth('admin')->user()->canEdit();
    $phone = $user->is_test ? 'usuario del simulador' : auth('admin')->user()->phone($user->wa_id);
    $name = $user->alias ?? $user->profile_name ?? $phone;
    $initials = \App\Http\Controllers\Admin\ConversationController::initials($name);
    $blocked = $user->status === 'blocked';
    $botState = $blocked ? 'Bloqueado' : ($user->bot_paused ? 'Bot pausado: contestás vos' : ($user->status === 'unsubscribed' ? 'De baja' : 'Contesta el bot'));
@endphp
<script type="application/json" id="conv-data">@json($data)</script>
<div class="conv">
    <div class="box window">
        <div class="chat-head">
            <a href="{{ route('admin.conversations') }}" class="back" aria-label="Volver a la lista">‹</a>
            <button type="button" class="who-btn" data-info aria-expanded="false" title="Ver los datos del contacto">
                <span class="avatar">{{ $initials }}</span>
                <span class="txt"><b>{{ $name }}</b><small>{{ $name === $phone ? '' : $phone.' · ' }}{{ $botState }}</small></span>
            </button>
            @if ($canEdit)
                @unless ($blocked)
                    <form method="POST" action="{{ route('admin.conversations.pause', $user) }}">@csrf
                        <button class="hbtn {{ $user->bot_paused ? 'main' : '' }}" title="Con el bot pausado los mensajes llegan acá, pero el bot no contesta">{{ $user->bot_paused ? 'Reanudar bot' : 'Pausar bot' }}</button></form>
                @endunless
                <form method="POST" action="{{ route('admin.conversations.block', $user) }}"
                      onsubmit="return confirm('{{ $blocked ? '¿Desbloquear a este usuario?' : '¿Bloquear a este usuario? El bot deja de responderle.' }}')">@csrf
                    <button class="hbtn danger">{{ $blocked ? 'Desbloquear' : 'Bloquear' }}</button></form>
            @endif
        </div>

        <div class="chat" id="chat"></div>

        @if ($canEdit)
            <form method="POST" action="{{ route('admin.conversations.unmark', $user) }}" class="confused" id="confused" hidden>
                @csrf
                <input type="hidden" name="message">
                <span>El bot no entendió su último mensaje.</span>
                <button class="btn ghost small" title="Sale de Para responder y de Sin entender. Si vuelve a escribir algo que el bot no entiende, se marca de nuevo.">Desmarcar</button>
            </form>
            <div class="composer">
                <form method="POST" action="{{ route('admin.conversations.reply', $user) }}" id="reply">
                    @csrf
                    <textarea name="text" rows="1" maxlength="1000" placeholder="Escribí un mensaje" aria-label="Mensaje"></textarea>
                    <button aria-label="Enviar"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 21 23 12 2 3v7l15 2-15 2z"/></svg></button>
                </form>
                <div class="note" id="note"></div>
            </div>
        @endif
    </div>

    <aside class="box info" aria-label="Datos del contacto">
        <button type="button" class="close" data-info aria-label="Cerrar">×</button>
        <div class="info-top">
            <div class="avatar">{{ $initials }}</div>
            <b style="font-size:17px">{{ $name }}</b>
            <div class="muted" style="margin-bottom:8px">{{ $phone }}@if ($user->profile_name && $user->profile_name !== $name)<br>Nombre de perfil: {{ $user->profile_name }}@endif</div>
            @include('admin.conversations.status', ['user' => $user])
        </div>
        <section>
            <h2>Jugador</h2>
            <div class="kv"><span>Juega por</span><b>{{ $user->telegram_id ? ($user->wa_id ? 'WhatsApp y Telegram' : 'Telegram') : 'WhatsApp' }}</b></div>
            @if ($user->telegram_id && auth('admin')->user()->isOwner())
                <div class="kv"><span>Usuario de Telegram</span><b>@if ($telegramUsername)<a href="https://t.me/{{ $telegramUsername }}" target="_blank" rel="noopener">{{ '@'.$telegramUsername }}</a>@else no tiene @endif</b></div>
            @endif
            <div class="kv"><span>Racha</span><b>{{ $user->current_streak }} (máx. {{ $user->best_streak }})</b></div>
            <div class="kv"><span>Partidas terminadas</span><b>{{ $finishedPlays }}</b></div>
            <div class="kv"><span>Aviso del juego</span><b>{{ $user->notify_daily ? 'sí' : 'no' }}</b></div>
            <div class="kv"><span>Resumen diario</span><b>{{ $user->notify_results ? 'sí' : 'no' }}</b></div>
            <div class="kv"><span>Código de referido</span><b>{{ $user->referral_code }}</b></div>
            @if ($user->referrer)
                <div class="kv"><span>Vino por</span><b><a href="{{ route('admin.conversations.show', $user->referrer) }}">{{ $user->referrer->displayName() }}</a></b></div>
            @endif
            <div class="kv"><span>Alta</span><b>{{ $user->created_at?->format('d/m/Y') }}</b></div>
            @unless ($user->is_test)
                @php($excluded = app(\App\Admin\StatisticsExclusions::class)->has($user))
                <div class="kv"><span>Cuenta en Estadísticas</span><b>{{ $excluded ? 'no' : 'sí' }}</b></div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('admin.conversations.stats', $user) }}" style="margin-top:8px">@csrf
                        <button class="btn ghost small" title="Para las cuentas del equipo: juegan igual, pero no suman en Estadísticas">{{ $excluded ? 'Volver a contar en estadísticas' : 'No contar en estadísticas' }}</button></form>
                @endif
            @endunless
        </section>
        <section>
            <h2>Últimas partidas</h2>
            @forelse ($plays as $play)
                <div class="play">
                    <b>{{ $play->challenge->snapshot['_meta']['name'] ?? '' }} #{{ $play->challenge->number }}</b>
                    <div class="muted">{{ $play->challenge->game_day->format('d/m') }} ·
                        {{ ['won' => 'ganó', 'lost' => 'perdió', 'in_progress' => 'jugando', 'abandoned' => 'abandonó', 'voided' => 'anulada'][$play->status] ?? $play->status }}@if ($play->score !== null) · {{ $play->score }} pts @endif</div>
                    @if ($canEdit && $play->challenge->game_day->toDateString() === $today)
                        <form method="POST" action="{{ route('admin.conversations.reset_play', [$user, $play]) }}" style="margin-top:6px"
                              onsubmit="return confirm('¿Borrar esta partida? Vuelve a jugar el desafío de hoy desde cero y se le recalcula la racha.')">
                            @csrf
                            <button class="btn ghost small">Resetear partida</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="muted" style="margin:0">Todavía no jugó.</p>
            @endforelse
        </section>
    </aside>
</div>
