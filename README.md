<p align="center"><img src="brand/logo-light.svg" alt="Bocho" width="360"></p>

# Bocho

Bot de WhatsApp con un juego distinto por día. Un ratito para pensar vos, sin IA.

La spec completa está en [SPEC.md](SPEC.md) y los archivos de marca (logos, ícono, patrón, caras de los stickers) en [`brand/`](brand).

Estado: pasos 1 a 6 del orden de implementación (migraciones y seeds; webhook, `messages`, Sender y cola; Router, GameEngine, onboarding, Palabra oculta y simulador; rankings diario y semanal, rachas, texto compartible con referido y resumen diario de resultados; los 7 juegos de la semana; admin con Desafío del día, Conversaciones, Calendario y Contenido).

## Puesta en marcha (local, XAMPP)

Requisitos: PHP 8.2+, Composer, MySQL 8 o MariaDB 10.4+.

```bash
composer install
cp .env.example .env            # completar DB_*, ADMIN_EMAIL/ADMIN_PASSWORD y WA_*
php artisan key:generate
php artisan migrate --seed      # 19 tablas + juegos, calendario, textos, settings, 2 semanas de contenido y el admin
php artisan serve               # http://localhost:8000/admin
php artisan queue:work          # procesa los mensajes del webhook
php artisan schedule:work       # challenge:publish + streaks:reconcile cada 5 min, results:send a las 21:00 y weekly:send los domingos a las 20:00
```

Tests (usan la base `bocho_test`, que tiene que existir):

```bash
php artisan test
```

## Probar sin WhatsApp

En `/admin/simulador` hay un chat contra el mismo Router y GameEngine. Cada admin tiene su usuario de test (`sim-<id>`), que no cuenta en rankings ni métricas.

Por ahora solo existe el módulo de Palabra oculta (lunes). Para jugarlo otro día:

```bash
php artisan challenge:publish --game=hangman
```

Esto carga un override por fecha y, si nadie jugó todavía, reemplaza el desafío del día.

## Admin

En `/admin` (login con `ADMIN_EMAIL` / `ADMIN_PASSWORD`):

| Sección | Para qué |
|---|---|
| Desafío del día | Mensajes del mes contra los gratis de Meta. Jugadores, % de victorias, distribución de puntajes, respuestas incorrectas más comunes. Aceptar una respuesta (recalcula partidas y avisa por WhatsApp), anular, reemplazar el contenido si todavía no jugó nadie y **Enviar resultados**. |
| Estadísticas | Cualquier día: jugadores, retención, qué hicieron los que recibieron el aviso, horarios, ranking diario y semanal, evolución y comparación entre juegos. |
| Conversaciones | Bandeja tipo WhatsApp; los datos del contacto se abren al tocar su nombre. Chat de cada usuario con el intent de cada respuesta (al pasar el mouse). Responder a mano dentro de las 24 h, pausar el bot, bloquear. Si el bot no entendió lo último que escribió, *Desmarcar* le saca la marca sin contestarle. El buscador también acepta un código de invitación (`RE22J9` o `j-RE22J9`): muestra de quién es y a quiénes trajo. El @usuario de Telegram solo lo ve el owner. |
| Reactivar | Plantilla de WhatsApp para invitar a volver a quien jugó, no escribe hace más de 24 h y no tiene Telegram (`Comeback`). Muestra qué cargar en Meta, a cuántos se puede invitar, el costo estimado y cuántos volvieron. |
| Calendario | Juego de cada día de la semana y los próximos 30 días con el contenido que saldría; en rojo los días sin contenido. Fijar un día a otro juego o a un contenido puntual. |
| Contenido | Banco por juego con formulario propio y vista previa tipo WhatsApp, aprobar/archivar, detección de repetidos e importación CSV (con plantilla por juego). |
| Simulador | Chat de prueba contra el bot real, y partidas de prueba con cualquier contenido, publicado o no. |
| Configuración | Hora de salida y envíos automáticos (aviso del juego, ranking del día y ranking de la semana, cada uno con su hora y si va también por WhatsApp), con el estado del cron. Prender o apagar los stickers de reacción y cambiar la referencia de cada uno (URL o `media_id`). |

Roles: `owner` (todo y ve los teléfonos completos), `editor` (todo lo de arriba, teléfonos enmascarados) y `viewer` (solo lectura). Cada cambio queda en `audit_log`.

## Deploy en Hostinger (hosting compartido): bocho.kenion.com.ar

