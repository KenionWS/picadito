# Picadito

Bot de WhatsApp con un juego distinto cada día. La spec completa está en [SPEC.md](SPEC.md) y el logo en [`brand/`](brand).

Estado: pasos 1 a 5 del orden de implementación (migraciones y seeds; webhook, `messages`, Sender y cola; Router, GameEngine, onboarding, Palabra oculta y simulador; rankings diario y semanal, rachas, texto compartible con referido y resumen diario de resultados; los 7 juegos de la semana).

## Puesta en marcha (local, XAMPP)

Requisitos: PHP 8.2+, Composer, MySQL 8 o MariaDB 10.4+.

```bash
composer install
cp .env.example .env            # completar DB_*, ADMIN_EMAIL/ADMIN_PASSWORD y WA_*
php artisan key:generate
php artisan migrate --seed      # 19 tablas + juegos, calendario, textos, settings, 2 semanas de contenido y el admin
php artisan serve               # http://localhost:8000/admin
php artisan queue:work          # procesa los mensajes del webhook
php artisan schedule:work       # challenge:publish + streaks:reconcile cada 5 min, results:send a las 21:00
```

Tests (usan la base `picadito_test`, que tiene que existir):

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
| `config/bot_texts.php`, `config/picadito.php` | Textos y settings por defecto (los seeds los copian a la base) |

## Diferencias con la spec

- **MariaDB en vez de MySQL 8** (es lo que trae XAMPP). Funciona igual; el `DESC` del índice `idx_ranking` MariaDB 10.4 lo ignora.
- **`users.is_test`**: columna nueva para excluir a los usuarios del simulador de rankings y métricas.
- **`messages.type` admite `image`**: para la foto de los productos de ¿Cuánto sale?
- **`admin_users.remember_token`**: para el "Recordarme" del login.
- **El desafío se publica también de forma perezosa**: si alguien escribe y el cron todavía no publicó, se publica en ese momento (es idempotente).
- **La pista de Palabra oculta cuesta 1 error** (`hint_cost` en la config del juego): la spec no lo definía.
- **Puntajes de los juegos nuevos** (la spec no los fijaba): Ordená 100/70/40 según el intento, o 10 por posición correcta si no sale; Código oculto 100 − 10 por intento extra; Adiviná quién 100/80/60/40/20 según la pista; Emojis 100/70/40; ¿Cuánto sale? promedio de max(0, 100 − 200 × error) y gana con 60 o más; Conexiones 100 − 25 por error. Todo se ajusta en la `config` de cada juego.
- **En Adiviná quién y Emojis, una respuesta mal destapa la pista siguiente** (igual que pedir PISTA); errar con todas las pistas a la vista pierde.
- **Ordená** acepta `direction: desc` en el payload para ordenar de mayor a menor.
- **Un día sin desafío publicado no corta la racha** (igual que uno anulado): si ese día no se pudo jugar (sin módulo o sin contenido), no es culpa del jugador.
- **Desempate del ranking semanal:** a igual suma, va primero quien terminó antes su última partida de la semana. La spec no lo definía.
- **Resumen diario:** las entregas salteadas (`window_closed`, `opted_out`, `bot_paused`) solo se registran cuando el cambio pasa entre que se arma la lista y se manda; quien ya no cumple las condiciones al armar la lista no entra.
- LIGAS, LIGA y ALIAS responden "está llegando" hasta el paso 7. El botón "Enviar resultados" del admin llega con el paso 6 (la lógica ya está en `ResultsSummary::start`).
