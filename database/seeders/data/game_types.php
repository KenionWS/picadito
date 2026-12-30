<?php

// Los juegos con sus valores iniciales (sección 3). weekday: 1 = lunes ... 7 = domingo; null = fuera de la semana tipo.
return [
    [
        'weekday' => 1, 'code' => 'hangman', 'name' => 'Palabra oculta', 'emoji' => '🔤',
        'rules_text' => "Descubrí la palabra en *4 jugadas*. Cada mensaje tuyo es una jugada.\n\n1️⃣ En la primera, mandame *5 letras juntas*, las que quieras. Por ejemplo: *A E O R S*. Te muestro dónde van las que están.\n\n2️⃣ En las siguientes elegís una de estas:\n• *Arriesgar la palabra*. Si le errás, −20 puntos.\n• *Pedir más letras*, separadas por espacios. Por ejemplo: *M T*. Cada una, −10.\n• *PISTA*: una ayuda, −10.\n\n⚠️ La cuarta jugada es solo para arriesgar. Arrancás con 100 puntos.",
        'config' => ['max_moves' => 4, 'first_letters' => 5, 'points_per_letter' => 10, 'points_hint' => 10, 'points_word_miss' => 20, 'min_win_score' => 10],
    ],
    [
        'weekday' => 2, 'code' => 'order', 'name' => 'Ordená', 'emoji' => '🔢',
        'rules_text' => "Ordená los 5 ítems según la consigna. Tenés 3 intentos.\nMandá los números en orden, por ejemplo *31524*.",
        'config' => ['attempts' => 3, 'points' => [100, 70, 40], 'partial_per_position' => 10],
    ],
    [
        'weekday' => 3, 'code' => 'code', 'name' => 'Código oculto', 'emoji' => '🔐',
        'rules_text' => "Descubrí el código de 4 dígitos en 6 intentos. Los dígitos se pueden repetir.\n🟢 lugar correcto · 🟡 está en otro lugar · ⚫ no está (cada dígito del código cuenta una sola vez).",
        'config' => ['digits' => 4, 'max_attempts' => 6, 'allow_repeats' => true, 'points_step' => 15],
    ],
    [
        'weekday' => 4, 'code' => 'whois', 'name' => 'Adiviná quién', 'emoji' => '🕵️',
        'rules_text' => "Adiviná quién es con la menor cantidad de pistas: hay hasta 5.\nMandá un nombre o *PISTA* para destapar la siguiente.",
        'config' => ['clues' => 5, 'points' => [100, 80, 60, 40, 20]],
    ],
    [
        'weekday' => 5, 'code' => 'emoji', 'name' => 'Emojis', 'emoji' => '🎬',
        'rules_text' => "¿Qué película o canción se esconde en los emojis?\nMandá el título o *PISTA* (hay 2).",
        'config' => ['extra_hints' => 2, 'points' => [100, 70, 40]],
    ],
    [
        'weekday' => null, 'code' => 'price', 'name' => '¿Cuánto sale?', 'emoji' => '💸',
        'rules_text' => "Adiviná el precio de 3 productos. Un intento por producto.\nMandá solo el número, por ejemplo *12500* o *12,5k*.",
        'config' => ['products' => 3, 'error_factor' => 200, 'win_threshold' => 60],
    ],
    [
        'weekday' => 6, 'code' => 'series', 'name' => '¿Qué sigue?', 'emoji' => '🔮',
        'rules_text' => "Descubrí la regla de cada serie y mandame *lo que sigue*. Son 3.\n\nEn cada una tenés 2 intentos: si acertás en el primero son 100 puntos. Si le errás o pedís *PISTA*, te doy una ayuda y el segundo vale 50.",
        'config' => ['series' => 3, 'points' => [100, 50], 'win_threshold' => 50],
    ],
    [
        'weekday' => 7, 'code' => 'connections', 'name' => 'Conexiones', 'emoji' => '🧩',
        'rules_text' => "Hay 16 palabras mezcladas: son *4 grupos de 4* que tienen algo en común. Por ejemplo: lunes, martes, jueves y sábado son días de la semana.\n\nEncontrá un grupo y mandame los números de sus 4 palabras, así: *1 3 8 14*\n¿Ya tenés varios? Mandalos juntos, un grupo por renglón, así:\n*5 9 10 14*\n*4 8 11 12*\n*1 2 3 13*\n\n⚠️ Hay palabras que parecen de un grupo y son de otro. Podés errar 3 veces; a la cuarta, perdés.",
        'config' => ['groups' => 4, 'max_errors' => 3, 'points_per_error' => 25],
    ],
    [
        'weekday' => null, 'code' => 'proverb', 'name' => 'Refrán roto', 'emoji' => '🧉',
        'rules_text' => "Te digo un refrán conocido, pero en difícil. ¿Cuál es?\nMandá el refrán (no hace falta que sea exacto) o *PISTA* (hay 2).",
        'config' => ['extra_hints' => 2, 'points' => [100, 70, 40]],
    ],
    [
        'weekday' => null, 'code' => 'lies', 'name' => 'Dos verdades y un verso', 'emoji' => '🤔',
        'rules_text' => "Son 3 rondas. En cada una hay dos datos verdaderos y *un verso*: encontralo.\n\nMandame los tres números juntos, uno por ronda. Por ejemplo: *2 1 3*. Tenés un solo intento.",
        'config' => ['rounds' => 3, 'win_hits' => 2],
    ],
    [
        'weekday' => null, 'code' => 'where', 'name' => '¿Dónde queda?', 'emoji' => '🌍',
        'rules_text' => "Pensé en un país y tenés *6 intentos* para descubrirlo.\n\nMandame un país cualquiera: te digo a cuántos km está el mío y para qué lado ir en el mapa. La distancia va del centro de un país al centro del otro.\n\nCada intento de más resta 15 puntos.",
        'config' => ['max_attempts' => 6, 'points_step' => 15, 'points_hint' => 15, 'min_win_score' => 10],
    ],
];
