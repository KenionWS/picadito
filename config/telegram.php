<?php

// Bot de Telegram. Con el token cargado, `php artisan telegram:setup` registra el webhook y guarda el nombre del
// bot; hasta entonces Telegram queda apagado y todo funciona igual que antes, solo por WhatsApp.
return [
    'token' => env('TELEGRAM_BOT_TOKEN'),   // lo da @BotFather. Nunca en el repo ni en un chat.
    'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
    'text_limit' => 4096,
    'caption_limit' => 1024,
];
