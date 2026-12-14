<?php

// Textos por defecto del bot. El seeder los copia a bot_texts; desde ahí se editan en el admin sin deploy.
// Variables entre llaves: {alias}, {score}, {position}, {streak}...
return [
    // Onboarding
    'welcome' => "¡Hola! Soy *Bocho* 🧠 Todos los días te traigo un juego distinto para que le des un ratito al bocho. Sin IA: acá pensás vos. Una partida por día, y el ranking es con todos.\n\nAl seguir aceptás los términos: {terms_url}",
    'how_it_works' => "Así funciona Bocho 🧠\n\n1️⃣ Todos los días a las {release_hour} sale un juego distinto. Lo jugás acá mismo, mandando mensajes.\n2️⃣ Tenés una sola partida por día: pensala bien.\n3️⃣ Sumás de 0 a 100 puntos y entrás al ranking del día y de la semana.\n4️⃣ Si jugás todos los días armás tu racha 🔥\n\n*Los juegos de la semana:*\n{games}\n\nCada juego te explica sus reglas al arrancar, y cuando quieras podés mandar *REGLAS*.",
    // Una línea por juego en {games} de how_it_works.
    'game_tagline.hangman' => 'pedí letras y descubrí la palabra en 4 jugadas',
    'game_tagline.order' => 'ordená 5 cosas según la consigna',
    'game_tagline.code' => 'descubrí el código secreto de 4 dígitos',
    'game_tagline.whois' => 'adiviná el personaje con la menor cantidad de pistas',
    'game_tagline.emoji' => 'adiviná la película o canción escrita con emojis',
    'game_tagline.price' => 'adiviná cuánto salen las cosas',
    'game_tagline.connections' => 'armá 4 grupos de 4 palabras',
    'welcome_nudge' => 'Tocá *Arranco* para empezar 👇',
    'ask_alias' => '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres).',
    'ask_alias_with_profile' => '¿Con qué nombre querés aparecer en el ranking? Escribilo (de 3 a 20 caracteres) o tocá el botón para usar tu nombre de perfil.',
    'alias_invalid_length' => 'El nombre tiene que tener entre 3 y 20 caracteres. Probá con otro.',
    'alias_invalid_chars' => 'Usá solo letras, números, espacios, punto, guion o guion bajo. Probá con otro.',
    'alias_taken' => '*{alias}* ya lo usa otra persona. Probá con otro.',
    'alias_blacklisted' => 'Ese nombre no está permitido. Probá con otro.',
    // Si entró por el link del juego extra de Telegram
    'alias_ok_extra' => '¡Listo, *{alias}*! Tocá el juego extra para arrancar. Con *Jugar* tenés también el juego del día 👇',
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
    // Al terminar va todo en un mensaje: el resultado, result_ranking, after_game y los botones. Aparte, el texto para reenviar.
    'result_ranking' => "🏆 *Ranking de hoy*\n{rows}",
    // after_game va si el texto para reenviar sale aparte (se elige en Configuración); si no, after_game_link.
    'after_game_link' => '🙌 Desafiá a tus amigos: {link}',
    'after_game' => 'Reenviá el mensaje de abajo a tu grupo y desafiá a tus amigos 👇',
    'share_brand' => 'Bocho · Usá el bocho.',
    'share_link' => 'Jugá vos también 👉 {link}',
    'answer_accepted' => '✅ Revisamos el desafío de hoy: *{answer}* también era válida. Tu partida cuenta como ganada con *{score} puntos*.',
    'invite' => "Reenviá este link para invitar gente. Cada uno que se sume queda como tu referido 🙌\n\n{link}",
    // Seguir en Telegram con la misma cuenta. {link} en telegram_link es personal y sirve una sola vez.
    'telegram_link' => "📲 Tocá tu link y después *Iniciar*. Seguís en Telegram con el mismo nombre, tu racha y tus puntos.\n\n🎮 Ahí vamos a ir sumando más juegos diarios.\n\n{link}\n\n⚠️ Es solo tuyo: no lo reenvíes.",
    // Va al final del aviso y del resultado en WhatsApp.
    'telegram_teaser' => '🎮 En Telegram se vienen más juegos diarios.',
    'telegram_ranking' => "🏆 El top 10 de hoy y el de la semana te esperan en Telegram. Tocá tu link y después *Iniciar*: entrás con el mismo nombre, tu racha y tus puntos.\n\n🎮 Ahí vamos a ir sumando más juegos diarios.\n\n{link}\n\n⚠️ Es solo tuyo: no lo reenvíes.",
    'telegram_linked' => '¡Listo, *{alias}*! Ya estás en Telegram con tu racha y tus puntos. Desde ahora te aviso por acá cuando sale cada juego 🔔',
    'telegram_already' => 'Tu cuenta ya está en Telegram 👉 {link}',
    'telegram_expired' => "Ese link ya se usó o no es válido.\n\nSi jugás por WhatsApp, mandá *TELEGRAM* allá y te paso uno nuevo. Si es tu primera vez, mandá *JUGAR*.",
    // Foto flash, el extra de Telegram
    // Aviso que se manda a mano desde el admin, solo por Telegram
    'photo_notice' => "🎮 ¡Hay juego extra en Telegram!\n\n📸 *Foto flash*: mirás una foto una sola vez y te pregunto qué te acordás.\n\nPara no recibir más avisos, escribí *AVISOS NO*.",
    'photo_intro' => "📸 *Foto flash*\n\nTe muestro una foto *una sola vez*. Mirala bien: cuando toques *Ya la vi* desaparece y te hago {questions} preguntas.\n\n⏱️ Tenés {seconds} segundos. Cada segundo de más resta {penalty} puntos.\n⭐ Cada acierto suma {points}. Cuenta para el *ranking de Telegram*.",
    'photo_caption' => '👀 ¡Mirala bien!',
    'photo_gone' => '🫥 ¡Listo, ya no está!',
    'photo_gone_late' => '🫥 ¡Listo, ya no está! Te pasaste del tiempo: −{penalty} puntos.',
    'photo_question' => '*{n}/{total}* {question}',
    'photo_right' => '✅ ¡Bien!',
    'photo_wrong' => '❌ No: *{answer}*.',
    'photo_finished' => "📸 *Foto flash*: {hits} de {questions}\n⭐ {score} puntos{penalty_line}\n👥 Promedio de hoy: {average}\n\nMañana hay otro juego 👀",
    'photo_penalty' => ' (−{penalty} por el tiempo)',
    'photo_played' => 'Ya jugaste esta foto: {score} puntos. Solo se ve una vez 😉',
    'photo_none' => 'Hoy no toca Foto flash: hay otro juego extra 👇',
    'photo_failed' => 'No pude mandarte la foto 😅 Probá de nuevo con /foto.',
    // Buscaminas, el otro extra de Telegram
    'mines_notice' => "🎮 ¡Hay juego extra en Telegram!\n\n💣 *Buscaminas*: encontrá las minas sin tocar ninguna. Se puede resolver entero pensando, sin adivinar.\n\nPara no recibir más avisos, escribí *AVISOS NO*.",
    'mines_board' => "💣 *Buscaminas*\n\nAbrí todas las casillas sin tocar una mina. Cada número dice cuántas minas tiene alrededor, también en diagonal. Siempre se puede deducir: no hace falta adivinar.\n\nCon el botón de abajo cambiás entre abrir y marcar.\n\n🚩 {flags} de {mines} minas marcadas",
    'mines_board_done' => '💣 *Buscaminas*',
    'mines_mode_open' => '⛏️ Abriendo · tocá para marcar',
    'mines_mode_flag' => '🚩 Marcando · tocá para abrir',
    'mines_won' => "🏆 ¡Lo limpiaste entero!\n⭐ {score} puntos\n\nMañana hay otro juego 👀",
    'mines_lost' => "💥 ¡Era una mina! Abriste {opened} de {total} casillas.\n⭐ {score} puntos\n\nMañana hay otro juego 👀",
    'mines_played' => 'Ya jugaste el Buscaminas de hoy: {score} puntos. Mañana hay otro juego 👀',
    'mines_none' => 'Hoy no toca Buscaminas: hay otro juego extra 👇',
    // Apagá las luces, otro extra de Telegram
    'lights_notice' => "🎮 ¡Hay juego extra en Telegram!\n\n💡 *Apagá las luces*: cada toque cambia esa luz y las vecinas. ¿En cuántos toques las apagás todas?\n\nPara no recibir más avisos, escribí *AVISOS NO*.",
    'lights_board' => "💡 *Apagá las luces*\n\nCada toque cambia *esa luz y las de arriba, abajo, izquierda y derecha*: las prendidas se apagan y las apagadas se prenden. Apagalas todas.\n\n🎯 Se puede en {min} toques. Cada uno de más resta {penalty} puntos.\n👆 Llevás: {taps}",
    'lights_board_done' => '💡 *Apagá las luces*',
    'lights_restart' => '🔄 Volver a empezar',
    'lights_won_perfect' => "🏆 ¡Perfecto! Las apagaste en {taps} toques, el mínimo.\n⭐ {score} puntos\n\nMañana hay otro juego 👀",
    'lights_won' => "🌙 ¡Las apagaste todas en {taps} toques! Se podía en {min}.\n⭐ {score} puntos\n\nMañana hay otro juego 👀",
    'lights_played' => 'Ya jugaste Apagá las luces hoy: {score} puntos. Mañana hay otro juego 👀',
    'lights_none' => 'Hoy no toca Apagá las luces: hay otro juego extra 👇',
    'extras_help' => '🎮 *EXTRA*: el juego extra de hoy, solo en Telegram'."\n".'🏆 *RANKING TELEGRAM*: el ranking de los juegos de acá',
    // Ranking de Telegram: suma los juegos que están solo ahí
    'extras_ranking' => "🎮 *Ranking de Telegram*\nSuma los juegos que están solo acá.\n\n*Hoy*\n{today}\n\n*Semana* ({from} al {to})\n{week}",
    'extras_ranking_nobody' => 'Todavía no jugó nadie.',
    'extras_ranking_empty' => "🎮 *Ranking de Telegram*\nSuma los juegos que están solo acá.\n\nTodavía nadie sumó puntos esta semana. ¡Sé el primero!",
    'extras_ranking_finished' => "🎮 *Ranking de Telegram de hoy*\n{rows}",
    'rules_header' => '*{game}* {emoji}',

    // Botones (títulos de hasta 20 caracteres)
    'btn_start' => 'Arranco',
    'btn_how' => 'Cómo funciona',
    'btn_play' => 'Jugar',
    'btn_ranking' => 'Ranking',
    'btn_help' => 'Ayuda',
    'btn_invite' => 'Invitar',
    'btn_ranking_telegram' => 'Ranking en Telegram',
    'btn_photo' => '📸 Foto flash',
    'btn_mines' => '💣 Buscaminas',
    'btn_lights' => '💡 Apagá las luces',
    'btn_photo_show' => 'Ver la foto',
    'btn_photo_seen' => 'Ya la vi',
    'btn_extras_ranking' => 'Ranking de Telegram',
    'btn_telegram' => 'Seguir en Telegram',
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
    'hangman.word' => "🔤 Categoría: *{category}* ({letters} letras)\n\n{board}{asked}",
    'hangman.asked' => 'Ya pediste: {letters}',
    // Qué puede hacer ahora: al empezar, con pista disponible, sin pista y en la última jugada.
    'hangman.next_first' => '👉 Empezá: mandame *5 letras juntas*, por ejemplo *A E O R S*',
    'hangman.next_hint' => "🎯 Te quedan {left} jugadas. Si la sacás ahora: *{points} puntos*.\n👉 Mandá la palabra, más letras separadas por espacios (−10 cada una) o *PISTA* (−10).",
    'hangman.next' => "🎯 Te quedan {left} jugadas. Si la sacás ahora: *{points} puntos*.\n👉 Mandá la palabra o más letras separadas por espacios (−10 cada una).",
    'hangman.next_last' => "⚠️ Es tu *última jugada*. Si la sacás: *{points} puntos*.\n👉 Arriesgá la palabra.",
    'hangman.found' => '✅ Están: *{letters}*',
    'hangman.missing' => '❌ No están: {letters}',
    'hangman.word_wrong' => '❌ No es *{guess}* (−20).',
    'hangman.clue' => '💡 Pista: {hint}',
    // Respuestas que no gastan jugada.
    'hangman.first_invalid' => 'Primero mandame *5 letras distintas* en un solo mensaje, por ejemplo *A E O R S*. (Esto no te gastó una jugada.)',
    'hangman.format' => 'Mandá la palabra completa, o letras separadas por espacios, por ejemplo *M T*. (Esto no te gastó una jugada.)',
    'hangman.asked_before' => 'Eso ya lo pediste. Mandá otras letras o arriesgá la palabra. (Esto no te gastó una jugada.)',
    'hangman.word_length' => '*{guess}* tiene {letters} letras y la palabra tiene {total}. Si querías pedir letras, separalas con espacios, por ejemplo *M T*. (Esto no te gastó una jugada.)',
    'hangman.word_before' => 'Ya probaste *{guess}*. Mandá otra. (Esto no te gastó una jugada.)',
    'hangman.only_word' => 'Es tu última jugada: solo podés *arriesgar la palabra*. ¡A jugársela! 💪',
    'hangman.no_hint' => 'Este desafío no tiene pista 🤷',
    'hangman.hint_used' => '💡 La pista era: {hint}',
    'hangman.won' => '🎉 ¡La palabra era *{word}*!',
    'hangman.lost' => '💀 Te quedaste sin intentos. La palabra era *{word}*.',
    'hangman.share_moves' => 'Palabra oculta #{number} 🔤 {result} {mark}',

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
