@extends('public.layout')

@section('title', 'Términos y privacidad · Bocho')

@push('head')
<style>
    h1 { font-size: 32px; margin: 24px 0 8px; }
    h2 { font-size: 19px; margin: 28px 0 6px; }
    p, li { color: #2c3742; }
    .muted { color: var(--gris); font-size: 14px; }
</style>
@endpush

@section('content')
    <h1>Términos y privacidad</h1>
    <p class="muted">Bocho es un juego gratuito por WhatsApp o Telegram, hoy en etapa de prueba.</p>

    <h2>Qué es</h2>
    <p>Cada día hay un desafío nuevo que juegan todos. Le escribís al bot, jugás una partida por día y podés comparar tu puntaje con el de otros jugadores. Jugar es gratis y no hay premios en dinero.</p>

    <h2>Qué datos guardamos</h2>
    <ul>
        <li>Tu número de WhatsApp o tu identificador de Telegram, y el nombre de perfil que nos comparten.</li>
        <li>El alias que elegís, que es lo que ven los demás en los rankings. Tu número nunca se muestra.</li>
        <li>Los mensajes que le mandás al bot y sus respuestas, tus partidas, puntajes y rachas.</li>
        <li>Si llegaste por el link de otra persona, quién te invitó.</li>
    </ul>

    <h2>Para qué los usamos</h2>
    <p>Solo para hacer funcionar el juego: responderte, calcular rankings y rachas, mandarte el resumen de resultados del día y mejorar los desafíos. No vendemos ni compartimos tus datos con terceros para publicidad. Los mensajes viajan a través de WhatsApp (Meta) o de Telegram, según sus propias políticas.</p>

    <h2>Mensajes que te mandamos</h2>
    <p>El bot te responde cuando le escribís. Además, si jugaste ese día, puede mandarte un resumen de resultados a la noche y avisarte al día siguiente cuando sale el juego nuevo. Los apagás cuando quieras con RESULTADOS NO y AVISOS NO. No te mandamos publicidad.</p>

    <h2>Cómo dejar de recibir mensajes o borrar tus datos</h2>
    <p>Mandá <strong>BAJA</strong> al bot en cualquier momento y no te escribe más (con <strong>ALTA</strong> volvés).
        @if ($contactEmail)
            Para pedir que borremos tus datos, escribí a <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>.
        @else
            Para pedir que borremos tus datos, avisanos por el mismo chat.
        @endif
    </p>

    <h2>Convivencia</h2>
    <p>Los alias ofensivos se pueden cambiar o bloquear, y podemos suspender a quien abuse del bot (spam o intentos de hacer trampa).</p>

    <h2>Cambios</h2>
    <p>Como el juego está en prueba, estos términos pueden cambiar. Los cambios importantes los vas a ver en esta página.</p>

    <div style="margin-top:32px">@include('public.play')</div>
@endsection
