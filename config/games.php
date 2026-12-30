<?php

use App\Games\Modules\CodeModule;
use App\Games\Modules\ConnectionsModule;
use App\Games\Modules\EmojiModule;
use App\Games\Modules\HangmanModule;
use App\Games\Modules\LiesModule;
use App\Games\Modules\OrderModule;
use App\Games\Modules\PriceModule;
use App\Games\Modules\ProverbModule;
use App\Games\Modules\SeriesModule;
use App\Games\Modules\WhereModule;
use App\Games\Modules\WhoisModule;

// Registro de módulos de juego: game_types.code => clase.
// Para sumar un juego: crear el módulo, registrarlo acá y en game_types, y cargarle contenido.
return [
    'modules' => [
        'hangman' => HangmanModule::class,
        'order' => OrderModule::class,
        'code' => CodeModule::class,
        'whois' => WhoisModule::class,
        'emoji' => EmojiModule::class,
        'price' => PriceModule::class,
        'series' => SeriesModule::class,
        'connections' => ConnectionsModule::class,
        'proverb' => ProverbModule::class,
        'lies' => LiesModule::class,
        'where' => WhereModule::class,
    ],
];