En hosting compartido no se puede dejar `queue:work` corriendo. Por eso `.env.production.example` trae `BOCHO_INBOUND_MODE=after_response`: cada mensaje se procesa en el mismo request del webhook, después de responderle 200 a Meta. También trae `BOCHO_CRON_QUEUE_WORKER=true`: el cron de cada minuto vacía la cola, donde quedan el resumen diario y los mensajes que llegaron mientras se procesaba otro del mismo usuario.

### Primera vez

1. **Plan con SSH:** en hPanel, Avanzado → Acceso SSH → activarlo.
2. **PHP:** en Avanzado → Configuración de PHP, elegir 8.2 o más nuevo. Por SSH, `php -v` tiene que decir lo mismo; si no, usar la ruta completa del PHP correcto en los comandos y en el cron.
3. **Subdominio:** en Dominios → Subdominios, crear `bocho` en `kenion.com.ar`. La carpeta del subdominio es donde va el proyecto: el `.htaccess` de la raíz manda todo a `public/`, así `.env`, `storage/` y el código nunca se sirven.
4. **SSL:** en Seguridad → SSL, instalarlo para `bocho.kenion.com.ar` y activar *Forzar HTTPS*.
5. **Base:** en Bases de datos → MySQL, crear la base y su usuario.
6. **Código:** por SSH, dentro de la carpeta del subdominio (tiene que estar vacía):
   ```bash
   git clone <repo> .
   composer install --no-dev --optimize-autoloader
   cp .env.production.example .env   # y completarlo: base, ADMIN_*, WA_*
   php artisan key:generate
   php artisan migrate --seed --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
7. **Cron:** en Avanzado → Cron jobs, uno cada minuto (`* * * * *`):
   ```
   /usr/bin/php /home/<usuario>/domains/kenion.com.ar/public_html/juegos/artisan schedule:run
   ```
   La carpeta se sigue llamando `juegos`, por el dominio anterior; la ruta exacta la muestra `pwd` por SSH. Con `php artisan schedule:list` se ve qué corre y cuándo.
8. **Probar:**
   - `https://bocho.kenion.com.ar` muestra la portada.
   - `/up` responde 200.
   - `/admin` pide login.
9. **Meta:** configurar el webhook (ver "Conectar WhatsApp").

### Dominio anterior

`juegos.kenion.com.ar` apunta a la misma carpeta y el `.htaccess` de la raíz lo redirige a `bocho.kenion.com.ar`, salvo los webhooks. No hay que borrar ese subdominio ni su SSL: los links ya compartidos por WhatsApp dependen de él.

### Cada actualización

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan config:cache           # antes de migrar: las migraciones usan la config nueva
php artisan migrate --force
php artisan route:cache && php artisan view:cache
```

Después de tocar el `.env`, hay que volver a correr `php artisan config:cache`.

### Conectar WhatsApp

1. En developers.facebook.com, crear una app de tipo Business y agregarle WhatsApp.
2. En *Configuración de la API* están el número de prueba, el *Phone number ID* y un token temporal (dura 24 h). Ahí se cargan hasta 5 números que pueden recibir mensajes del número de prueba.
3. En *Configuración* → Webhook:
   - URL: `https://bocho.kenion.com.ar/webhook/whatsapp`
   - Token de verificación: el mismo `WA_VERIFY_TOKEN` del `.env`.
   - Suscribirse al campo `messages`.
4. Para que no venza cada día: crear un usuario del sistema en la configuración del negocio, con los permisos `whatsapp_business_messaging` y `whatsapp_business_management`, y generar su token para `WA_TOKEN`.
5. Link para compartir: `https://wa.me/<WA_PUBLIC_NUMBER>?text=JUGAR`.

### Invitaciones

Se juega en Telegram y se invita por WhatsApp: el botón *Desafiar por WhatsApp* abre `https://api.whatsapp.com/send?text=...` con el mensaje escrito y lo manda la persona, así que Meta no lo cobra. El link va a una página propia (`InvitationController`) que muestra quién invita y lleva al bot:

- `/d/<referral_code>/<número de desafío>`: su resultado en ese desafío. Sin número, una invitación sin resultado.
- `/liga/<código>`: la invitación a una liga. Quien entra por ahí queda como referido de quien maneja la liga.

La vista previa del chat sale de las etiquetas `og:` de esas páginas, con `APP_URL` como base. Las visitas se cuentan en `invitation_visits` (solo totales por día) y se ven en *Estadísticas → Invitaciones*.

