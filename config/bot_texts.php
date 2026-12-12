<?php

// Textos por defecto del bot. El seeder los copia a bot_texts; desde ahí se editan en el admin sin deploy.
// Variables entre llaves: {alias}, {score}, {position}, {streak}...
return [
    // Onboarding
    'welcome' => "¡Hola! Soy *Bocho* 🧠 Todos los días te traigo un juego distinto para que le des un ratito al bocho. Sin IA: acá pensás vos. Una partida por día, y el ranking es con todos.\n\nAl seguir aceptás los términos: {terms_url}",
    'how_it_works' => "Así funciona Bocho 🧠\n\n1️⃣ Todos los días a las {release_hour} sale un juego distinto. Lo jugás acá mismo, mandando mensajes.\n2️⃣ Tenés una sola partida por día: pensala bien.\n3️⃣ Sumás de 0 a 100 puntos y entrás al ranking del día y de la semana.\n4️⃣ Si jugás todos los días armás tu racha 🔥\n\n*Los juegos de la semana:*\n{games}\n\nCada juego te explica sus reglas al arrancar, y cuando quieras podés mandar *REGLAS*.",
    // Una línea por juego en {games} de how_it_works.
    'game_tagline.hangman' => 'adiviná la palabra letra por letra',
    'game_tagline.order' => 'ordená 5 cosas según la consigna',
    'game_tagline.code' => 'descubrí el código secreto de 4 dígitos',
    'game_tagline.whois' => 'adiviná el personaje con la menor cantidad de pistas',
    'game_tagline.emoji' => 'adiviná la película o canción escrita con emojis',
    'game_tagline.price' => 'adiviná cuánto salen las cosas',
    'game_tagline.connections' => 'armá 4 grupos de 4 palabras',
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
    'streak' => "🔥 Racha actual: {current} {current_days}\n🥇 Mejor racha: {best} {best_days}",
    'coming_soon' => 'Eso está llegando muy pronto 🛠️ Por ahora: *JUGAR*.',
    'results_on' => 'Listo, vas a recibir el resumen de resultados del día 📊',
    'notices_on' => 'Listo, te avisamos cuando salga cada juego 🔔',
    'notices_off' => 'Listo, no te avisamos más cuando sale el juego. Si querés los avisos de vuelta, escribí *AVISOS SI*.',
    // Aviso diario a la hora de salida. {streak_line} es daily_notice_streak, o nada si no tiene racha.
    'daily_notice' => "🔔 ¡Salió el juego de hoy!\n\n{emoji} *{game}*: {tagline}{streak_line}\n\nPara no recibir más este aviso, escribí *AVISOS NO*.",
    'daily_notice_streak' => "\n\n🔥 Llevás {streak} {streak_days} de racha: no la cortes.",
    'results_off' => 'Listo, no te mandamos más el resumen del día. Si lo querés de vuelta, escribí *RESULTADOS SI*.',

    // Partida
    'no_challenge' => 'Todavía no hay juego disponible para hoy 😅 Probá en un rato.',
    'already_played' => "Ya jugaste el {game} de hoy: {score} puntos, puesto #{position} de {players}.\n\nEl próximo juego sale en {next_in} ⏳",
    'quiet_until_next' => 'Por hoy ya está 🙌 El próximo juego sale en {next_in}. Hasta entonces me quedo calladito para no llenarte el chat 🤐',
    'resume' => 'Seguís con tu partida de hoy 👇',
    'menu_from_game' => 'Pausaste la partida. Mandá *JUGAR* para retomarla cuando quieras.',
    'day_changed' => 'Se terminó el día de esa partida y quedó sin completar. ¡Ya salió el juego nuevo!',
    'result_won' => "🎉 ¡Ganaste!\n\n⭐ {score} puntos\n🏅 Puesto #{position} de {players}\n🔥 Racha: {streak} {streak_days}",
    'result_lost' => "😬 Esta vez no salió.\n\n⭐ {score} puntos\n🏅 Puesto #{position} de {players}\n🔥 Racha: {streak} {streak_days}",
    'after_game' => 'Compartí el resultado en tu grupo y desafiá a tus amigos 👆',
    'share_brand' => 'Bocho · Usá el bocho.',
    'share_link' => 'Jugá vos también 👉 {link}',
    'answer_accepted' => '✅ Revisamos el desafío de hoy: *{answer}* también era válida. Tu partida cuenta como ganada con *{score} puntos*.',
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
    'btn_week' => 'Semana',

    // Rankings
    'ranking_row' => '{medal} {alias} · {score}',
    'ranking_daily' => "🥇 *Ranking de hoy* · {game} #{number}\n\n{rows}\n\n{me}",
    'ranking_daily_empty' => "🥇 *Ranking de hoy* · {game} #{number}\n\nTodavía nadie terminó el juego de hoy. ¡Sé el primero! Mandá *JUGAR*.",
    'ranking_me_daily' => 'Tu puesto: #{position} de {players} con {score} puntos.',
    'ranking_me_not_played' => 'Todavía no jugaste hoy. Mandá *JUGAR* 🎯',
    'ranking_weekly' => "📅 *Ranking de la semana* ({from} al {to})\n\n{rows}\n\n{me}",
    'ranking_weekly_empty' => "📅 *Ranking de la semana* ({from} al {to})\n\nTodavía nadie sumó puntos esta semana. Mandá *JUGAR*.",
    'ranking_me_weekly' => 'Tu puesto: #{position} de {players} con {points} puntos (máximo {max}).',
    'ranking_me_weekly_none' => 'Esta semana todavía no sumaste puntos. Mandá *JUGAR* 🎯',

    // Resumen diario de resultados (21:00). No incluye la solución: el desafío sigue abierto.
    'results_summary' => "📊 *Resultados de hoy* · {game} #{number}\n👥 Jugaron {players} · {win_pct}% ganó\n\n*Top 5*\n{top}\n\n⭐ Vos: puesto #{position} con {score} puntos\n🔥 Racha: {streak} {streak_days}\n📅 Semana: puesto #{week_position} de {week_players}{leagues}\n\nMañana: {tomorrow}\n\nUsá el bocho.\n\nPara no recibir más este resumen, escribí *RESULTADOS NO*.",
    'results_league_line' => '👥 {league}: puesto #{position} de {players}',
    'results_tomorrow_unknown' => 'sorpresa 🎁',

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

    // Ordená (order)
    'order.invalid' => 'Mandá los 5 números en el orden que creas correcto, sin repetir. Por ejemplo: *31524*.',
    'order.remaining' => 'Te quedan {left} intentos. 🟩 = en su lugar.',
    'order.won' => '🎉 ¡Perfecto! Lo ordenaste en el intento {attempt}.',
    'order.lost' => '😬 Se terminaron los intentos.',
    'order.solution' => "El orden correcto era:\n{solution}",
    'order.share' => 'Ordená #{number} 🔢 {result}',

    // Código oculto (code)
    'code.status' => '🔢 Intentos: {used}/{max}. Mandá 4 dígitos (se pueden repetir).',
    'code.status_unique' => '🔢 Intentos: {used}/{max}. Mandá 4 dígitos distintos.',
    'code.invalid' => 'Mandá *4 dígitos* del 0 al 9, por ejemplo *1123*.',
    'code.invalid_unique' => 'Mandá *4 dígitos distintos*, por ejemplo *1234*.',
    'code.repeated' => 'Ya probaste *{guess}*. Probá con otro.',
    'code.won' => '🎉 ¡Lo descubriste! El código era *{secret}*.',
    'code.lost' => '💀 Se terminaron los intentos. El código era *{secret}*.',
    'code.share' => 'Código #{number} 🔐 {result}',

    // Adiviná quién (whois)
    'whois.board' => "🕵️ *{category}*\n\n{clues}\n\n¿Quién es? Mandá un nombre o *PISTA* (quedan {left}).",
    'whois.invalid' => 'Mandá un nombre o *PISTA*.',
    'whois.miss' => '❌ No es. Se destapa otra pista.',
    'whois.no_more_hints' => 'Ya están todas las pistas a la vista. ¡Arriesgá!',
    'whois.won' => '🎉 ¡Sí! Era *{answer}*.',
    'whois.lost' => '💀 No salió. Era *{answer}*.',
    'whois.share' => 'Adiviná quién #{number} 🕵️ pista {clue}/{total} {mark}',

    // Emojis (emoji)
    'emoji.board' => "{emojis}\n\n🎬 *{category}*{hints}\n\nMandá el título o *PISTA* (quedan {left}).",
    'emoji.invalid' => 'Mandá el título o *PISTA*.',
    'emoji.miss' => '❌ No es. Te damos una pista.',
    'emoji.no_more_hints' => 'Ya usaste las 2 pistas. ¡Arriesgá!',
    'emoji.won' => '🎉 ¡Sí! Era *{answer}*.',
    'emoji.lost' => '💀 No salió. Era *{answer}*.',
    'emoji.share' => 'Emojis #{number} 🎬 {hints} {mark}',

    // ¿Cuánto sale? (price)
    'price.product' => "🛒 Producto {n}/{total}: *{name}*\n{detail}\n\n¿Cuánto sale? Mandá solo el número.",
    'price.invalid' => 'Mandá solo el número, por ejemplo *12500*, *12.500* o *12,5k*.',
    'price.result' => "{mark} Sale *{price}* (dijiste {guess}).\nTe erraste por {error}% → *{points} puntos*.",
    'price.won' => '🎉 ¡Buen ojo! Promedio: {score} puntos.',
    'price.lost' => '😬 Promedio: {score} puntos. Para ganar hacían falta {threshold}.',
    'price.share' => '¿Cuánto sale? #{number} 💸 {score} pts {marks}',

    // Conexiones (connections)
    'connections.lives' => "❤️ Errores restantes: {lives}\n👉 Mandá los 4 números de un grupo, o varios grupos, uno por renglón.",
    'connections.invalid' => "Así no lo puedo leer (no cuenta como error). Cada grupo son *4 números distintos* de las palabras que quedan, por ejemplo: *{example}*\nSi mandás varios grupos, poné uno por renglón y no repitas números.",
    'connections.repeated' => 'Esa combinación ya la probaste: no cuenta como error. Probá otra.',
    'connections.almost' => '❌ Casi: 3 de 4.',
    'connections.miss' => '❌ No.',
    'connections.implied' => '❌ Tampoco, pero este no cuenta como error.',
    'connections.won' => '🎉 ¡Armaste los {groups} grupos!',
    'connections.lost' => '💀 Se terminaron los errores. Los grupos eran:',
    'connections.share' => 'Conexiones #{number} 🧩',
];
