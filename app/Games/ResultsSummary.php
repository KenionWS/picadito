<?php

namespace App\Games;

use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Bot\RankingReplies;
use App\Jobs\SendResultsBroadcast;
use App\Models\DailyChallenge;
use App\Models\Play;
use App\Models\ResultsBroadcast;
use App\Models\ResultsDelivery;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Sleep;

/**
 * Resumen diario de resultados (sección 6). Lo dispara el cron results:send o el botón del admin:
 * los dos crean un results_broadcasts y encolan el mismo envío.
 *
 * Recibe el resumen quien terminó la partida del día, está activo, no lo desactivó, no tiene el bot pausado,
 * no lo recibió todavía ese día y escribió en las últimas 23 h 50 min (ventana de 24 h con margen).
 */
class ResultsSummary
{
    /** Margen sobre la ventana de 24 h para que el envío termine antes de que cierre. */
    public const WINDOW_MINUTES = 23 * 60 + 50;

    public function __construct(
        private Rankings $rankings,
        private RankingReplies $rankingReplies,
        private ChallengePublisher $publisher,
        private GameClock $clock,
        private BotTexts $texts,
        private Sender $sender,
    ) {}

    public function start(string $day, string $triggeredBy, ?int $adminUserId = null): ResultsBroadcast
    {
        $broadcast = ResultsBroadcast::create([
            'game_day' => $day,
            'triggered_by' => $triggeredBy,
            'admin_user_id' => $adminUserId,
            'status' => 'queued',
        ]);

        SendResultsBroadcast::dispatch($broadcast->id);

        return $broadcast;
    }

    /** Usuarios que hoy recibirían el resumen. */
    public function eligible(DailyChallenge $challenge): Builder
    {
        return User::query()
            ->where('status', 'active')
            ->where('notify_results', true)
            ->where('bot_paused', false)
            ->where('is_test', false)
            ->where('last_inbound_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
            ->whereIn('id', Play::select('user_id')->where('daily_challenge_id', $challenge->id)->whereIn('status', Rankings::FINISHED))
            ->whereNotIn('id', ResultsDelivery::select('user_id')->whereDate('game_day', $challenge->game_day->toDateString()));
    }

    /** Cuerpo del envío (corre en la cola). */
    public function run(ResultsBroadcast $broadcast): void
    {
        $day = $broadcast->game_day->toDateString();
        $challenge = DailyChallenge::whereDate('game_day', $day)->where('status', '!=', 'voided')->first();

        if (! $challenge) {
            $broadcast->update(['status' => 'done', 'started_at' => now(), 'finished_at' => now()]);

            return;
        }

        $users = $this->eligible($challenge)->orderBy('id')->get();
        $broadcast->update(['status' => 'sending', 'started_at' => now(), 'eligible' => $users->count()]);

        $shared = $this->sharedContent($challenge);
        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        $pause = (int) (1_000_000 / max(1, (int) config('picadito.results_per_second', 20)));

        foreach ($users as $user) {
            $outcome = $this->deliver($broadcast, $challenge, $user->fresh(), $shared);
            if ($outcome !== null) {
                $counts[$outcome]++;
                if ($outcome !== 'skipped') {
                    Sleep::usleep($pause); // máximo 20 mensajes por segundo
                }
            }
        }

        $broadcast->update($counts + ['status' => 'done', 'finished_at' => now()]);
    }

    /** Mensaje del resumen para un usuario (también sirve para la vista previa del admin). */
    public function message(DailyChallenge $challenge, User $user, ?array $shared = null): OutboundMessage
    {
        $shared ??= $this->sharedContent($challenge);
        $daily = $this->rankings->dailyStanding($challenge, $user) ?? ['position' => '-', 'score' => 0];
        $weekly = $this->rankings->weeklyStanding($challenge->game_day->toDateString(), $user) ?? ['position' => '-', 'players' => '-'];

        $leagues = '';
        foreach ($this->rankings->leaguesOf($user, 2) as $league) {
            $standing = $this->rankings->dailyStanding($challenge, $user, $this->rankings->memberIds($league));
            if ($standing) {
                $leagues .= "\n".$this->texts->get('results_league_line', [
                    'league' => $league->name, 'position' => $standing['position'], 'players' => $standing['players'],
                ]);
            }
        }

        $body = $this->texts->get('results_summary', $shared + [
            'position' => $daily['position'],
            'score' => $daily['score'],
            'streak' => $user->current_streak,
            'streak_days' => BotUi::days($user->current_streak),
            'week_position' => $weekly['position'],
            'week_players' => $weekly['players'],
            'leagues' => $leagues,
        ]);

        return OutboundMessage::buttons($body, [
            'RANKING' => $this->texts->get('btn_ranking'),
            'LIGAS' => $this->texts->get('btn_leagues'),
        ]);
    }

    /** Lo que es igual para todos: juego, número, jugadores, % de victorias, top 5 y el juego de mañana. */
    public function sharedContent(DailyChallenge $challenge): array
    {
        $tomorrowDay = CarbonImmutable::parse($challenge->game_day->toDateString())->addDay()->toDateString();
        $tomorrow = $this->publisher->gameTypeFor($tomorrowDay);

        return [
            'game' => $challenge->snapshot['_meta']['name'] ?? '',
            'number' => $challenge->number,
            'top' => $this->rankingReplies->rows($this->rankings->dailyTop($challenge, 5), 'score'),
            'tomorrow' => $tomorrow ? trim($tomorrow->name.' '.$tomorrow->emoji) : $this->texts->get('results_tomorrow_unknown'),
        ] + $this->rankings->dailyStats($challenge);
    }

    /** @return 'sent'|'failed'|'skipped'|null null si otro envío ya se lo mandó */
    private function deliver(ResultsBroadcast $broadcast, DailyChallenge $challenge, User $user, array $shared): ?string
    {
        // Se revisa de nuevo justo antes de mandar: la ventana pudo cerrar o el usuario pudo cambiar algo.
        $skip = match (true) {
            $user->last_inbound_at === null || $user->last_inbound_at->lt(now()->subMinutes(self::WINDOW_MINUTES)) => 'window_closed',
            ! $user->notify_results || $user->status !== 'active' => 'opted_out',
            $user->bot_paused => 'bot_paused',
            default => null,
        };

        // La fila se crea antes de mandar: la clave única (game_day, user_id) evita un doble envío
        // aunque corran dos broadcasts a la vez.
        try {
            $delivery = ResultsDelivery::create([
                'broadcast_id' => $broadcast->id,
                'game_day' => $challenge->game_day->toDateString(),
                'user_id' => $user->id,
                'status' => $skip ? 'skipped' : 'sent',
                'skip_reason' => $skip,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($skip) {
            return 'skipped';
        }

        [$message] = $this->sender->send($user, [$this->message($challenge, $user, $shared)], 'results_summary');
        $failed = $message->delivery_status === 'failed';
        $delivery->update(['message_id' => $message->id, 'status' => $failed ? 'failed' : 'sent']);

        return $failed ? 'failed' : 'sent';
    }
}
