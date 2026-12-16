<?php

return [
    'token' => env('WA_TOKEN'),
    'phone_number_id' => env('WA_PHONE_NUMBER_ID'),
    'app_secret' => env('WA_APP_SECRET'),
    'verify_token' => env('WA_VERIFY_TOKEN'),
    // Número del bot para los links wa.me (país + 9 + área + número, sin +). Si falta en el .env, el de Bocho.
    'public_number' => env('WA_PUBLIC_NUMBER') ?: '5491173132284',
    // Desde el 1/10/2026 Meta regala 1.000 mensajes de servicio por mes y por número; después cobra cada uno.
    // Tarifa de servicio para Argentina en USD: developers.facebook.com/documentation/business-messaging/whatsapp/pricing
    'free_service_messages' => (int) env('WA_FREE_MESSAGES', 1000),
    'service_message_usd' => (float) env('WA_SERVICE_MESSAGE_USD', 0.026),
    // Cada plantilla de marketing (Reactivar) para Argentina, en USD. Es una estimación para el admin: la vigente está en la misma página.
    'marketing_message_usd' => (float) env('WA_MARKETING_MESSAGE_USD', 0.0711),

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
