@extends('admin.layout')

@section('title', 'Configuración')

@push('head')
<style>
    .stickers { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin: 12px 0 16px; }
    .sticker { display: grid; grid-template-columns: 64px 1fr; gap: 12px; align-items: center; border: 1px solid var(--borde); border-radius: 10px; padding: 10px; }
    .sticker img { width: 64px; height: 64px; }
    .sticker label.field { margin: 0; }
    .curve { display: grid; grid-template-columns: repeat(7, minmax(100px, 1fr)); gap: 8px; margin: 12px 0 16px; }
    @media (max-width: 900px) { .curve { grid-template-columns: repeat(2, 1fr); } }
    .curve label span { display: block; font-weight: 700; font-size: 13px; margin-bottom: 4px; }
    .curve select { width: 100%; }
    .setting { margin-bottom: 10px; }
    .send { padding: 14px 0; border-top: 1px solid var(--borde); }
    .send .opts { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 24px; margin-top: 10px; }
    .setting > summary span { display: block; margin: 2px 0 0 18px; font-size: 14px; font-weight: 400; color: var(--gris); }
</style>
@endpush

@section('content')
    @php($canEdit = auth('admin')->user()->canEdit())
    <h1>Configuración</h1>

    @if ($cronLastRun && $cronLastRun->gt(now()->subMinutes(5)))
        <p style="margin:0"><span class="badge green">Cron funcionando</span> <span class="muted">última corrida {{ $cronLastRun->format('d/m H:i') }}</span></p>
    @else
        <p class="flash err">⚠️ El cron del servidor no está corriendo{{ $cronLastRun ? ' desde el '.$cronLastRun->format('d/m H:i') : '' }}: sin él no salen el aviso ni los rankings. En el hosting tiene que haber un cron cada minuto con <code>php {{ base_path('artisan') }} schedule:run</code>.</p>
    @endif

    <h2>El juego de cada día</h2>
    <details class="card setting" @if ($errors->hasAny(['release_hour'])) open @endif>
        <summary>Hora de salida <span>Sale a las {{ $releaseHour }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.release') }}">
            @csrf
            <label class="row" style="margin-bottom:12px">Hora <input type="time" name="release_hour" value="{{ old('release_hour', $releaseHour) }}" required @disabled(! $canEdit)></label>
            @if ($canEdit)<button class="btn">Guardar</button>@endif
            @error('release_hour')<div class="field-error">{{ $message }}</div>@enderror
            <p class="muted" style="margin-bottom:0">Si pasás la salida a más tarde, cambiala después de la hora nueva: si no, hasta esa hora vuelve a estar el juego de ayer.</p>
        </form>
    </details>
    @php($on = collect($sends)->filter(fn ($s) => $values[$s['on']]))
    <details class="card setting" @if ($errors->hasAny(['results_hour', 'weekly_hour'])) open @endif>
        <summary>Envíos automáticos <span>{{ $on->isEmpty() ? 'Todos apagados' : $on->pluck('name')->join(' · ') }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.sends') }}">
            @csrf
            <p class="muted" style="margin-top:0">Salen solos por Telegram. Los textos se editan en <a href="{{ route('admin.texts') }}">Textos</a>, y cada persona puede apagarlos: el aviso con <b>AVISOS NO</b>, los rankings con <b>RESULTADOS NO</b>.</p>
            @foreach ($sends as $send)
                <div class="send">
                    <div class="what"><b>{{ $send['icon'] }} {{ $send['name'] }}</b><div class="muted">{{ $send['note'] }}</div></div>
                    <div class="opts">
                        <label class="row"><input type="checkbox" name="{{ $send['on'] }}" value="1" @checked($errors->any() ? old($send['on']) : $values[$send['on']]) @disabled(! $canEdit)> <strong>Mandar</strong></label>
                        @if ($send['hour'])
                            <label class="row">A las <input type="time" name="{{ $send['hour'] }}" value="{{ old($send['hour'], $values[$send['hour']]) }}" required @disabled(! $canEdit)></label>
                        @else
                            <span class="muted">A las {{ $releaseHour }}, con la salida</span>
                        @endif
                        <label class="row"><input type="checkbox" name="{{ $send['whatsapp'] }}" value="1" @checked($errors->any() ? old($send['whatsapp']) : $values[$send['whatsapp']]) @disabled(! $canEdit)> También por WhatsApp</label>
                    </div>
                    @if ($send['hour']) @error($send['hour'])<div class="field-error">{{ $message }}</div>@enderror @endif
                </div>
            @endforeach
            <p class="muted">Por WhatsApp les llega solo a los que escribieron en las últimas 24 horas, y cada uno es un mensaje que cuenta para Meta. Los botones de Desafío del día mandan a los dos lados igual.</p>
            @if ($canEdit)<button class="btn">Guardar</button>@endif
        </form>
    </details>
    <details class="card setting" @if ($errors->hasAny(['difficulty', 'difficulty.*'])) open @endif>
        <summary>Curva de dificultad semanal <span>{{ collect([1 => 'fáciles', 2 => 'medios', 3 => 'difíciles'])->map(fn ($name, $level) => count(array_keys($curve, $level)).' '.$name)->join(', ', ' y ') }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.difficulty') }}">
            @csrf
            <p class="muted" style="margin-top:0">Qué dificultad de contenido toma el sistema cada día: la semana arranca accesible y el domingo es "el desafío". Si no hay contenido aprobado de esa dificultad, usa la más cercana (primero la menor) y avisa en el Calendario. Lo asignado a mano en el Calendario tiene prioridad.</p>

            <div class="curve">
                @foreach ($weekdays as $n => $name)
                    <label><span>{{ $name }}</span>
                        <select name="difficulty[{{ $n }}]" @disabled(! $canEdit)>
                            @foreach ([1 => '1 · Fácil', 2 => '2 · Media', 3 => '3 · Difícil'] as $v => $l)
                                <option value="{{ $v }}" @selected((int) old('difficulty.'.$n, $curve[$n]) === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            @error('difficulty')<div class="field-error">{{ $message }}</div>@enderror

            @if ($canEdit)
                <button class="btn" type="submit">Guardar curva</button>
            @endif
        </form>
    </details>

    <h2>Mensajes del bot</h2>
    <details class="card setting" @if ($errors->hasAny(['after_game_replies'])) open @endif>
        <summary>Después de jugar <span>{{ $afterGameReplies ? 'Contesta '.$afterGameReplies.($afterGameReplies === 1 ? ' mensaje' : ' mensajes').' más y se calla (WhatsApp)' : 'Contesta siempre' }}{{ $shareMessage ? ' · manda aparte el mensaje para reenviar' : '' }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.after_game') }}">
            @csrf
            <p class="muted" style="margin-top:0">
                Cuando alguien ya terminó el juego del día, el bot le contesta esta cantidad de mensajes más (ranking, racha, lo que sea).
                Al siguiente le avisa que se queda callado hasta el próximo juego y después no responde más, para no gastar mensajes.
                Lo que escriba igual te llega a Conversaciones. 0 = contesta siempre. En Telegram contesta siempre, porque no se cobra.
                El aviso se edita en <a href="{{ route('admin.texts') }}">Textos</a> (<code>quiet_until_next</code>).
            </p>
            <label class="row">
                <input type="number" name="after_game_replies" min="0" max="50" value="{{ old('after_game_replies', $afterGameReplies) }}" style="width:90px" @disabled(! $canEdit)>
                <span>mensajes con respuesta después de terminar</span>
            </label>
            @error('after_game_replies')<div class="field-error">{{ $message }}</div>@enderror
            <label class="row" style="margin-top:14px"><input type="checkbox" name="share_message_enabled" value="1" @checked($shareMessage) @disabled(! $canEdit)> <strong>Mandar aparte el mensaje para reenviar</strong></label>
            <p class="muted" style="margin:4px 0 0">
                Prendido: al terminar llega un segundo mensaje con el resultado sin spoilers y el link, listo para reenviar a un grupo. Gasta un mensaje más por partida.
                Apagado: el link para invitar va al final del mensaje del resultado.
            </p>
            @if ($canEdit)
                <button class="btn" type="submit" style="margin-top:12px">Guardar</button>
            @endif
        </form>
    </details>
    <details class="card setting" @if ($errors->hasAny(array_map(fn ($name) => 'sticker_'.$name, $stickers->keys()->all()))) open @endif>
        <summary>Stickers de reacción <span>{{ $enabled ? 'Prendidos' : 'Apagados' }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.update') }}">
            @csrf
            <p class="muted" style="margin-top:0">El bot manda la cara de la cabecita antes del resultado de cada partida y en la bienvenida. Si falla el envío, el resto de los mensajes sale igual.</p>

            <label class="row"><input type="checkbox" name="stickers_enabled" value="1" @checked($enabled) @disabled(! $canEdit)> <strong>Mandar stickers</strong></label>

            <div class="stickers">
                @foreach ($stickers as $name => $s)
                    <div class="sticker">
                        <img src="{{ $s['preview'] }}" alt="Cara {{ $name }}">
                        <label class="field"><span>{{ ucfirst($name) }}</span>
                            <input name="sticker_{{ $name }}" value="{{ old('sticker_'.$name, $s['ref']) }}" placeholder="Vacío: public/stickers" @disabled(! $canEdit)>
                        </label>
                    </div>
                @endforeach
            </div>
            <p class="muted">Vacío usa el archivo de <code>public/stickers</code> (servido desde <code>APP_URL</code>, que en producción tiene que ser HTTPS). También acepta otra URL HTTPS o un <code>media_id</code> de la API de Media de WhatsApp.</p>
            <p class="muted">Ganaste: ganó con 80 o más · Casi: ganó con menos de 80, o ¿Cuánto sale? con promedio entre 40 y 59 · Perdiste: perdió · Pensando: bienvenida.</p>

            @if ($canEdit)
                <button class="btn" type="submit">Guardar</button>
            @endif
        </form>
    </details>

    <h2>Canales</h2>
    <details class="card setting" @if ($errors->hasAny(['telegram_invite_enabled'])) open @endif>
        <summary>Pasar gente a Telegram <span>{{ ! $telegram['username'] ? 'Sin conectar' : ($telegram['invite'] ? 'Se ofrece a los de WhatsApp' : 'No se ofrece').' · nuevos '.($telegram['new_on_whatsapp'] ? 'por los dos' : 'solo por Telegram') }}</span></summary>
        <form method="POST" action="{{ route('admin.settings.telegram') }}">
            @csrf
            @if ($telegram['username'])
                <p style="margin-top:0"><span class="badge green">Conectado</span> <a href="https://t.me/{{ $telegram['username'] }}" target="_blank" rel="noopener">t.me/{{ $telegram['username'] }}</a></p>
                <label class="row"><input type="checkbox" name="telegram_invite_enabled" value="1" @checked($telegram['invite']) @disabled(! $canEdit)> <strong>Ofrecer Telegram a los que juegan por WhatsApp</strong></label>
                <p class="muted" style="margin:4px 0 0">
                    Suma el botón "Seguir en Telegram" al aviso diario, y el de ranking del resultado y del resumen pasa a ser "Ranking en Telegram". Quien los toca recibe su link personal y sigue con el mismo nombre, racha y puntos.
                    También sirve escribir <b>TELEGRAM</b>. Además, en WhatsApp <b>RANKING</b> contesta con el link a Telegram. Los mensajes de Telegram no se cobran ni cuentan para los gratis de Meta.
                </p>
                <label class="row" style="margin-top:12px"><input type="checkbox" name="new_only_telegram" value="1" @checked(! $telegram['new_on_whatsapp']) @disabled(! $canEdit)> <strong>Jugadores nuevos solo por Telegram</strong></label>
                <p class="muted" style="margin:4px 0 0">
                    Quien ya jugó alguna vez por WhatsApp sigue ahí como siempre. Quien escribe y nunca jugó recibe su link a Telegram (texto <code>telegram_only</code>, hasta 3 veces por día).
                    Además, los links para invitar amigos y la portada llevan a Telegram.
                </p>
                @if ($canEdit)<button class="btn" style="margin-top:12px">Guardar</button>@endif
            @else
                <p class="muted" style="margin:0">
                    <span class="badge gray">Sin conectar</span>
                    {{ $telegram['token'] ? 'El token está cargado. Falta correr en el servidor:' : 'Falta cargar TELEGRAM_BOT_TOKEN en el .env del servidor (lo da @BotFather en Telegram) y después correr:' }}
                    <code>php artisan telegram:setup</code>
                </p>
            @endif
        </form>
    </details>
@endsection
