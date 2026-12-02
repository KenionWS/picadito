# Picadito — Spec técnica

2026-12-01 · Gastón

![Logo de Picadito](brand/icon.svg)

**Picadito** es un bot de WhatsApp con un juego distinto cada día. Los archivos del logo van en `/brand` del repo: `icon.svg` (para la foto de perfil del número de WhatsApp y el favicon del admin), `logo-light.svg`, `logo-dark.svg` y sus versiones transparentes. La tipografía es Archivo Black, ya convertida a trazos en los SVG.

| Color | Hex | Uso |
|---|---|---|
| Naranja potrero | `#FF6B2C` | Ícono, botones y acentos del admin |
| Noche | `#16202A` | Texto y fondo oscuro |
| Crema | `#FFF4E6` | Fondo claro y fichas de la p del ícono |
| Verde | `#2BB673` | Acierto (punto de la primera i y ficha del ícono) |
| Amarillo | `#FFC531` | Casi (punto de la segunda i y ficha del ícono) |

## 1. Producto y alcance del MVP

Bot de WhatsApp con un juego distinto para cada día de la semana. Cada usuario juega una vez por día y todos reciben el mismo desafío, así los puntajes se pueden comparar. El objetivo del MVP es medir si la gente vuelve sola todos los días.

**Entra en el MVP**

- 7 juegos en calendario semanal fijo (un juego por día de la semana).
- 1 partida por usuario por día de juego, que se puede retomar si queda a medias.
- Puntaje normalizado de 0 a 100 en todos los juegos.
- Ranking diario, ranking semanal y ligas privadas con código de invitación.
- Rachas de días seguidos jugando.
- Texto de resultado para compartir, con link `wa.me` que arranca el juego.
- Panel admin: conversaciones, contenido de los juegos, calendario, correcciones del desafío del día, usuarios, textos del bot y métricas.
- Simulador de chat en el admin para probar sin WhatsApp.

**Queda afuera del MVP**

- Cupones, sponsors y premios.
- Notificaciones salientes pagas (plantillas de marketing). Todo el flujo lo inicia el usuario.
- Multi-idioma y multi-país.

**Glosario**

