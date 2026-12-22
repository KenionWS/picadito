<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Games\Rankings;
use App\Models\DailyChallenge;
use App\Models\Play;
use App\Models\RivalMatch;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\WhatsApp\Sender;

/**
 * El desafío entre dos personas: una manda su resultado y la otra entra por ese link. Cuando la segunda termina, a las
 * dos les llega por Telegram quién ganó, con una animación de la carita para mandarle al otro.
 */
class Rivals
{
    /** Diferencia de puntos desde la que es "de hijo", y hasta la que es "por un pelito". */
    private const CRUSHED = 30;

    private const CLOSE = 5;

    /** Ganarle tantas seguidas también es "de hijo", por la diferencia que sea. */
    private const STREAK = 3;

    /** Avisos por día a quien desafió: un link en un grupo grande no puede llenarle el chat. */
    private const MAX_NOTICES = 10;

    public function __construct(
        private GameClock $clock,
        private BotTexts $texts,
        private BotUi $ui,
        private Sender $sender,
    ) {}

    /** Entró por /start j-<código>-<número>. Solo vale el desafío de hoy, y si quien lo mandó ya lo terminó. */
    public function accept(User $rival, string $input): void
    {
        if (! preg_match('/^jugar ([a-z0-9]{4,12}) (\d{1,6})$/i', trim($input), $m)) {
            return;
        }
        $challenger = User::where('referral_code', strtoupper($m[1]))->where('id', '!=', $rival->id)
            ->where('status', 'active')->where('is_test', false)->first();
        $challenge = DailyChallenge::where('number', (int) $m[2])->whereDate('game_day', $this->clock->gameDay())->where('status', '!=', 'voided')->first();
        if (! $challenger || ! $challenge || $rival->is_test || $this->score($challenger, $challenge->id) === null) {
            return;
        }

        // Si se desafiaron los dos, es el mismo duelo.
        $exists = RivalMatch::where('daily_challenge_id', $challenge->id)
            ->where(['challenger_id' => $rival->id, 'rival_id' => $challenger->id])->exists();
        if (! $exists) {
            RivalMatch::createOrFirst(['daily_challenge_id' => $challenge->id, 'challenger_id' => $challenger->id, 'rival_id' => $rival->id]);
        }
    }

    /** Terminó el juego del día (o ya lo había terminado): cierra los desafíos que aceptó y agrega cómo salieron. */
    public function settle(User $rival, BotReply $reply): BotReply
    {
        $challengeId = Play::whereKey($reply->playId)->value('daily_challenge_id');
        $matches = RivalMatch::with(['challenger', 'challenge.gameType'])->where('rival_id', $rival->id)
            ->where('daily_challenge_id', $challengeId)->whereNull('resolved_at')->orderBy('id')->get();
        $notices = [];

        foreach ($matches as $match) {
            [$theirs, $mine] = [$this->score($match->challenger, $challengeId), $this->score($rival, $challengeId)];
            if ($theirs === null || $mine === null) {
                continue;
            }
            $match->update(['challenger_score' => $theirs, 'rival_score' => $mine, 'resolved_at' => now()]);
            $match->setRelation('rival', $rival);

            $reply = $reply->append($this->message($match, $rival));
            if ($this->canNotify($match->challenger)) {
                $notices[] = [$match->challenger, $this->message($match, $match->challenger)];
            }
        }

        return $notices ? $reply->after(function () use ($notices) {
            foreach ($notices as [$user, $message]) {
                $this->sender->send($user, [$message], 'rival_result');
            }
        }) : $reply;
    }

    /** La animación, quién ganó y el botón para mandárselo al otro por WhatsApp. */
    private function message(RivalMatch $match, User $viewer): OutboundMessage
    {
        $winnerId = $match->winnerId();
        $challengerFirst = $winnerId === null || $winnerId === $match->challenger_id;
        [$winner, $loser] = $challengerFirst ? [$match->challenger, $match->rival] : [$match->rival, $match->challenger];
        $scores = [$match->challenger_score, $match->rival_score];
        $diff = abs($scores[0] - $scores[1]);
        $streak = $winnerId === null ? 0 : $this->streak($match, $winnerId);

        [$animation, $key] = match (true) {
            $winnerId === null => ['empate', 'rival_tie'],
            $streak >= self::STREAK => ['hijo', 'rival_streak'],
            $diff >= self::CRUSHED => ['hijo', 'rival_crushed'],
            $diff <= self::CLOSE => ['pelito', 'rival_close'],
            default => ['gano', 'rival_won'],
        };
        $text = $this->texts->get($key, [
            'winner' => $winner->displayName(),
            'loser' => $loser->displayName(),
            'high' => max($scores),
            'low' => min($scores),
            'game' => $match->challenge->gameType->name,
            'wins' => $streak,
        ]);

        return OutboundMessage::animation(asset("animaciones/$animation.mp4"), $text, $this->texts->get('btn_share_whatsapp'),
            BotUi::waShareUrl($text."\n\n👉 ".$this->ui->shareLink($viewer, $match->challenge)));
    }

    /** Cuántas seguidas le ganó, contando esta. */
    private function streak(RivalMatch $match, int $winnerId): int
    {
        $pair = [$match->challenger_id, $match->rival_id];

        return RivalMatch::whereNotNull('resolved_at')->whereIn('challenger_id', $pair)->whereIn('rival_id', $pair)
            ->where('id', '<=', $match->id)->orderByDesc('id')->limit(50)->get()
            ->takeWhile(fn (RivalMatch $m) => $m->winnerId() === $winnerId)->count();
    }

    private function canNotify(User $user): bool
    {
        return $user->status === 'active' && ! $user->bot_paused && $user->channel() === 'telegram' && $user->isReachable()
            && RivalMatch::where('challenger_id', $user->id)
                ->where('resolved_at', '>=', now()->subDay())->count() <= self::MAX_NOTICES;
    }

    private function score(User $user, int $challengeId): ?int
    {
        return Play::where('user_id', $user->id)->where('daily_challenge_id', $challengeId)
            ->whereIn('status', Rankings::FINISHED)->value('score');
    }
}
