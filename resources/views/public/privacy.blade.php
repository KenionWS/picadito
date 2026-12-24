@extends('public.layout')

@section('title', 'Política de privacidad · Bocho')

@push('head')
<style>
    h1 { font-size: 32px; margin: 24px 0 8px; }
    h2 { font-size: 19px; margin: 28px 0 6px; }
    p, li { color: #2c3742; }
    .muted { color: var(--gris); font-size: 14px; }
</style>
@endpush

@section('content')
    <h1>Política de privacidad</h1>
    <p class="muted">Última actualización: 24 de diciembre de 2026.</p>

    <p>Bocho es un juego diario gratuito que se juega por WhatsApp o Telegram. Esta página explica qué datos usamos, para qué y qué podés hacer con ellos. Bocho lo opera Kenion Web Solutions, desde Argentina.</p>

    <h2>Qué datos recolectamos</h2>
    <ul>
        <li><strong>Datos de WhatsApp:</strong> tu número de teléfono y el nombre de perfil que WhatsApp nos comparte cuando nos escribís.</li>
        <li><strong>Datos de Telegram:</strong> si jugás por ahí, tu identificador de usuario y el nombre de perfil. Telegram no nos da tu teléfono. Si unís tus cuentas, guardamos que son la misma persona.</li>
        <li><strong>Alias:</strong> el nombre que elegís para los rankings. Es lo único que ven los demás jugadores; tu número nunca se muestra.</li>
        <li><strong>Mensajes:</strong> lo que le escribís al bot y lo que el bot te responde.</li>
        <li><strong>Datos de juego:</strong> tus partidas, respuestas, puntajes, rachas y las ligas a las que te sumás.</li>
        <li><strong>Duelos 1 vs 1 en la web:</strong> el nombre que ponés, que ve tu rival, y una cookie que recuerda cuál es tu lugar en la partida. A los dos meses sin jugar, el duelo se borra.</li>
        <li><strong>Invitaciones:</strong> si llegaste por el link de otra persona, quién te invitó.</li>
        <li><strong>De dónde venís:</strong> si entraste por un link que publicamos en una red o en un sitio, cuál fue. En la web lo recuerda una cookie por 30 días.</li>
    </ul>
    <p>No te pedimos ni guardamos datos de pago, ubicación, contactos ni fotos.</p>

    <h2>Para qué los usamos</h2>
    <ul>
        <li>Responderte y hacer funcionar el juego.</li>
        <li>Calcular puntajes, rankings, rachas y ligas.</li>
        <li>Mandarte el resumen de resultados del día, si jugaste.</li>
        <li>Detectar abusos (spam, trampas o alias ofensivos).</li>
        <li>Mejorar los desafíos con estadísticas generales de uso.</li>
    </ul>
    <p>No usamos tus datos para publicidad ni los vendemos.</p>

    <h2>Con quién se comparten</h2>
    <p>Los mensajes viajan a través de WhatsApp, un servicio de Meta Platforms, o de Telegram, según por dónde juegues. Cada uno los procesa según sus propias políticas. Los datos se guardan en nuestro proveedor de hosting. Fuera de eso, solo los compartiríamos si una autoridad competente lo exige por ley.</p>

    <h2>Cuánto tiempo los guardamos</h2>
    <p>Mientras uses el juego. Si pedís que borremos tus datos, los eliminamos, salvo lo que la ley nos obligue a conservar.</p>

    <h2>Tus derechos</h2>
    <p>Podés pedir acceso, corrección o eliminación de tus datos en cualquier momento.
        @if ($contactEmail)
            Escribinos a <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>.
        @else
            Pedilo por el mismo chat.
        @endif
    </p>
    <p>Mandá <strong>BAJA</strong> al bot y no te escribe más; con <strong>ALTA</strong> volvés a recibir mensajes.</p>
    <p class="muted">En Argentina, la Agencia de Acceso a la Información Pública es el órgano de control de la Ley 25.326 de Protección de Datos Personales.</p>

    <h2>Menores</h2>
    <p>Bocho está pensado para personas mayores de 13 años, y que cumplan la edad mínima de la app por la que juegan.</p>

    <h2>Seguridad</h2>
    <p>Los datos viajan cifrados (HTTPS) y el acceso al panel de administración está restringido.</p>

    <h2>Cambios</h2>
    <p>Si cambiamos esta política, vas a ver la nueva versión en esta página con su fecha.</p>

    <div style="margin-top:32px">@include('public.play')</div>
@endsection