- **Día de juego:** el período entre dos horarios de salida (por defecto 08:00 a 07:59 del día siguiente, hora de Buenos Aires).
- **Desafío:** la instancia del juego para un día de juego, con su número correlativo (#1, #2…).
- **Partida (play):** el intento de un usuario sobre un desafío.
- **Contenido:** el ítem del banco que alimenta un desafío (una palabra, 5 preguntas, un personaje…).

## 2. Stack y arquitectura

PHP 8.2+ con MySQL 8 y la WhatsApp Cloud API de Meta. El framework queda abierto: Laravel 11 es la opción sugerida por colas, scheduler y migraciones, salvo que convenga reusar la base de Bot2B.

**Componentes**

1. **Webhook** `GET/POST /webhook/whatsapp`: verifica el token (GET), valida la firma `X-Hub-Signature-256` (POST), guarda el mensaje crudo en `messages` y responde 200 en menos de 1 s. El procesamiento va a la cola.
2. **Worker (cola):** toma el mensaje, resuelve el usuario y su estado de sesión, y lo pasa al Router.
3. **Router:** decide si el input es un comando (JUGAR, RANKING, LIGA…), una jugada de una partida en curso o algo no reconocido.
4. **GameEngine:** carga el desafío del día, la partida del usuario y el módulo del juego; llama al módulo, persiste estado, jugadas y puntaje.
5. **Módulos de juego:** uno por juego, todos con la misma interfaz (sección 5).
6. **Sender:** arma y manda mensajes por Cloud API (texto, botones, listas) y loguea cada saliente en `messages`. Actualiza el estado (sent, delivered, read, failed) con los webhooks de status.
7. **Scheduler (cron):** publica el desafío del día, cierra el anterior, calcula métricas y avisa si falta contenido (sección 8).
8. **Panel admin:** web con login, sobre la misma base (sección 7).
9. **Simulador:** endpoint interno que recibe texto y devuelve las respuestas del bot usando el mismo Router y GameEngine, sin pasar por WhatsApp.

**Reglas de diseño**

- Idempotencia: `wa_message_id` único en `messages`. Si Meta reenvía un webhook, se ignora.
- Un usuario se procesa de a un mensaje por vez (lock por `user_id`) para que dos jugadas seguidas no pisen el estado.
- Todo el contenido y los textos del bot salen de la base, editables desde el admin. Nada hardcodeado salvo la lógica.
- Zona horaria única: `America/Argentina/Buenos_Aires`. El día de juego se calcula como `DATE(now - release_hour)`.
- Credenciales (token de Meta, app secret, phone number id) en `.env`, nunca en la base.

## 3. Calendario y puntaje

Cada día de la semana tiene un juego fijo y cada juego devuelve de 0 a 100 puntos. El calendario y los parámetros (intentos, puntos por paso) se editan desde el admin. Los valores de abajo son los iniciales.

| Día | Juego (code) | Mecánica | Puntaje | Gana si |
|---|---|---|---|---|
| Lunes | Palabra oculta (`hangman`) | Adivinar letras, 6 errores permitidos | 100 − 10 × errores (mín. 40); 0 si pierde | adivina la palabra |
| Martes | Ordená (`order`) | 5 ítems para ordenar por un criterio (año, tamaño, precio…), 3 intentos con feedback por posición | 100 / 70 / 40 según el intento; si no lo resuelve, 10 por posición correcta en el último intento | lo ordena bien |
| Miércoles | Código oculto (`code`) | 4 dígitos sin repetir, 8 intentos, pistas 🟢/🟡/⚫ | 100 − 10 × (intentos − 1); 0 si pierde | descubre el código |
| Jueves | Adiviná quién (`whois`) | Hasta 5 pistas que se destapan, 1 respuesta por pista | 100 / 80 / 60 / 40 / 20 según pista; 0 si pierde | acierta |
| Viernes | Emojis (`emoji`) | Película o canción en emojis, 2 pistas extra | 100 / 70 / 40; 0 si pierde | acierta |
| Sábado | ¿Cuánto sale? (`price`) | 3 productos con precio real, 1 intento por producto | Promedio de los 3: cada uno max(0, 100 − 200 × error%) | promedio ≥ 60 |
| Domingo | Conexiones (`connections`) | 12 palabras para armar 3 grupos de 4; 3 errores permitidos, el cuarto pierde | 100 − 25 × errores; 0 si pierde | arma los 3 grupos |

**Reglas comunes**

- El tiempo no puntúa: la latencia de WhatsApp varía entre usuarios. El desempate del ranking diario es `finished_at` (terminó antes, va arriba).
- Ranking semanal: suma de lunes a domingo (máximo 700). Cuenta partidas terminadas.
- Racha: días de juego consecutivos con una partida terminada, gane o pierda. Si el admin anula un desafío, ese día no corta rachas.
- Una partida que queda `in_progress` al cerrar el día pasa a `abandoned` con 0 puntos y no suma racha.
- Override por fecha: el admin puede asignar otro juego a una fecha puntual (por ejemplo, un especial de feriado).

## 4. Modelo de datos

Son 19 tablas en MySQL 8 (utf8mb4, InnoDB). El estado de cada juego vive en JSON, así agregar un juego nuevo no requiere migraciones. Las claves de diseño son: `plays` es única por usuario y desafío, `messages` guarda todo lo que el admin ve en Conversaciones y `content_items` es el banco que se carga desde el admin.

```sql
-- Usuarios y sesión
CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  wa_id VARCHAR(32) NOT NULL UNIQUE,            -- id de WhatsApp (teléfono)
  profile_name VARCHAR(100) NULL,               -- nombre de perfil de WhatsApp
  alias VARCHAR(30) NULL UNIQUE,                -- nombre público en rankings
  status ENUM('onboarding','active','paused','blocked','unsubscribed') NOT NULL DEFAULT 'onboarding',
  bot_paused TINYINT(1) NOT NULL DEFAULT 0,     -- handoff: el admin atiende a mano
  current_streak INT NOT NULL DEFAULT 0,
  best_streak INT NOT NULL DEFAULT 0,
  last_played_day DATE NULL,
  notify_results TINYINT(1) NOT NULL DEFAULT 1, -- recibe el resumen diario (RESULTADOS NO lo apaga)
  referral_code VARCHAR(12) NOT NULL UNIQUE,
  referred_by_user_id BIGINT UNSIGNED NULL,
  accepted_terms_at DATETIME NULL,
  last_inbound_at DATETIME NULL,                -- para la ventana de 24 h
  created_at DATETIME NOT NULL,
  FOREIGN KEY (referred_by_user_id) REFERENCES users(id)
);

CREATE TABLE user_sessions (
  user_id BIGINT UNSIGNED PRIMARY KEY,
  state VARCHAR(40) NOT NULL DEFAULT 'idle',    -- idle, in_game, setting_alias, creating_league...
  context JSON NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Juegos, calendario y contenido
CREATE TABLE game_types (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,             -- hangman, order, code, whois, emoji, price, connections
  name VARCHAR(60) NOT NULL,
  emoji VARCHAR(8) NULL,
  rules_text TEXT NOT NULL,                     -- reglas en 2 líneas, editable
  config JSON NOT NULL,                         -- intentos, puntos, etc.
  is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE schedule_weekly (
  weekday TINYINT UNSIGNED PRIMARY KEY,         -- 1 = lunes ... 7 = domingo
  game_type_id SMALLINT UNSIGNED NOT NULL,
  FOREIGN KEY (game_type_id) REFERENCES game_types(id)
);

CREATE TABLE schedule_overrides (
  game_day DATE PRIMARY KEY,
  game_type_id SMALLINT UNSIGNED NOT NULL,
  note VARCHAR(200) NULL,
  FOREIGN KEY (game_type_id) REFERENCES game_types(id)
);

CREATE TABLE content_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_type_id SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,                        -- esquema por juego (sección 5)
  difficulty TINYINT UNSIGNED NOT NULL DEFAULT 2, -- 1 fácil, 2 media, 3 difícil
  tags VARCHAR(200) NULL,
  status ENUM('draft','approved','scheduled','used','archived') NOT NULL DEFAULT 'draft',
  fingerprint VARCHAR(64) NOT NULL,             -- hash normalizado, evita repetir contenido
  created_by_admin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_game_fp (game_type_id, fingerprint)
);

CREATE TABLE daily_challenges (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_day DATE NOT NULL UNIQUE,
  number INT UNSIGNED NOT NULL UNIQUE,          -- #142 en el texto compartible
  game_type_id SMALLINT UNSIGNED NOT NULL,
  content_item_id BIGINT UNSIGNED NOT NULL,
  snapshot JSON NOT NULL,                       -- copia del contenido y config al publicar
  status ENUM('scheduled','live','closed','voided') NOT NULL DEFAULT 'scheduled',
  published_at DATETIME NULL,
  closed_at DATETIME NULL,
  FOREIGN KEY (game_type_id) REFERENCES game_types(id),
  FOREIGN KEY (content_item_id) REFERENCES content_items(id)
);

-- Partidas
CREATE TABLE plays (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  daily_challenge_id BIGINT UNSIGNED NOT NULL,
  status ENUM('in_progress','won','lost','abandoned','voided') NOT NULL DEFAULT 'in_progress',
  state JSON NOT NULL,                          -- estado propio del módulo
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  hints_used INT UNSIGNED NOT NULL DEFAULT 0,
  score TINYINT UNSIGNED NULL,
  share_text TEXT NULL,
  started_at DATETIME NOT NULL,
  finished_at DATETIME NULL,
  UNIQUE KEY uq_user_challenge (user_id, daily_challenge_id),
  KEY idx_ranking (daily_challenge_id, score DESC, finished_at),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (daily_challenge_id) REFERENCES daily_challenges(id)
);

CREATE TABLE play_moves (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  play_id BIGINT UNSIGNED NOT NULL,
  move_no INT UNSIGNED NOT NULL,
  input_raw VARCHAR(500) NOT NULL,
  input_normalized VARCHAR(500) NOT NULL,
  result JSON NOT NULL,                         -- {valid, correct, feedback...}
  created_at DATETIME NOT NULL,
  KEY idx_play (play_id, move_no),
  FOREIGN KEY (play_id) REFERENCES plays(id)
);

-- Ligas
CREATE TABLE leagues (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL,
  code VARCHAR(8) NOT NULL UNIQUE,
  owner_user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  FOREIGN KEY (owner_user_id) REFERENCES users(id)
);

CREATE TABLE league_members (
  league_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  joined_at DATETIME NOT NULL,
  PRIMARY KEY (league_id, user_id),
  FOREIGN KEY (league_id) REFERENCES leagues(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Conversaciones
CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  direction ENUM('in','out') NOT NULL,
  wa_message_id VARCHAR(100) NULL UNIQUE,
  type ENUM('text','interactive','button_reply','list_reply','template','unsupported') NOT NULL,
  body TEXT NULL,
  payload JSON NULL,                            -- crudo de Meta o del mensaje armado
  sent_by ENUM('user','bot','admin') NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  play_id BIGINT UNSIGNED NULL,                 -- para marcar la partida en el chat
  intent VARCHAR(40) NULL,                      -- comando o jugada que resolvió el Router
  understood TINYINT(1) NULL,                   -- 0 = el bot no entendió (filtro en admin)
  delivery_status ENUM('queued','sent','delivered','read','failed') NULL,
  error JSON NULL,
  created_at DATETIME NOT NULL,
  KEY idx_user_time (user_id, created_at),
  KEY idx_not_understood (understood, created_at)
);

-- Admin y configuración
CREATE TABLE admin_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','editor','viewer') NOT NULL DEFAULT 'editor',
  last_login_at DATETIME NULL
);

CREATE TABLE bot_texts (
  `key` VARCHAR(60) PRIMARY KEY,                -- welcome, already_played, unknown_input...
  text TEXT NOT NULL,                           -- admite {alias}, {score}, {position}, {streak}...
  updated_at DATETIME NOT NULL
);

CREATE TABLE settings (
  `key` VARCHAR(60) PRIMARY KEY,                -- release_hour, bot_global_pause, maintenance_text...
  value JSON NOT NULL
);

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NOT NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NOT NULL,
  entity_id VARCHAR(40) NOT NULL,
  diff JSON NULL,
  created_at DATETIME NOT NULL
);

CREATE TABLE metrics_daily (
  game_day DATE PRIMARY KEY,
  new_users INT NOT NULL,
  players INT NOT NULL,
  plays_finished INT NOT NULL,
  win_rate DECIMAL(5,2) NULL,
  avg_score DECIMAL(5,2) NULL,
  d1_retention DECIMAL(5,2) NULL,               -- de los nuevos de ayer, % que jugó hoy
  d7_retention DECIMAL(5,2) NULL,
  referred_new_users INT NOT NULL DEFAULT 0
);
```

Los rankings se calculan con consultas sobre `plays` usando el índice `idx_ranking`. Si el volumen crece, se cachean en Redis o en una tabla `weekly_scores`; no hace falta en el MVP.

**Resumen diario de resultados.** Dos tablas para el envío de resultados (sección 6). La clave única `(game_day, user_id)` garantiza que nadie reciba el resumen dos veces el mismo día, aunque se apriete el botón varias veces o el cron corra después.

```sql
CREATE TABLE results_broadcasts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_day DATE NOT NULL,
  triggered_by ENUM('cron','admin') NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  status ENUM('queued','sending','done','failed') NOT NULL DEFAULT 'queued',
  eligible INT NOT NULL DEFAULT 0,
  sent INT NOT NULL DEFAULT 0,
  skipped INT NOT NULL DEFAULT 0,               -- fuera de ventana, pausados, ya recibido
  failed INT NOT NULL DEFAULT 0,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  KEY idx_day (game_day)
);

CREATE TABLE results_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  broadcast_id BIGINT UNSIGNED NOT NULL,
  game_day DATE NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  message_id BIGINT UNSIGNED NULL,              -- fila en messages
  status ENUM('sent','failed','skipped') NOT NULL,
  skip_reason VARCHAR(40) NULL,                 -- window_closed, opted_out, bot_paused
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_day_user (game_day, user_id),
  FOREIGN KEY (broadcast_id) REFERENCES results_broadcasts(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
);
```

## 5. Módulos de juego

Cada juego es una clase que implementa la misma interfaz, y el GameEngine no conoce reglas de ningún juego en particular. Para sumar un juego nuevo alcanza con crear el módulo, registrarlo en `game_types` y cargarle contenido.

```php
interface GameModule
{
    public function code(): string;

    /** Valida un payload del banco de contenido. Lo usa el admin al guardar. */
    public function validateContent(array $payload): ValidationResult;

    /** Texto normalizado para detectar contenido repetido. */
    public function fingerprint(array $payload): string;

    /** Snapshot que se congela en daily_challenges al publicar. */
    public function buildChallenge(array $payload, array $config): array;

    /** Estado inicial de la partida. */
    public function initialState(array $challenge): array;

    /** Mensajes de arranque: reglas en 2 líneas + primer tablero. */
    public function intro(array $challenge, array $state): array; // OutboundMessage[]

    /** Procesa una jugada. No toca la base: devuelve el nuevo estado. */
    public function handleInput(array $challenge, array $state, string $input): MoveResult;
    // MoveResult: state, messages[], valid, finished, outcome (won|lost|null), attempts, hintsUsed

    /** Puntaje 0-100 de una partida terminada. */
    public function score(array $challenge, array $state, string $outcome): int;

    /** Texto para compartir (sin spoilers). */
    public function shareText(array $challenge, array $state, int $number, int $score): string;

    /** HTML de vista previa para el admin, simulando la burbuja de WhatsApp. */
    public function adminPreview(array $payload): string;
}
```

**Normalización compartida** (`TextNormalizer`): minúsculas, sin tildes (á→a, conserva ñ), sin espacios dobles ni signos. Para respuestas libres (`whois`, `emoji`) se acepta coincidencia exacta con la respuesta o con cualquier alias, o distancia de Levenshtein ≤ 2 si la respuesta tiene 8 o más letras. Toda respuesta aceptada por fuzzy queda marcada en `play_moves.result` para revisarla en el admin.

**Inputs comunes durante una partida:** `PISTA` (donde aplique), `REGLAS` (repite las reglas) y `MENU` (sale sin abandonar; la partida se puede retomar).

### Payload y comportamiento por juego

| Juego | Payload del banco | Input esperado | Tablero / feedback | Texto compartible |
|---|---|---|---|---|
| `hangman` | `{word, category, hint?}` | 1 letra, o la palabra completa (si arriesga mal, cuenta 2 errores) | `_ A _ _ O` + letras usadas + errores restantes | `Palabra oculta #142 🔤 2 errores ✅` |
| `order` | `{instruction, items: [{label, value, value_display}] × 5}` (ej. "Ordená estos mundiales del más viejo al más nuevo") | Permutación de 5 dígitos, ej. `31524` (valida que use 1 a 5 sin repetir; si no, no gasta intento) | Los ítems numerados en un orden mezclado fijo (igual para todos, guardado en el snapshot); por intento, 🟩 posición correcta / ⬜ incorrecta. Al terminar muestra el orden correcto con cada valor | `Ordená #143 🔢 2/3` + una fila de 🟩⬜ por intento |
| `code` | `{secret?}` (si viene vacío se genera al azar) | 4 dígitos sin repetir | Historial de intentos con 🟢 lugar correcto, 🟡 está en otro lugar, ⚫ no está | `Código #144 🔐 4/8` + filas de emojis |
| `whois` | `{answer, aliases[], category, clues[5]}` | Nombre libre o `PISTA` | Pistas destapadas hasta ahora | `Adiviná quién #145 🕵️ pista 2/5 ✅` |
| `emoji` | `{emojis, answer, aliases[], category, hints[2]}` | Título libre o `PISTA` | Emojis + pistas usadas | `Emojis #146 🎬 sin pistas ✅` |
| `price` | `{products: [{name, detail, price_ars, source, source_date, image_url?}] × 3}` (ej. "Kilo de asado de tira, carnicería de barrio en CABA") | Un número por producto; acepta `12500`, `12.500`, `$12.500` y `12,5k` | Foto del producto (mensaje de imagen, si hay `image_url`) + nombre y detalle. Después de cada respuesta: precio real, % de error y puntos de ese producto | `¿Cuánto sale? #147 💸 78 pts 🎯🟨🟥` (🎯 error ≤ 5 %, 🟩 ≤ 15 %, 🟨 ≤ 30 %, 🟥 más) |
| `connections` | `{groups: [{name, words[4], level}] × 3, trap_note?}` (`level` 1 a 3 = fácil a difícil) | 4 números distintos de las palabras que quedan, separados por espacio, coma o guion (ej. `1 3 8 10`) | Las 12 palabras numeradas en un orden mezclado fijo. Acierto: ✅ + nombre del grupo + sus 4 palabras. Error con 3 de 4 de un mismo grupo: "❌ Casi: 3 de 4"; si no, "❌ No". Repetir una combinación ya probada no cuenta como error. Después de cada respuesta reenvía las palabras que quedan con su número original. Con 2 grupos resueltos, el tercero se completa solo | `Conexiones #148 🧩` + una fila por intento, cada palabra pintada con el color de su grupo real (🟨 nivel 1, 🟩 nivel 2, 🟪 nivel 3) |

**Notas de ****`price`****:** el admin exige fuente y fecha de cada precio, y avisa si `source_date` tiene más de 30 días (con la inflación los precios quedan viejos rápido). El error es `|respuesta − precio| / precio`. La foto es opcional, pero suma mucho: se manda como mensaje de imagen antes de la pregunta.

**Notas de ****`connections`****:** `validateContent` exige 12 palabras distintas una vez normalizadas, de hasta 14 caracteres cada una para que la lista entre bien en el celular. El formulario del admin tiene un campo `trap_note` (qué palabra parece de otro grupo y por qué) que no se muestra al jugador; sirve para que quien carga piense la trampa a propósito. Las trampas son la gracia del juego, y un grupo sin trampa es un grupo regalado. La vista previa del admin muestra la grilla tal como la ve el jugador.

**Notas de ****`price`****:** el admin exige fuente y fecha de cada precio, y avisa si `source_date` tiene más de 30 días (con la inflación los precios quedan viejos rápido). El error es `|respuesta − precio| / precio`. La foto es opcional, pero suma mucho: se manda como mensaje de imagen antes de la pregunta.

El texto compartible termina siempre con el link `https://wa.me/<NUMERO>?text=JUGAR%20<referral_code>`. Así cada usuario nuevo queda atribuido a quien lo invitó.

**Límites de WhatsApp para tener en cuenta en los módulos:** máximo 3 botones de respuesta (título de 20 caracteres), listas de hasta 10 filas (título de 24 caracteres) y cuerpo de 1024 caracteres en mensajes interactivos. Los tableros van en texto plano con emojis.

## 6. Flujo del bot y comandos

Toda conversación la inicia el usuario y el bot responde dentro de la ventana de 24 h. Los comandos se aceptan en mayúsculas o minúsculas, con o sin tilde, y casi todos tienen también un botón.

**Onboarding (primer mensaje de un número nuevo)**

1. Crear `users` con `status = onboarding`. Si el texto trae un código de referido (`JUGAR R4X9`), guardar `referred_by_user_id`.
2. Mandar la bienvenida: qué es, un juego distinto por día, una partida por día y el link a los términos. Botones: [Arranco] [Cómo funciona].
3. Pedir alias de 3 a 20 caracteres, único y sin malas palabras (lista negra editable). Ofrecer el nombre de perfil de WhatsApp como opción rápida.
4. Marcar `accepted_terms_at`, pasar a `active` y arrancar directamente el juego del día.

**Comandos**

| Comando | Qué hace |
|---|---|
| `JUGAR` | Arranca o retoma la partida del día. Si ya jugó, muestra su resultado, puesto y cuánto falta para el próximo juego. |
| `RANKING` | Top 10 del día + su puesto. Botones: [Semana] [Mis ligas]. |
| `SEMANA` | Top 10 semanal + su puesto y puntos. |
| `RACHA` | Racha actual y mejor racha. |
| `LIGA CREAR <nombre>` | Crea una liga y devuelve el código y el link `wa.me/...?text=LIGA%20<código>` para invitar. |
| `LIGA <código>` | Se une a la liga. |
| `LIGAS` | Lista sus ligas (lista interactiva). Al elegir una muestra el ranking del día y de la semana de esa liga. |
| `ALIAS <nuevo>` | Cambia el alias (máximo una vez cada 30 días). |
| `AYUDA` | Comandos + juego de cada día de la semana. |
| `BAJA` | `status = unsubscribed`; el bot deja de responder salvo a `ALTA`. |

**Durante una partida** (`user_sessions.state = in_game`): todo input va al módulo, salvo `MENU`, `REGLAS` y `AYUDA`. Si el módulo marca el input como inválido (por ejemplo, 3 dígitos en `code`), responde con el formato esperado sin gastar intento.

**Fin de partida:** se mandan 3 mensajes.

1. El resultado: ganó/perdió, la solución, el puntaje, el puesto del día y la racha.
2. Solo el texto compartible, para que se pueda reenviar limpio a un grupo.
3. Botones: [Ranking] [Mis ligas] [Invitar].

**Input no reconocido fuera de partida:** se manda el texto `unknown_input` + menú de botones y el mensaje se marca `understood = 0` para revisarlo en el admin.

**Casos borde**

- Audios, imágenes y stickers: se responde "Por ahora solo entiendo texto" y se loguean como `unsupported`.
- Más de 20 mensajes por minuto del mismo usuario: se ignoran por 60 s (anti-spam).
- Bot pausado para ese usuario (`bot_paused = 1`): se loguea el mensaje y no se responde; lo atiende el admin.
- Pausa global (`settings.bot_global_pause`): se responde con `maintenance_text`.
- Cambio de día con una partida a medias: si el usuario escribe después de la salida, la partida vieja queda `abandoned` y se le ofrece el juego nuevo.

### Resumen diario de resultados

Todos los días a las 21:00 (cron) o cuando el admin aprieta "Enviar resultados", el bot manda un resumen a quienes jugaron ese día. Es un mensaje libre dentro de la ventana de 24 h, sin plantilla.

**Quién lo recibe:** usuarios con partida `won` o `lost` en el desafío del día, `status = active`, `notify_results = 1`, `bot_paused = 0`, sin entrega previa ese día y con `last_inbound_at` dentro de las últimas 23 h 50 min (margen para que el envío termine antes de que cierre la ventana). Como el día de juego arranca a las 08:00, a las 21:00 todos los que jugaron ese día están dentro de la ventana. Los que juegan después de las 21:00 no lo reciben, salvo que el admin vuelva a apretar el botón: el envío solo le llega a quien todavía no lo recibió.

**Contenido** (editable en `bot_texts.results_summary`):

1. Juego y número (`📊 Resultados de hoy · Palabra oculta #142`), jugadores del día y % que ganó.
2. Top 5 del día con alias y puntaje.
3. El puesto y puntaje del usuario, su racha y su puesto en la semana.
4. Su puesto en hasta 2 de sus ligas (las de más miembros).
5. Qué juego toca mañana (`Mañana: ``Ordená 🔢`).
6. Al pie: `Para no recibir más este resumen, escribí RESULTADOS NO`.

Botones: [Ranking] [Mis ligas]. **No incluye la solución del día:** el desafío sigue abierto hasta las 08:00 y se podría reenviar a quien todavía no jugó.

**Comandos nuevos:** `RESULTADOS NO` (pone `notify_results = 0`) y `RESULTADOS SI` (lo vuelve a activar).

**Envío:** en cola, con un máximo de 20 mensajes por segundo. Cada mensaje queda en `messages` con `intent = results_summary` (se ve en Conversaciones) y en `results_deliveries`. Antes de mandar a cada usuario se revisa otra vez la ventana de 24 h; si cerró, va como `skipped` con `window_closed`.

## 7. Panel admin

El admin sirve para tres cosas: ver qué pasa en las conversaciones, decidir qué se juega y corregir el desafío del día en vivo. Es una web con login, roles y registro de cada cambio en `audit_log`.

**Roles:** `owner` (todo, incluida la configuración), `editor` (contenido, calendario, conversaciones; ve el teléfono enmascarado) y `viewer` (solo lectura).

| Sección | Qué muestra | Qué se puede hacer |
|---|---|---|
| Inicio | Jugadores hoy, nuevos, partidas terminadas, % de victorias, puntaje promedio, retención D1/D7, nuevos por referido; comparación por juego de las últimas 4 semanas | Filtrar por rango de fechas |
| Conversaciones | Lista de usuarios ordenada por último mensaje, con búsqueda por alias o teléfono. Vista de chat tipo WhatsApp con burbujas, marcas de inicio/fin de partida e intent detectado | Responder a mano (solo dentro de las 24 h, con contador visible), pausar o reanudar el bot para ese usuario, bloquear |
| No entendidos | Mensajes con `understood = 0` agrupados por texto normalizado y ordenados por frecuencia | Crear un alias de comando (por ejemplo, "jugar hoy" → `JUGAR`) o marcar como revisado |
| Desafío del día | Contenido de hoy, jugadores, % de acierto, distribución de puntajes, respuestas incorrectas más comunes y respuestas aceptadas por fuzzy | Aceptar una respuesta como válida y recalcular las partidas afectadas, anular el desafío (`voided`, no corta rachas), reemplazar contenido antes de que alguien juegue |
| Calendario | Grilla semanal día → juego y los próximos 30 días con el contenido asignado; alerta en rojo si un día no tiene contenido aprobado | Cambiar el juego de un día de la semana, cargar overrides por fecha, asignar contenido a mano o dejar que lo elija el scheduler |
| Contenido | Banco por juego con estado, dificultad, tags y fecha de uso; vista previa como burbuja de WhatsApp | Alta/edición con formulario específico por juego (validado con `validateContent`), importar CSV, aprobar/archivar, detección de duplicados, botón "Probar en simulador" |
| Juegos | Los 7 tipos de juego con su config | Activar/desactivar, editar `rules_text`, intentos y puntos (formulario sobre `config`) |
| Usuarios | Perfil, historial de partidas, racha, ligas, referidos | Editar alias, resetear racha (con motivo), bloquear |
| Ligas | Ligas con cantidad de miembros | Ocultar ligas con nombres inapropiados, quitar miembros |
| Textos del bot | Cada `bot_texts.key` con sus variables disponibles y una vista previa | Editar textos sin deploy |
| Simulador | Chat de prueba contra el mismo Router y GameEngine, con usuario de test y selector de fecha y juego | Jugar cualquier desafío o contenido sin afectar rankings (los usuarios de test se excluyen de todo) |
| Configuración (owner) | Hora de salida, pausa global, texto de mantenimiento, lista negra de alias, administradores | Editar; las credenciales de Meta siguen en `.env` |

**Detalle de "aceptar respuesta":** cuando muchos ponen una variante válida que el bot rechazó ("Messi" vs "Lionel Messi"), el admin la agrega como alias del contenido. Después se recalculan las partidas cuyo `play_moves` tenga ese input normalizado y se les avisa por WhatsApp solo si siguen dentro de la ventana de 24 h. Queda en `audit_log`.

**Vista de chat:** carga paginada de a 50 mensajes, con auto-refresh cada 10 s o websockets si el framework lo resuelve fácil. Cada mensaje del bot muestra al pasar el mouse qué intent lo generó, para entender por qué respondió lo que respondió.

**Botón "Enviar resultados"** (en Desafío del día, roles `owner` y `editor`):

1. Al apretarlo abre un modal con la vista previa del mensaje (con un usuario de ejemplo) y el conteo: elegibles, ya recibieron, fuera de ventana y con el resumen desactivado.
2. Confirmar crea un `results_broadcasts` con `triggered_by = admin` y lo encola.
3. El panel muestra el progreso (enviados, salteados, fallidos) y el historial de envíos del día, incluido el del cron.
4. Se puede apretar las veces que haga falta: solo le manda a quien todavía no recibió el resumen de ese día. Queda en `audit_log`.

## 8. Operación, crons e implementación

**Reglas de WhatsApp Cloud API**

- En el MVP solo se responde a mensajes del usuario, dentro de la ventana de 24 h. No se usan plantillas.
- Firma `X-Hub-Signature-256` obligatoria en cada POST; si no valida, se responde 401 y se loguea.
- Responder 200 rápido y procesar en cola: Meta reintenta si tarda.
- `BAJA` respeta el opt-out siempre.

**Crons (hora de Buenos Aires)**

| Job | Cuándo | Qué hace |
|---|---|---|
| `challenge:publish` | `release_hour` (default 08:00) | Cierra el desafío anterior (las partidas `in_progress` pasan a `abandoned`), crea el del día según override o calendario semanal, toma contenido `approved` (primero el asignado a mano, si no el más viejo de la dificultad que toque) y congela el `snapshot` |
| `challenge:prepare` | Todos los días a las 20:00 | Deja armado el desafío de mañana en `scheduled` para que el admin lo pueda revisar o cambiar antes de que salga |
| `content:stock-alert` | Todos los días a las 09:00 | Avisa por mail al owner si algún juego tiene menos de 4 semanas de contenido aprobado |
| `metrics:daily` | 07:30 | Calcula `metrics_daily` del día de juego que termina |
| `streaks:reconcile` | Después de publicar | Pone `current_streak = 0` a quien no terminó el día anterior (salvo desafío `voided`) |

Cron adicional: **`results:send`****, todos los días a las 21:00** (hora configurable en `settings.results_hour`). Crea un `results_broadcasts` con `triggered_by = cron` para el día de juego en curso y usa la misma lógica que el botón del admin. Se puede desactivar con `settings.results_auto = false`. En el orden de implementación entra junto con el paso 4 (rankings), y el botón con el paso 6 (Desafío del día).

**Variables de entorno:** `WA_TOKEN`, `WA_PHONE_NUMBER_ID`, `WA_APP_SECRET`, `WA_VERIFY_TOKEN`, `WA_PUBLIC_NUMBER` (para los links), `APP_TZ`, `DB_*`, `MAIL_*`.

**Tests mínimos**

- Unit por módulo: validación de contenido, cada tipo de input, puntaje en los bordes (ganar con el máximo de intentos, perder, usar pistas) y texto compartible sin spoilers.
- `TextNormalizer` y matching fuzzy con casos reales (tildes, ñ, mayúsculas, typos).
- Integración con el simulador: onboarding completo, jugar, retomar, ya jugó, cambio de día con partida a medias, liga crear/unirse.
- Cálculo del día de juego alrededor de `release_hour`.

**Orden de implementación**

1. Migraciones, seeds de `game_types`, `schedule_weekly`, `bot_texts` y 2 semanas de contenido de ejemplo.
2. Webhook, log en `messages`, Sender y cola.
3. Router, GameEngine, onboarding y el módulo `hangman` completo, más el simulador del admin.
4. Rankings diario y semanal, rachas y texto compartible con referido.
5. Los otros 6 módulos, uno por vez, cada uno con sus tests.
6. Admin: Conversaciones, Contenido (con import CSV), Calendario y Desafío del día.
7. Ligas.
8. Admin: Inicio con métricas, No entendidos, Usuarios, Textos y Configuración.
9. Deploy, número de WhatsApp en producción y prueba con 50 a 100 personas.

**Preguntas abiertas**

- Framework: Laravel o la base de Bot2B.
- Número de WhatsApp dedicado y verificación del negocio en Meta.
- Hora de salida definitiva (08:00 propuesta).
- Términos y política de privacidad (se guardan teléfono y alias).

**Cómo pasárselo a Claude Code:** exportá este doc a Markdown, guardalo como `SPEC.md` en la raíz del repo y arrancá con: *"Leé SPEC.md. Implementá los pasos 1 a 3 del orden de implementación, con tests, y frená ahí para que revise."*