Si el desafío es el de hoy, el link lleva el número (`j-<código>-<número>`) y queda anotado en `rival_matches`. Cuando el invitado termina, a los dos les llega por Telegram quién ganó (`Rivals`), con una animación de la carita y el botón para mandarlo por WhatsApp: *hijo* (30 puntos o más, o 3 seguidas), *gano*, *pelito* (5 o menos) y *empate*. A quien desafió le llegan hasta 10 por día.

La portada, los duelos y las dos páginas de invitación comparten `public/night.blade.php` (noche, laberinto y botón fijo) y `public/face.blade.php` (la carita). El dibujo sale de `brand/fuentes`: `laberinto.py` arma el laberinto (`public/maze.blade.php`) y `animaciones.py` los videos de `public/animaciones` (necesita Pillow y ffmpeg, solo para rehacerlos).

### Difusión

En *Números → Difusión* se crea un link por cada lugar donde se publica (`sources`): `/duelos?de=<código>`, `/?de=<código>` o, directo al bot, `t.me/<bot>?start=o-<código>`. `TrackSource` cuenta la visita y deja una cookie de 30 días (`App\Admin\Sources`). Quedan anotados los duelos (`duels.source_id`) y las cuentas nuevas (`users.source_id`), también las de quienes entran al bot por un duelo armado por esa gente. Los totales por día van en `source_days`, porque los duelos se borran.

### Duelos 1 vs 1

En `/tateti`, `/buscaminas`, `/cuatro-en-linea`, `/codigo-secreto` y `/reversi`, o con `TATETI`, `MINAS`, `CUATRO`, `SECRETO` y `REVERSI` en Telegram (o el botón *Duelo 1 vs 1* al terminar el juego del día), se arma un duelo y se comparte el link (`/<juego>/<código>`). Cada lugar puede jugar desde el navegador, sin cuenta, o desde Telegram, uno en cada lado si quieren:

- **Tateti** (`Duels\Tateti`): tres fichas cada uno; al poner la cuarta, se borra la más vieja.
- **Buscaminas** (`Duels\MineHunt`): 7×7 con 11 minas. Quien encuentra una se la queda y sigue; gana quien junta 6. A la página nunca le llega dónde están las que faltan. `BUSCAMINAS` solo sigue siendo el juego extra del día.
- **4 en línea** (`Duels\FourInLine`): 7×6; se elige la columna y la ficha cae.
- **Código secreto** (`Duels\SecretCode`): cada uno esconde un número de 4 cifras y adivina el del otro, con las pistas del Código oculto y hasta 8 intentos. Los dos tienen los mismos intentos. En Telegram se marca en un teclado de botones; a la página nunca le llega el número del otro.
- **Reversi** (`Duels\Reversi`): 6×6. Quien no puede jugar pasa solo.
- **Sumar otro juego**: una clase con `DuelGame` en `Duels::GAMES`, sus textos (`TEXTS` y `btn_<comando>`), `DuelController::COPY`, su `duel-<código>.blade.php` y cómo se ve en `DuelTable`.
- **Web** (`DuelController`): una cookie recuerda su lugar. No hay websockets: la página pregunta cada 1,5 s si jugó el otro, cada vez menos si no pasa nada, y con la página tapada solo los primeros 10 minutos.
- **Telegram** (`DuelTable`): el tablero son botones y se actualiza solo. Si hace más de 40 s que no toca, le llega en un mensaje nuevo, para que suene. El link *Seguilo en Telegram* de la web lleva una clave (`Duel::seatKey`) para conservar el lugar.
- **Zumbido**: quien espera puede apurar al otro (`Duels::buzz`), hasta 3 veces por turno y cada 30 s. En la web tiembla, vibra y suena; en Telegram llega `zumbido.mp4` y el tablero de nuevo.

- **Uno por día, al mejor de 3** (`Duels::spent` y `canRematch`): el día es el del juego diario. Le cuenta a quien arma el duelo, recién cuando alguien lo acepta (`duels.day` y `day_seat`); aceptar no tiene límite, y lo que quedó por la mitad se termina otro día. Al otro día, cualquiera de los dos puede pedir la revancha en el mismo link y le cuenta como el suyo. En la web se reconoce el navegador: en otro, o en incógnito, se puede armar otro.

No suma a ningún ranking: cada duelo lleva su cuenta del día (`series`) y la de siempre (`p0_wins`, `p1_wins`). A los dos meses sin jugar se borra (cron `duels-prune`). Cuántos se arman y se aceptan, en *Estadísticas → Invitaciones*; quién retó a quién, cómo salió cada partida (`duel_rounds`) y quiénes retan más, en *Duelos* (`Admin\DuelController`), que cuenta los mismos y con *Ver todos* suma los de las pruebas.

