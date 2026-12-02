<?php

// Valores por defecto de la tabla settings. El seeder los copia a la base y desde ahí se editan en el admin.
return [
    // Tope de envío del resumen diario (la spec pide máximo 20 mensajes por segundo).
    'results_per_second' => 20,

    'settings' => [
        'release_hour' => '08:00',
        'bot_global_pause' => false,
        'maintenance_text' => 'Picadito está en mantenimiento ⚙️ Volvé en un rato.',
        'alias_blacklist' => ['puto', 'puta', 'boludo', 'pelotudo', 'forro', 'concha', 'pija', 'verga', 'mierda', 'nazi', 'hitler', 'admin', 'picadito'],
        'command_aliases' => [],   // "jugar hoy" => "JUGAR", se cargan desde No entendidos
        'results_hour' => '21:00',
        'results_auto' => true,
        'terms_url' => 'https://picadito.ar/terminos',
    ],
];
