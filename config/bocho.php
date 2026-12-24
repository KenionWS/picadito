<?php

// Valores por defecto de la tabla settings. El seeder los copia a la base y desde ahí se editan en el admin.
return [
    // Tope de envío del resumen diario (la spec pide máximo 20 mensajes por segundo).
    'results_per_second' => 20,

    // Cómo se procesan los mensajes que llegan por el webhook:
    // - queue: se encolan y los procesa un worker permanente (php artisan queue:work, VPS con supervisor).
    // - after_response: se procesan en el mismo request, después de responderle 200 a Meta (hosting compartido).
    'inbound_mode' => env('BOCHO_INBOUND_MODE', 'queue'),

    // Hosting compartido: el scheduler corre queue:work --stop-when-empty cada minuto
    // (resumen diario y mensajes que quedaron en espera), porque no se puede dejar un worker prendido.
    'cron_queue_worker' => (bool) env('BOCHO_CRON_QUEUE_WORKER', false),

    // Contacto que aparece en la página de términos (opcional).
    'contact_email' => env('BOCHO_CONTACT_EMAIL'),

    'settings' => [
        'release_hour' => '08:00',
        // A la hora de salida, avisarle del juego nuevo a quien se le puede escribir (en WhatsApp, las últimas 24 h).
        'daily_notice_enabled' => true,
        // Los envíos automáticos salen siempre por Telegram; por WhatsApp, que se cobra, solo con el _whatsapp de cada uno prendido.
        'daily_notice_whatsapp' => false,
        'bot_global_pause' => false,
        'maintenance_text' => 'Bocho está en mantenimiento ⚙️ Volvé en un rato.',
        'alias_blacklist' => ['puto', 'puta', 'boludo', 'pelotudo', 'forro', 'concha', 'pija', 'verga', 'mierda', 'nazi', 'hitler', 'admin', 'bocho'],
        'command_aliases' => [],   // "jugar hoy" => "JUGAR", se cargan desde No entendidos
        'results_hour' => '21:00',
        'results_auto' => true,
        'results_whatsapp' => false,
        // Ranking de la semana, los domingos a esta hora.
        'weekly_hour' => '20:00',
        'weekly_auto' => true,
        'weekly_whatsapp' => false,
        // Curva de dificultad semanal (1 = lunes): qué dificultad de contenido toma el publicador cada día.
        'difficulty_by_weekday' => ['1' => 1, '2' => 1, '3' => 2, '4' => 2, '5' => 2, '6' => 3, '7' => 3],
        // Después de terminar el juego del día, cuántos mensajes más contesta el bot. El siguiente recibe el aviso
        // de que se queda callado hasta el próximo juego, y el resto no tiene respuesta. 0 = sin límite.
        'after_game_replies' => 3,
        // Al terminar, mandar aparte el texto para reenviar. Apagado, el link va al final del resultado (un mensaje menos).
        'share_message_enabled' => false,
        // Ofrecer Telegram en WhatsApp: "Seguir en Telegram" en el aviso y "Ranking en Telegram" en el resultado y el resumen (solo si el bot está conectado).
        'telegram_invite_enabled' => true,
        // Aceptar jugadores nuevos por WhatsApp. Apagado, quien nunca jugó por ahí recibe el link a Telegram (solo si el bot está conectado).
        'whatsapp_new_players' => false,
        // Nombre de la plantilla aprobada en Meta para invitar a volver (admin, Reactivar). Vacío = todavía no se puede mandar.
        'comeback_template' => '',
        'terms_url' => env('TERMS_URL') ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/terminos',

        // Stickers de reacción. Vacío = el .webp de public/stickers servido desde APP_URL (tiene que ser HTTPS
        // en producción). También acepta otra URL HTTPS o un media_id de la API de Media.
        'stickers_enabled' => true,
        'sticker_pensando' => '',
        'sticker_ganaste' => '',
        'sticker_casi' => '',
        'sticker_perdiste' => '',
    ],
];
