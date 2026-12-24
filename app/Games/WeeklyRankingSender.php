<?php

namespace App\Games;

use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Models\Play;
use App\Models\User;
use App\Models\WeeklyNotice;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\TelegramRanking;
use App\WhatsApp\Sender;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Sleep;

/**
 * Ranking de la semana, los domingos a la hora de weekly_hour. El juego del domingo sigue abierto hasta la salida del
 * lunes, así que el mensaje aclara que todavía se puede sumar.
 *
 * Lo recibe quien sumó puntos esa semana (en el juego del día o, si está en Telegram, en los extras) y no apagó los
 * resúmenes con RESULTADOS NO. Por WhatsApp sale solo si weekly_whatsapp está prendido, y a quien escribió en las últimas 24 h.
 */
class WeeklyRankingSender
{
    private const TOP = 10;

    /** Margen mínimo sobre las 24 h: la ventana se revisa justo antes de cada envío. */
    private const WINDOW_MINUTES = 23 * 60 + 58;

    public function __construct(
        private Rankings $rankings,
        private TelegramRanking $extras,
        private GameClock $clock,
        private Settings $settings,
        private BotTexts $texts,
        private Sender $sender,
        private BotUi $ui,
    ) {}

    /**
     * Manda los pendientes. Si se acaba el tiempo, los que faltan salen en la corrida siguiente.
     *
     * @return array{sent: int, failed: int}
     */
    public function run(int $maxSeconds = 40): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        $moment = $this->settings->get('weekly_auto', true) ? $this->clock->dueAt((string) $this->settings->get('weekly_hour', '20:00')) : null;
        if (! $moment?->isSunday()) {
            return $counts;
        }

        $shared = $this->sharedContent($moment->toDateString());
        $started = microtime(true);
        $pause = (int) (1_000_000 / max(1, (int) config('bocho.results_per_second', 20)));

        foreach ($this->eligible($shared)->orderBy('id')->pluck('id') as $id) {
            if (microtime(true) - $started > $maxSeconds) {
                break;
            }
            // Se revisa de nuevo justo antes: pudo cerrarse la ventana, o la persona darse de baja.
            $user = $this->eligible($shared)->find($id);
            $outcome = $user ? $this->deliver($user, $shared) : null;
            if ($outcome) {
                $counts[$outcome]++;
                Sleep::usleep($pause);
            }
        }

        return $counts;
    }

    /** @return array{day:string,from:string,to:string,weekly:Collection,extras:Collection} */
    public function sharedContent(string $day): array
    {
        [$from, $to] = $this->rankings->weekRange($day);

        return ['day' => $day, 'from' => $from, 'to' => $to, 'weekly' => $this->rankings->weekly($day), 'extras' => $this->extras->week($day)];
    }

    private function eligible(array $shared): Builder
    {
        return User::query()
            ->where('status', 'active')
            ->where('notify_results', true)
            ->where('bot_paused', false)
            ->where('is_test', false)
            ->reachable(self::WINDOW_MINUTES)
            ->when(! $this->settings->get('weekly_whatsapp', false), fn ($q) => $q->onTelegram())
            ->where(fn ($q) => $q->whereIn('id', $shared['weekly']->pluck('user_id'))
                ->orWhere(fn ($q) => $q->onTelegram()->whereIn('id', $shared['extras']->pluck('user_id'))))
            ->whereNotIn('id', WeeklyNotice::select('user_id')->whereDate('week_start', $shared['from']));
    }

    public function message(User $user, array $shared): OutboundMessage
    {
        $weekly = $shared['weekly'];
        $mine = $weekly->firstWhere('user_id', $user->id);

        $leagues = '';
        foreach ($mine ? $this->rankings->leaguesOf($user, 2) : [] as $league) {
            // Copias: withPositions cambia el puesto de cada fila, y estas son las del ranking general.
            $members = $weekly->whereIn('user_id', $this->rankings->memberIds($league))->map(fn ($row) => clone $row);
            $leagues .= "\n".$this->texts->get('results_league_line', [
                'league' => $league->name, 'players' => $members->count(),
                'position' => $this->rankings->withPositions($members, 'points')->firstWhere('user_id', $user->id)->position,
            ]);
        }

        $extras = $user->channel() === 'telegram' && $shared['extras']->isNotEmpty()
            ? $this->texts->get('weekly_summary_extras', ['rows' => $this->rows($shared['extras'], $user, 5)])
            : '';

        $body = $this->texts->get('weekly_summary', [
            'from' => CarbonImmutable::parse($shared['from'])->format('d/m'),
            'to' => CarbonImmutable::parse($shared['to'])->format('d/m'),
            'rows' => $weekly->isEmpty() ? $this->texts->get('extras_ranking_nobody') : $this->rows($weekly, $user, self::TOP),
            'me' => $mine
                ? $this->texts->get('ranking_me_weekly', ['position' => $mine->position, 'players' => $weekly->count(), 'points' => $mine->points, 'max' => 700])
                : $this->texts->get('ranking_me_weekly_none'),
            'leagues' => $leagues,
            'extras' => $extras,
            'hour' => (string) $this->settings->get('release_hour', '08:00'),
        ]);

        $played = Play::where('user_id', $user->id)->whereIn('status', Rankings::FINISHED)
            ->whereRelation('challenge', fn ($q) => $q->whereDate('game_day', $shared['day']))->exists();

        return OutboundMessage::buttons($body, ($played ? [] : ['JUGAR' => $this->texts->get('btn_play')]) + $this->ui->rankingButton($user));
    }

    /** El top y, si quedó más abajo, también la persona con su puesto. */
    private function rows(Collection $all, User $user, int $limit): string
    {
        $rows = $all->take($limit);
        $mine = $all->firstWhere('user_id', $user->id);
        if ($mine && ! $rows->contains('user_id', $user->id)) {
            $rows->push($mine);
        }

        return $this->ui->rankingRows($rows, 'points', $user);
    }

    /** @return 'sent'|'failed'|null null si otra corrida ya se lo mandó */
    private function deliver(User $user, array $shared): ?string
    {
        $message = $this->message($user, $shared);

        // La fila se crea antes de mandar: la clave única evita el doble envío.
        try {
            $notice = WeeklyNotice::create(['week_start' => $shared['from'], 'user_id' => $user->id, 'status' => 'failed']);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        [$sent] = $this->sender->send($user, [$message], 'weekly_summary');
        $status = $sent->delivery_status === 'failed' ? 'failed' : 'sent';
        $notice->update(['message_id' => $sent->id, 'status' => $status]);

        return $status;
    }
}
