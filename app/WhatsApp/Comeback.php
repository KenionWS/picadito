<?php

namespace App\WhatsApp;

use App\Bot\OutboundMessage;
use App\Games\ChallengePublisher;
use App\Models\DailyChallenge;
use App\Models\Message;
use App\Models\Play;
use App\Models\User;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Invitación a volver para quien jugó por WhatsApp, no escribe hace más de 24 h y no tiene Telegram. Pasado ese plazo
 * Meta solo deja mandar una plantilla aprobada, que se cobra. La manda el admin a mano. Lleva dos botones: el link
 * personal a Telegram, que conserva la cuenta, y jugar por WhatsApp.
 */
class Comeback
{
    public const INTENT = 'comeback';

    public const LANGUAGE = 'es_AR';

    /** Tal como se carga en Meta. {{1}} es el nombre de la persona y {{2}}, el juego de hoy. */
    public const BODY = "¡Hola, {{1}}! 👋 Hace rato que no jugás a *Bocho* 🧠\n\nHoy toca {{2}}. Y en Telegram, además, hay un juego extra por día y ligas para competir con tus amigos.\n\nSeguís con tu mismo nombre y tus puntos. ¿Jugamos?";

    public const FOOTER = 'Para no recibir más avisos, escribí AVISOS NO';

    public const BUTTON_TELEGRAM = 'Jugar en Telegram';

    public const BUTTON_WHATSAPP = 'Jugar por acá';

    /** Días sin volver a invitar a la misma persona. */
    public const COOLDOWN_DAYS = 30;

    /** Fallos seguidos para cortar: casi siempre es un problema de la plantilla o de la cuenta, no de cada persona. */
    private const MAX_FAILURES = 3;

    public function __construct(
        private Settings $settings,
        private TelegramBot $telegram,
        private ChallengePublisher $publisher,
        private GameClock $clock,
        private Sender $sender,
    ) {}

    /** Nombre de la plantilla aprobada, o vacío si todavía no se cargó. */
    public function template(): string
    {
        return (string) $this->settings->get('comeback_template', '');
    }

    /** A cuántos se les puede mandar ahora. */
    public function pendingCount(): int
    {
        return $this->eligible()->count();
    }

    /**
     * Les manda a los $limit que escribieron más recientemente. Corre en el request; si se acaba el tiempo, los que
     * faltan salen apretando de nuevo.
     *
     * @return array{sent: int, failed: int, error: ?string}
     *
     * @throws RuntimeException si todavía no se puede mandar
     */
    public function send(int $limit, int $maxSeconds = 20): array
    {
        if ($this->template() === '') {
            throw new RuntimeException('Falta cargar el nombre de la plantilla aprobada.');
        }
        if (! $this->telegram->enabled()) {
            throw new RuntimeException('El bot de Telegram no está conectado: el botón de la plantilla no llevaría a ningún lado.');
        }
        $challenge = $this->publisher->ensureForDay($this->clock->gameDay());
        if ($challenge?->status !== 'live') {
            throw new RuntimeException('Hoy no hay juego publicado para invitar a jugar.');
        }

        // Dos envíos a la vez le llegarían repetidos a la misma persona.
        $lock = Cache::lock('bocho:comeback', 120);
        if (! $lock->get()) {
            throw new RuntimeException('Ya hay un envío en curso. Probá en un rato.');
        }

        try {
            return $this->deliver($challenge, $limit, $maxSeconds);
        } finally {
            $lock->release();
        }
    }

    /** @return array{sent: int, failed: int, error: ?string} */
    private function deliver(DailyChallenge $challenge, int $limit, int $maxSeconds): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'error' => null];
        $inARow = 0;
        $started = microtime(true);
        $pause = (int) (1_000_000 / max(1, (int) config('bocho.results_per_second', 20)));

        foreach ($this->eligible()->orderByDesc('last_inbound_at')->orderBy('id')->limit($limit)->pluck('id') as $id) {
            if ($inARow >= self::MAX_FAILURES || microtime(true) - $started > $maxSeconds) {
                break;
            }
            // Se revisa de nuevo justo antes: pudo escribir, pasarse a Telegram o darse de baja.
            if (! $user = $this->eligible()->find($id)) {
                continue;
            }

            [$row] = $this->sender->send($user, [$this->message($challenge, $user)], self::INTENT, channel: 'whatsapp');
            if ($row->delivery_status === 'failed') {
                $counts['failed']++;
                $counts['error'] = $row->error['message'] ?? null;
                $inARow++;
            } else {
                $counts['sent']++;
                $inARow = 0;
            }
            Sleep::usleep($pause);
        }

        return $counts;
    }

    private function message(DailyChallenge $challenge, User $user): OutboundMessage
    {
        $game = $challenge->snapshot['_meta'];
        $this->telegram->personalLink($user); // crea el token si no tiene

        return OutboundMessage::template($this->template(), self::LANGUAGE, self::BODY,
            [$user->displayName(), trim(($game['emoji'] ?? '').' '.$game['name'])],
            [
                ['type' => 'url', 'title' => self::BUTTON_TELEGRAM, 'value' => $user->telegram_link_token],
                ['type' => 'quick_reply', 'title' => self::BUTTON_WHATSAPP, 'value' => 'JUGAR'],
            ]);
    }

    /** Cómo les fue a las invitaciones de los últimos COOLDOWN_DAYS días. */
    public function results(): array
    {
        $sent = fn () => $this->invites()->where('delivery_status', '!=', 'failed');
        $people = fn () => User::query()->whereIn('id', $sent()->select('user_id'));

        return [
            'sent' => $sent()->count(),
            'read' => $sent()->where('delivery_status', 'read')->count(),
            'failed' => $this->invites()->where('delivery_status', 'failed')->count(),
            'telegram' => $people()->whereNotNull('telegram_id')->count(),
            'played' => $people()->whereExists(Play::selectRaw('1')->whereColumn('plays.user_id', 'users.id')
                ->where('plays.started_at', '>', Message::from('messages as m')->selectRaw('max(m.created_at)')
                    ->whereColumn('m.user_id', 'users.id')->where('m.intent', self::INTENT)->where('m.direction', 'out')))->count(),
        ];
    }

    private function eligible(): Builder
    {
        return User::query()
            ->whereNotNull('wa_id')->whereNull('telegram_id')
            ->where('status', 'active')
            ->where('notify_daily', true)
            ->where('bot_paused', false)
            ->where('is_test', false)
            ->where('last_inbound_at', '<', now()->subDay())
            ->whereIn('id', Play::select('user_id'))
            ->whereNotIn('id', $this->invites()->where('delivery_status', '!=', 'failed')->select('user_id'))
            // Si falló se puede reintentar, pero no enseguida: si no, los mismos números trabarían cada envío.
            ->whereNotIn('id', $this->invites()->where('created_at', '>', now()->subDay())->select('user_id'));
    }

    private function invites(): Builder
    {
        return Message::query()->where('intent', self::INTENT)->where('direction', 'out')
            ->where('created_at', '>', now()->subDays(self::COOLDOWN_DAYS));
    }
}
