<?php

namespace App\Games;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Bot\Stickers;
use App\Models\DailyChallenge;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\Support\TextNormalizer;
use App\Telegram\DuelTable;
use Illuminate\Support\Collection;

/**
 * Carga el desafío del día, la partida del usuario y el módulo del juego; llama al módulo
 * y persiste estado, jugadas y puntaje. No conoce las reglas de ningún juego.
 */
class GameEngine
{
    /** Cuántos puestos del ranking se muestran al terminar. */
    private const FINISHED_TOP = 5;

    public function __construct(
        private GameRegistry $registry,
        private ChallengePublisher $publisher,
        private GameClock $clock,
        private BotTexts $texts,
        private BotUi $ui,
        private Rankings $rankings,
        private Streaks $streaks,
        private Stickers $stickers,
        private Settings $settings,
    ) {}

    /** El desafío del día de juego actual. El simulador con fecha fija no publica: solo lee. */
    public function todayChallenge(): ?DailyChallenge
    {
        $day = $this->clock->gameDay();

        $challenge = $this->clock->isTraveling()
            ? DailyChallenge::whereDate('game_day', $day)->first()
            : $this->publisher->ensureForDay($day);

        return $challenge && $challenge->status !== 'voided' ? $challenge : null;
    }

    /** JUGAR: arranca o retoma la partida del día; si ya jugó, muestra su resultado. */
    public function play(User $user): BotReply
    {
        $challenge = $this->todayChallenge();
        if (! $challenge) {
            return BotReply::text($this->texts->get('no_challenge'), 'play');
        }

        $this->abandonStalePlays($user, $challenge);
        $module = $this->module($challenge);
        $session = $this->session($user);
        $play = Play::where('user_id', $user->id)->where('daily_challenge_id', $challenge->id)->first();

        if ($play && $play->status !== 'in_progress') {
            $session->set('idle');

            $text = $this->alreadyPlayedText($play, $challenge);
            $extra = $this->ui->extraButton($user) + ($user->channel() === 'telegram' ? DuelTable::duelButton($this->texts) : []);

            return new BotReply([$extra ? OutboundMessage::buttons($text, $extra) : OutboundMessage::text($text)], 'already_played', true, $play->id);
        }

        if ($play) {
            $session->set('in_game', ['play_id' => $play->id]);
            $messages = [OutboundMessage::text($this->texts->get('resume')), ...$module->intro($challenge->snapshot, $play->state)];

            return new BotReply($messages, 'play_resume', true, $play->id);
        }

        $state = $module->initialState($challenge->snapshot);
        $play = Play::create([
            'user_id' => $user->id,
            'daily_challenge_id' => $challenge->id,
            'status' => 'in_progress',
            'state' => $state,
            'started_at' => $this->clock->now(),
        ]);
        $session->set('in_game', ['play_id' => $play->id]);

        return new BotReply($module->intro($challenge->snapshot, $state), 'play_start', true, $play->id);
    }

    /**
     * Una jugada de la partida en curso.
     *
     * @return BotReply|null null si la sesión no tiene una partida en curso válida (el Router sigue)
     */
    public function move(User $user, UserSession $session, string $input): ?BotReply
    {
        $play = Play::find($session->context['play_id'] ?? 0);
        if (! $play || $play->user_id !== $user->id) {
            $session->set('idle');

            return null;
        }

        $challenge = $play->challenge;

        // Cambio de día con una partida a medias: la vieja queda abandoned y se ofrece la nueva.
        // Puede que el cron de publicación ya la haya abandonado; igual se avisa.
        if ($play->status === 'abandoned' || ($play->status === 'in_progress' && $challenge->game_day->toDateString() !== $this->clock->gameDay())) {
            $play->update(['status' => 'abandoned', 'score' => 0]);
            $session->set('idle');
            if (TextNormalizer::normalize($input) === 'jugar') {
                return null; // ya pidió el nuevo (por ejemplo, desde el aviso diario): el Router lo arranca
            }
            $body = $this->texts->get('day_changed');

            return new BotReply([OutboundMessage::buttons($body, ['JUGAR' => $this->texts->get('btn_play')])], 'day_changed', true, $play->id);
        }

        if ($play->status !== 'in_progress') {
            $session->set('idle');

            return null;
        }

        $module = $this->module($challenge);
        $result = $module->handleInput($challenge->snapshot, $play->state, $input);

        PlayMove::create([
            'play_id' => $play->id,
            'move_no' => (int) $play->moves()->max('move_no') + 1,
            'input_raw' => mb_substr($input, 0, 500),
            'input_normalized' => mb_substr(TextNormalizer::normalize($input), 0, 500),
            'result' => ['valid' => $result->valid, 'finished' => $result->finished, 'outcome' => $result->outcome] + $result->detail,
        ]);

        $play->state = $result->state;
        $play->attempts = $result->attempts;
        $play->hints_used = $result->hintsUsed;

        if (! $result->finished) {
            $play->save();

            return new BotReply($result->messages, $result->valid ? 'move' : 'move_invalid', true, $play->id);
        }

        return $this->finish($user, $session, $play, $challenge, $module, $result);
    }

    /** REGLAS: las del juego en curso o, si no hay, las del juego de hoy. */
    public function rules(User $user): BotReply
    {
        $session = $this->session($user);
        $play = $session->state === 'in_game' ? Play::find($session->context['play_id'] ?? 0) : null;
        $challenge = $play?->challenge ?? $this->todayChallenge();

        if (! $challenge) {
            return BotReply::text($this->texts->get('no_challenge'), 'rules');
        }

        return BotReply::text($this->rulesText($challenge->snapshot), 'rules');
    }

