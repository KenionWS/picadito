<?php

use App\Games\Modules\HangmanModule;

// Registro de módulos de juego: game_types.code => clase.
// Para sumar un juego: crear el módulo, registrarlo acá y en game_types, y cargarle contenido.
return [
    'modules' => [
        'hangman' => HangmanModule::class,
    ],
];