En Telegram, el botón *Duelo 1 vs 1* va al terminar cualquier juego (el del día y los extras), al volver a pedir uno ya jugado, en los rankings y en el resumen del día.

Para que las pruebas no se mezclen con lo que hace la gente, *Estadísticas → Empezar de cero* (`StatisticsStart`) cuenta solo desde ese momento. No borra nada y se puede deshacer. Las cuentas del equipo que juegan de verdad se sacan una por una desde *Conversaciones → No contar en estadísticas* (`StatisticsExclusions`).

### Juegos extra de Telegram

Sale uno por día (`DailyExtra`): el elegido para esa fecha en *Calendario → Juegos de Telegram* (`extra_schedule`), si no el de la semana tipo (setting `extra_weekly`) y, si no, por turnos el que hace más que no sale. Son ocho: Buscaminas, Apagá las luces, Tubos de colores, ¿Quién miente? y El caminito se arman solos; Foto flash, Foto de cerca y Palabra en común se cargan en *Telegram* y se saltean si no queda nada en la fila. En el admin están en *Telegram*, con el botón para avisar (`ExtraNotice`), que va solo por Telegram y una vez por persona y día.

**Buscaminas** (`Minesweeper`, `MinesBoard`): 6×6 con 6 minas, igual para todos, se arma solo y siempre se puede resolver sin adivinar. El tablero es un teclado de botones que se actualiza en el mismo mensaje.

**Apagá las luces** (`LightsOut`, `LightsBoard`): 4×4, igual para todos. Cada toque cambia esa luz y las vecinas; son 100 puntos y cada toque sobre el mínimo resta 5. Los dos tableros se mandan y actualizan con `LiveBoard`.

**Tubos de colores** (`ColorTubes`, `TubesBoard`): 5 colores y 2 tubos vacíos; se arma solo, siempre tiene solución y se sabe el mínimo exacto de movimientos. 100 puntos menos 3 por movimiento de más, con un piso de 20. Deshacer no descuenta el movimiento.

**El caminito** (`LittlePath`, `PathBoard`): 5×5 con 5 a 7 números que se unen en orden pasando por todas las casillas. Se arma solo y tiene una sola solución. 100 puntos menos 5 por cada vuelta atrás, con un piso de 40.

**Palabra en común, ¿Quién miente? y Foto de cerca** son acertijos: comparten tablas (`puzzle_games`, `puzzle_plays`) y lo común está en `PuzzleFlow`.
- **Palabra en común** (`CommonWord`): 5 rondas de tres palabras, y se escribe la que va con todas. 20 puntos, o 10 con la pista. La migración carga 9 días (`database/seeders/data/common_words.php`).
- **¿Quién miente?** (`WhoLies`, `LiarCases`): tres casos de 30, 30 y 40 puntos. Se prueban frases al azar hasta que hay una sola solución.
- **Foto de cerca** (`CloseUp`): un detalle que se aleja en 5 pasos, de 100 a 20 puntos. Por foto se elige el punto, qué porcentaje se ve en cada paso y cuántos van en blanco y negro. Los recortes se hacen al cargar la foto (`PhotoStore`) y se guardan con las de Foto flash.

**Foto flash**

El admin carga fotos con 5 preguntas en *Telegram* y salen en orden. Las preguntas son con opciones o para escribir la respuesta (`LooseAnswer` acepta mayúsculas, plurales, "roja" por "rojo" y "tres" por "3"). El jugador la ve una vez: al tocar *Ya la vi* (o al minuto, por el cron `photos:expire`) el bot la borra y pregunta. Los puntos van al ranking de Telegram (`telegram_scores`), que suma todos los juegos que están solo ahí; no al general ni a la racha. Un juego nuevo se suma llamando a `TelegramRanking::record()` al terminar. Las fotos quedan en `storage/app/private/fotos` (hace falta la extensión GD de PHP): hay que incluirlas en los backups.

### Ligas de Telegram

Con `LIGAS` (`app/Telegram/Leagues.php`) cada persona crea o integra hasta 5 ligas de hasta 50 personas y comparte un link (`t.me/<bot>?start=l-CÓDIGO`). La tabla va de lunes a domingo y suma el juego del día más `telegram_scores`; aparece también al terminar cada juego. Quien la maneja puede sacar gente (`league_bans`: no vuelve a entrar) y, si se va, queda a cargo quien está hace más tiempo. En el admin, *Ligas* las lista y permite ocultarlas.