    public function rulesText(array $snapshot): string
    {
        $meta = $snapshot['_meta'] ?? [];

        return $this->texts->get('rules_header', ['game' => $meta['name'] ?? '', 'emoji' => $meta['emoji'] ?? ''])
            ."\n".($snapshot['rules_text'] ?? '');
    }

    /**
     * Lo que se manda al terminar: el sticker de reacción (si están prendidos), un mensaje que arranca invitando al
     * juego extra de Telegram y sigue con la solución que devuelve el módulo, el resultado, el ranking del día, el link para invitar y los botones. Con share_message_enabled prendido, el
     * link no va ahí sino en un segundo mensaje, con el texto para reenviar.
     *
     * @param  array{position:int,players:int}  $rank
     * @param  Collection<int,object>  $top  filas de Rankings::dailyTop
     * @param  ?DailyChallenge  $challenge  para que el link lleve a la página del desafío; null en una partida de prueba
     * @param  ?array{title:string,url:string}  $challengeButton  en Telegram, lo que abre el botón de invitar
     * @return OutboundMessage[]
     */
    public function finishedMessages(User $user, GameModule $module, MoveResult $result, int $score, string $share, array $rank, Collection $top, int $streak,
        ?DailyChallenge $challenge = null, ?array $challengeButton = null): array
    {
        // Quien quedó más abajo del top también se ve, con su puesto.
        if (! $top->contains('user_id', $user->id)) {
            $top = $top->push((object) ['user_id' => $user->id, 'alias' => $user->displayName(), 'score' => $score, 'position' => $rank['position']]);
        }

        $summary = $this->texts->get($result->outcome === 'won' ? 'result_won' : 'result_lost', [
            'score' => $score,
            'position' => $rank['position'],
            'players' => $rank['players'],
            'streak' => $streak,
            'streak_days' => BotUi::days($streak),
        ]);

        $moduleText = implode("\n\n", array_map(fn (OutboundMessage $m) => $m->body, $result->messages));
        [$invite, $extraButton] = $this->ui->extraInvite($user);
        $body = trim($invite."\n\n".trim($moduleText."\n\n".$summary));
        $shareApart = (bool) $this->settings->get('share_message_enabled', false);
        $closing = $this->texts->get('result_ranking', ['rows' => $this->ui->rankingRows($top, 'score', $user)])
            ."\n\n".($shareApart
                ? $this->texts->get('after_game')
                : $this->texts->get('after_game_link', ['link' => $this->ui->shareLink($user, $challenge)]));
        $sticker = $this->stickers->message(Stickers::forResult($module->code(), $result->outcome, $score));

        // Un mensaje con botones admite menos texto: si no entra todo, el resultado va aparte y entero.
        $separate = mb_strlen($body."\n\n".$closing) > config('whatsapp.limits.interactive_body');

        return [
            ...($sticker ? [$sticker] : []),
            ...($separate ? [OutboundMessage::text($body)] : []),
            OutboundMessage::buttons($separate ? $closing : $body."\n\n".$closing, [
                ...$extraButton,
                'DUELO' => $this->texts->get('btn_duel'),
                'INVITAR' => $this->texts->get('btn_invite'),
            ], $challengeButton ? ['INVITAR' => $challengeButton] : [], [['id' => 'RANKING', 'title' => $this->texts->get('btn_ranking')]]), // en WhatsApp no entra: el ranking ya va en el texto
            ...($shareApart ? [OutboundMessage::text($share)] : []),
        ];
    }

    // --- internos ---------------------------------------------------------------------------

    private function finish(User $user, UserSession $session, Play $play, DailyChallenge $challenge, GameModule $module, MoveResult $result): BotReply
    {
        $score = $module->score($challenge->snapshot, $result->state, $result->outcome);
        $shareText = $module->shareText($challenge->snapshot, $result->state, $challenge->number, $score);
        $share = $shareText."\n".$this->texts->get('share_link', ['link' => $this->ui->shareLink($user, $challenge)]);

        $play->fill([
            'status' => $result->outcome,
            'score' => $score,
            'share_text' => $share,
            'finished_at' => $this->clock->now(),
        ])->save();

        $this->streaks->recordFinishedPlay($user, $challenge->game_day->toDateString());
        $session->set('idle');

        $rank = $this->rankings->dailyStanding($challenge, $user);
        $top = $this->rankings->dailyTop($challenge, self::FINISHED_TOP, $user);

        return new BotReply($this->finishedMessages($user, $module, $result, $score, $share, $rank, $top, $user->current_streak,
            $challenge, $this->ui->challengeButton($user, $play, $challenge, $shareText)), 'play_finished', true, $play->id);
    }

    private function alreadyPlayedText(Play $play, DailyChallenge $challenge): string
    {
        $rank = $this->rankings->dailyStanding($challenge, $play->user) ?? ['position' => '-', 'players' => 0];

        return $this->texts->get('already_played', [
            'game' => $challenge->snapshot['_meta']['name'] ?? '',
            'score' => $play->score ?? 0,
            'position' => $rank['position'],
            'players' => $rank['players'],
            'next_in' => $this->clock->timeToNext(),
        ]);
    }

    /** Partidas a medias de días anteriores quedan abandoned (0 puntos, no suman racha). */
    private function abandonStalePlays(User $user, DailyChallenge $today): void
    {
        Play::where('user_id', $user->id)->where('status', 'in_progress')
            ->where('daily_challenge_id', '!=', $today->id)
            ->update(['status' => 'abandoned', 'score' => 0]);
    }

    private function module(DailyChallenge $challenge): GameModule
    {
        return $this->registry->get($challenge->snapshot['_meta']['game']);
    }

    private function session(User $user): UserSession
    {
        return UserSession::firstOrCreate(['user_id' => $user->id], ['state' => 'idle']);
    }
}
