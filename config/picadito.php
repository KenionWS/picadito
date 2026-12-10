<?php

// Valores por defecto de la tabla settings. El seeder los copia a la base y desde ahí se editan en el admin.
return [
    // Tope de envío del resumen diario (la spec pide máximo 20 mensajes por segundo).
    'results_per_second' => 20,

    // Cómo se procesan los mensajes que llegan por el webhook:
    // - queue: se encolan y los procesa un worker permanente (php artisan queue:work, VPS con supervisor).
    // - after_response: se procesan en el mismo request, después de responderle 200 a Meta (hosting compartido).
    'inbound_mode' => env('PICADITO_INBOUND_MODE', 'queue'),

    // Hosting compartido: el scheduler corre queue:work --stop-when-empty cada minuto
    // (resumen diario y mensajes que quedaron en espera), porque no se puede dejar un worker prendido.
    'cron_queue_worker' => (bool) env('PICADITO_CRON_QUEUE_WORKER', false),

    // Contacto que aparece en la página de términos (opcional).
    'contact_email' => env('PICADITO_CONTACT_EMAIL'),

    'settings' => [
        'release_hour' => '08:00',
        'bot_global_pause' => false,
        'maintenance_text' => 'Picadito está en mantenimiento ⚙️ Volvé en un rato.',
        'alias_blacklist' => ['puto', 'puta', 'boludo', 'pelotudo', 'forro', 'concha', 'pija', 'verga', 'mierda', 'nazi', 'hitler', 'admin', 'picadito'],
        'command_aliases' => [],   // "jugar hoy" => "JUGAR", se cargan desde No entendidos
        'results_hour' => '21:00',
        'results_auto' => true,
        'terms_url' => env('TERMS_URL') ?: rtrim((string) env('APP_URL', 'http://localhost'), '/').'/terminos',
    ],
];