### Conectar Telegram

Va al lado de WhatsApp, con las mismas cuentas, rankings y rachas. Sin token queda apagado.

1. En Telegram, hablarle a **@BotFather** → `/newbot`, elegir el nombre y el usuario (termina en `bot`). Contesta con el token: es una clave, no va en el repo ni en un chat.
2. En el `.env` del servidor: `TELEGRAM_BOT_TOKEN=<token>`.
3. Por SSH:
   ```bash
   php artisan config:cache
   php artisan telegram:setup
   ```
   Registra el webhook (`/webhook/telegram`, protegido con una clave que sale del token) y los comandos. Si cambia el token o `APP_URL`, se corre de nuevo.
4. La foto y la descripción del bot se cargan en @BotFather (`/setuserpic`, `/setdescription`).

Cada jugador de WhatsApp pasa con el botón *Seguir en Telegram* o escribiendo `TELEGRAM`: recibe un link personal de un solo uso que une las dos cuentas. Los avisos y resúmenes le llegan después por Telegram, sin el límite de 24 h; si escribe por WhatsApp, se le contesta por WhatsApp.

Con *Jugadores nuevos solo por Telegram* (Configuración, prendido de fábrica y solo si el bot está conectado), por WhatsApp juega quien ya jugó alguna vez por ahí (`User::playedOnWhatsApp`); el resto recibe su link personal. Los links para invitar y la portada también llevan a Telegram.

Si algo falla:
- Errores: `storage/logs/laravel-<fecha>.log`.
- Mensajes, con su estado de entrega y error de la API: la tabla `messages`.

## Estructura

| Dónde | Qué |
|---|---|
| `app/Http/Controllers/WhatsAppWebhookController.php` | Webhook GET (verificación) y POST (guarda en `messages`, encola, responde 200) |
| `app/Http/Middleware/VerifyWhatsAppSignature.php` | Firma `X-Hub-Signature-256`; si no valida, 401 |
| `app/Jobs/ProcessInboundMessage.php`, `app/Bot/InboundProcessor.php` | Worker: lock por usuario, bot, respuesta |
| `app/Bot/BotKernel.php` | Reglas generales (bloqueo, baja, pausa, mantenimiento, anti-spam) y ruteo |
| `app/Bot/Onboarding.php`, `app/Bot/CommandRouter.php` | Bienvenida y alias; comandos |
| `app/Games/GameEngine.php` | Partida del día: arrancar, retomar, jugar, terminar, puesto y racha |
| `app/Games/GameModule.php`, `app/Games/Modules/*` | Interfaz común y módulos (uno por juego; `RevealGuessModule` es la base de Adiviná quién y Emojis) |
| `app/Games/Rankings.php`, `app/Bot/RankingReplies.php` | Ranking diario, semanal y por liga; comandos RANKING y SEMANA |
| `app/Games/Streaks.php` | Rachas al terminar una partida y `streaks:reconcile` |
| `app/Games/ResultsSummary.php`, `app/Jobs/SendResultsBroadcast.php` | Resumen diario (`results:send`), envío en cola a 20 mensajes por segundo |
| `app/Games/ChallengePublisher.php` | Publica el desafío del día (override o calendario, contenido, snapshot) |
| `app/WhatsApp/Sender.php`, `CloudApiClient.php` | Envío por Cloud API y log de salientes |
| `app/Bot/Stickers.php` | Stickers de reacción: cuál va según el resultado y su referencia en `settings` |
| `config/bot_texts.php`, `config/bocho.php` | Textos y settings por defecto (los seeds los copian a la base) |
| `brand/`, `public/stickers/`, `public/favicon.*` | Marca, stickers WebP 512 × 512 y favicons |

## Diferencias con la spec

