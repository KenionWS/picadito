<?php

// Textos por defecto del bot. El seeder los copia a bot_texts; desde ahí se editan en el admin sin deploy.
// Variables entre llaves: {alias}, {score}, {position}, {streak}...
return [
    // Onboarding
    'welcome' => "¡Hola! 👋 Esto es *Picadito*: un juego distinto cada día, por WhatsApp.\n\n🗓️ Todos juegan el mismo desafío y se comparan los puntajes.\n🎯 Una partida por día.\n\nAl seguir aceptás los términos: {terms_url}",
    'how_it_works' => "Así funciona:\n\n1️⃣ Cada día a las {release_hour} sale un juego nuevo.\n2️⃣ Lo jugás una vez, acá mismo.\n3️⃣ Sumás de 0 a 100 puntos y entrás al ranking del día y de la semana.\n4️⃣ Si jugás todos los días armás tu racha 🔥\n\n{schedule}",
    'welcome_nudge' => 'Tocá *Arranco* para empezar 👇',
    'ask_alias' => '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres).',
    'ask_alias_with_profile' => '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres) o tocá el botón para usar tu nombre de WhatsApp.',
    'alias_invalid_length' => 'El nombre tiene que tener entre 3 y 20 caracteres. Probá con otro.',
    'alias_invalid_chars' => 'Usá solo letras, números, espacios, punto, guion o guion bajo. Probá con otro.',
    'alias_taken' => '*{alias}* ya lo usa otra persona. Probá con otro.',
    'alias_blacklisted' => 'Ese nombre no está permitido. Probá con otro.',
    'alias_ok' => '¡Listo, *{alias}*! Arrancamos con el juego de hoy 👇',

    // Comandos generales
    'menu' => '¿Qué querés hacer?',
    'help' => "Comandos:\n• *JUGAR*: el juego del día\n• *RANKING*: el top del día\n• *SEMANA*: el top de la semana\n• *RACHA*: tus días seguidos\n• *LIGAS*: tus ligas privadas\n• *REGLAS*: cómo se juega el de hoy\n• *MENU*: salir de la partida (la retomás después)\n• *BAJA*: dejar de recibir mensajes\n\n{schedule}",
    'schedule_header' => 'Juego de cada día:',
    'unknown_input' => 'No te entendí 🤔 Elegí una opción:',
    'only_text' => 'Por ahora solo entiendo texto ✍️',
    'unsubscribed' => 'Listo, te diste de baja. No te vamos a escribir más. Si querés volver, mandá *ALTA*.',
    'resubscribed' => '¡Qué bueno que volviste! Mandá *JUGAR* para el juego de hoy.',
    'streak' => "🔥 Racha actual: {current} {current_days}\n🏆 Mejor racha: {best} {best_days}",
    'coming_soon' => 'Eso está llegando muy pronto 🛠️ Por ahora: *JUGAR*.',
    'results_on' => 'Listo, vas a recibir el resumen de resultados del día 📊',
    'results_off' => 'Listo, no te mandamos más el resumen del día. Si lo querés de vuelta, escribí *RESULTADOS SI*.',

    // Partida
    'no_challenge' => 'Todavía no hay juego disponible para hoy 😅 Probá en un rato.',
    'already_played' => "Ya jugaste el {game} de hoy: {score} puntos, puesto #{position} de {players}.\n\nEl próximo juego sale en {next_in} ⏳",
    'resume' => 'Seguís con tu partida de hoy 👇',
    'menu_from_game' => 'Pausaste la partida. Mandá *JUGAR* para retomarla cuando quieras.',
    'day_changed' => 'Se terminó el día de esa partida y quedó sin completar. ¡Ya salió el juego nuevo!',
    'result_won' => "🎉 ¡Ganaste!\n\n⭐ {score} puntos\n🏅 Puesto #{position} de {players}\n🔥 Racha: {streak} {streak_days}",
    'result_lost' => "😬 Esta vez no salió.\n\n⭐ {score} puntos\n🏅 Puesto #{position} de {players}\n🔥 Racha: {streak} {streak_days}",
    'after_game' => 'Compartí el resultado en tu grupo y desafiá a tus amigos 👆',
    'share_link' => '¿Te animás? 👉 {link}',
    'invite' => "Reenviá este link para invitar gente. Cada uno que se sume queda como tu referido 🙌\n\n{link}",
    'rules_header' => '*{game}* {emoji}',

    // Botones (títulos de hasta 20 caracteres)
    'btn_start' => 'Arranco',
    'btn_how' => 'Cómo funciona',
    'btn_play' => 'Jugar',
    'btn_ranking' => 'Ranking',
    'btn_help' => 'Ayuda',
    'btn_leagues' => 'Mis ligas',
    'btn_invite' => 'Invitar',

    // Palabra oculta (hangman)
    'hangman.board' => "{board}\n\n🔤 Categoría: {category}\n❌ Letras usadas: {wrong}\n❤️ Errores restantes: {lives}",
    'hangman.invalid' => 'Mandá *una letra* o arriesgá la palabra completa. Si querés una ayuda, escribí *PISTA*.',
    'hangman.repeated' => 'Ya probaste la *{letter}*. Elegí otra.',
    'hangman.hit' => '✅ ¡Sí! La *{letter}* está.',
    'hangman.miss' => '❌ La *{letter}* no está.',
    'hangman.word_miss' => '❌ No es *{guess}*. Arriesgar mal cuenta doble.',
    'hangman.hint' => '💡 Pista: {hint} (te cuesta {cost} error)',
    'hangman.no_hint' => 'Este desafío no tiene pista 🤷',
    'hangman.hint_no_lives' => 'No te quedan errores para pagar la pista. ¡A jugársela! 💪',
    'hangman.hint_used' => '💡 La pista era: {hint}',
    'hangman.won' => '🎉 ¡La palabra era *{word}*!',
    'hangman.lost' => '💀 Te quedaste sin intentos. La palabra era *{word}*.',
    'hangman.share' => 'Palabra oculta #{number} 🔤 {errors} {errors_word} {mark}',
];
