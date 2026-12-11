<?php

return [
    'token' => env('WA_TOKEN'),
    'phone_number_id' => env('WA_PHONE_NUMBER_ID'),
    'app_secret' => env('WA_APP_SECRET'),
    'verify_token' => env('WA_VERIFY_TOKEN'),
    // Número del bot para los links wa.me (país + 9 + área + número, sin +). Si falta en el .env, el de Bocho.
    'public_number' => env('WA_PUBLIC_NUMBER') ?: '5491173132284',
    'graph_version' => env('WA_GRAPH_VERSION', 'v21.0'),
    'graph_url' => env('WA_GRAPH_URL', 'https://graph.facebook.com'),

    // Límites de mensajes interactivos (sección 5 de la spec).
    'limits' => [
        'buttons' => 3,
        'button_title' => 20,
        'list_rows' => 10,
        'list_row_title' => 24,
        'interactive_body' => 1024,
    ],

    // Anti-spam: más de N mensajes por minuto => se ignoran por 60 s.
    'spam_max_per_minute' => 20,
    'spam_block_seconds' => 60,
];