- **MariaDB en vez de MySQL 8** (es lo que trae XAMPP). Funciona igual; el `DESC` del índice `idx_ranking` MariaDB 10.4 lo ignora.
- **`users.is_test`**: columna nueva para excluir a los usuarios del simulador de rankings y métricas.
- **`messages.type` admite `image`**: para la foto de los productos de ¿Cuánto sale?
- **Stickers por URL**: se sirven desde `public/stickers` en vez de subirlos a la API de Media, porque los `media_id` vencen a los 30 días. En Configuración se puede pegar un `media_id` si hace falta.
- **`admin_users.remember_token`**: para el "Recordarme" del login.
- **El desafío se publica también de forma perezosa**: si alguien escribe y el cron todavía no publicó, se publica en ese momento (es idempotente).
- **Palabra oculta se juega en 4 jugadas** para gastar pocos mensajes (la spec pedía una letra por mensaje): 5 letras juntas gratis y después arriesgar (−20 si falla), más letras (−10 cada una) o la pista (−10). Los desafíos publicados con las reglas viejas se terminan con `HangmanLetterByLetter`, que se puede borrar cuando no quede ninguno en juego.
- **Al terminar una partida** va un mensaje (más el sticker): resultado, top 5, link para invitar y botones (en WhatsApp entran 3: juego extra, *Duelo 1 vs 1*, que contesta con el link a `/duelos`, e *Invitar*). En Configuración se puede prender un segundo mensaje con el texto para reenviar (`share_message_enabled`).
- **Puntajes de los juegos nuevos** (la spec no los fijaba): Ordená 100/70/40 según el intento, o 10 por posición correcta si no sale; Código oculto 100 − 10 por intento extra; Adiviná quién 100/80/60/40/20 según la pista; Emojis 100/70/40; ¿Qué sigue? 100 al primer intento y 50 al segundo, promedio de 3, y gana con 50 o más; ¿Cuánto sale? (fuera de la semana tipo desde que lo reemplazó ¿Qué sigue?) promedio de max(0, 100 − 200 × error) y gana con 60 o más; Conexiones 100 − 25 por error; Refrán roto 100/70/40; Dos verdades y un verso, 100 × aciertos / 3 y gana con 2; ¿Dónde queda? 100 − 15 por intento extra − 15 por la pista (mínimo 10). Todo se ajusta en la `config` de cada juego.
- **En Adiviná quién y Emojis, una respuesta mal destapa la pista siguiente** (igual que pedir PISTA); errar con todas las pistas a la vista pierde.
- **Refrán roto, Dos verdades y un verso y ¿Dónde queda?** no están en la semana tipo: se eligen en el Calendario. En Refrán roto vale la mitad de las palabras importantes. Los países de ¿Dónde queda? están en `App\Games\Countries` (un punto central por país; la flecha es el rumbo en un mapa plano).
- **Ordená** acepta `direction: desc` en el payload para ordenar de mayor a menor.
- **`schedule_overrides.content_item_id`** (columna nueva): la spec pide asignar contenido a mano a una fecha, pero la tabla no tenía dónde guardarlo.
- **Aceptar respuesta** solo aplica a los juegos de respuesta libre (Adiviná quién, Emojis y Refrán roto). Las partidas se recalculan volviendo a jugar sus movimientos con el alias nuevo.
- **Reemplazar contenido** borra las partidas del simulador de ese día; con un jugador real ya no se puede (solo anular).
- **Un día sin desafío publicado no corta la racha** (igual que uno anulado): si ese día no se pudo jugar (sin módulo o sin contenido), no es culpa del jugador.
- **Empates en los rankings (diario, semanal y ligas):** a igual puntaje se comparte el puesto y el siguiente se saltea los empatados (1, 1, 1, 4). La hora a la que jugó cada uno no cuenta.
- **Resumen diario:** las entregas salteadas (`window_closed`, `opted_out`, `bot_paused`) solo se registran cuando el cambio pasa entre que se arma la lista y se manda; quien ya no cumple las condiciones al armar la lista no entra.
- ALIAS responde "está llegando". Las ligas son solo de Telegram; en WhatsApp, LIGAS da el link personal para pasarse. El botón "Enviar resultados" del admin llega con el paso 6 (la lógica ya está en `ResultsSummary::start`).

## Renombrar la base de datos (Picadito → Bocho)

MariaDB no tiene `RENAME DATABASE`. Se copia a una base nueva y la vieja queda intacta hasta verificar:

```bash
mysqldump -u root --routines --triggers picadito > picadito-backup.sql
mysql -u root -e "CREATE DATABASE bocho CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root bocho < picadito-backup.sql
# En .env: DB_DATABASE=bocho, después:
php artisan migrate               # aplica las migraciones del rebrand (stickers y textos)
php artisan db:seed --class=BotTextSeeder
php artisan db:seed --class=SettingSeeder
# Verificar el admin y el simulador. Recién entonces:
mysql -u root -e "DROP DATABASE picadito"
```

Para los tests: `CREATE DATABASE bocho_test` (la `picadito_test` se puede borrar).
