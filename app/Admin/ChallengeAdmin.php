<?php

namespace App\Admin;

use App\Bot\BotKernel;
use App\Bot\BotUi;
use App\Bot\OutboundMessage;
use App\Games\ChallengePublisher;
use App\Games\GameRegistry;
use App\Games\Rankings;
use App\Games\ResultsSummary;
use App\Games\Streaks;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\Message;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\ResultsDelivery;
use App\Models\ScheduleOverride;
use App\Models\User;
use App\Models\UserSession;
use App\Support\BotTexts;
use App\Support\TextNormalizer;
use App\WhatsApp\Sender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Lo que el admin hace sobre un desafío publicado: ver cómo va, aceptar respuestas, anularlo o reemplazarlo. */
class ChallengeAdmin
{
    public function __construct(
        private GameRegistry $registry,
        private ChallengePublisher $publisher,
        private Streaks $streaks,
        private BotTexts $texts,
        private BotUi $ui,
        private Sender $sender,
    ) {}

    public function stats(DailyChallenge $challenge): array
    {
        $plays = $challenge->plays()->whereHas('user', fn ($q) => $q->where('is_test', false))->get(['id', 'status', 'score']);
        $finished = $plays->whereIn('status', Rankings::FINISHED);
        $won = $finished->where('status', 'won');

        $buckets = array_fill_keys(['0–19', '20–39', '40–59', '60–79', '80–100'], 0);
        foreach ($finished as $play) {
            $buckets[array_keys($buckets)[min(4, intdiv((int) $play->score, 20))]]++;
        }

        // Respuestas: incorrectas más comunes y las que se aceptaron por parecido (typos).
        $moves = PlayMove::whereIn('play_id', $plays->pluck('id'))->get(['input_raw', 'input_normalized', 'result']);
        $wrong = [];
        $fuzzy = [];
        foreach ($moves as $move) {
            $result = $move->result ?? [];
            if (($result['valid'] ?? true) && ($result['correct'] ?? null) === false && $move->input_normalized !== '') {
                $wrong[$move->input_normalized] ??= ['input' => $move->input_raw, 'count' => 0];
                $wrong[$move->input_normalized]['count']++;
            }
            if (! empty($result['fuzzy'])) {
                $fuzzy[$move->input_normalized] ??= ['input' => $move->input_raw, 'count' => 0];
                $fuzzy[$move->input_normalized]['count']++;
            }
        }
        $byCount = fn ($a, $b) => $b['count'] <=> $a['count'];
        uasort($wrong, $byCount);
        uasort($fuzzy, $byCount);

        return [
            'players' => $plays->count(),
            'finished' => $finished->count(),
            'in_progress' => $plays->where('status', 'in_progress')->count(),
            'win_pct' => $finished->count() ? (int) round(100 * $won->count() / $finished->count()) : null,
            'avg_score' => $finished->count() ? (int) round($finished->avg('score')) : null,
            'buckets' => $buckets,
            'wrong' => array_slice($wrong, 0, 15, true),
            'fuzzy' => array_slice($fuzzy, 0, 10, true),
        ];
    }

    /** Solo los juegos con respuesta libre (Adiviná quién, Emojis) aceptan respuestas nuevas. */
    public function canAcceptAnswers(DailyChallenge $challenge): bool
    {
        return array_key_exists('aliases', $challenge->snapshot);
    }

    /**
     * Agrega una respuesta válida al desafío (y al contenido) y recalcula las partidas que ahora ganan.
     * A los que siguen dentro de la ventana de 24 h se les avisa por WhatsApp.
     *
     * @return array{recalculated: int, notified: int}
     */
    public function acceptAnswer(DailyChallenge $challenge, string $answer): array
    {
        if (! $this->canAcceptAnswers($challenge)) {
            throw new RuntimeException('Este juego no tiene respuestas libres.');
        }
        $answer = trim($answer);
        if (TextNormalizer::normalize($answer) === '') {
            throw new RuntimeException('La respuesta está vacía.');
        }

        $changed = [];
        DB::transaction(function () use ($challenge, $answer, &$changed) {
            $snapshot = $challenge->snapshot;
            $known = array_map([TextNormalizer::class, 'normalize'], [$snapshot['answer'], ...$snapshot['aliases']]);
            if (! in_array(TextNormalizer::normalize($answer), $known, true)) {
                $snapshot['aliases'][] = $answer;
                $challenge->update(['snapshot' => $snapshot]);

                $content = $challenge->contentItem;
                $payload = $content->payload;
                $payload['aliases'] = [...($payload['aliases'] ?? []), $answer];
                $content->update(['payload' => $payload]);
            }

            $module = $this->registry->get($snapshot['_meta']['game']);
            $plays = $challenge->plays()->with('user')->whereIn('status', ['lost', 'in_progress'])->lockForUpdate()->get();

            foreach ($plays as $play) {
                $replay = $this->replay($challenge, $play);
                if ($replay['outcome'] !== 'won') {
                    continue;
                }

                $wasInProgress = $play->status === 'in_progress';
                $score = $module->score($challenge->snapshot, $replay['state'], 'won');
                $play->update([
                    'status' => 'won',
                    'state' => $replay['state'],
                    'attempts' => $replay['attempts'],
                    'hints_used' => $replay['hints'],
                    'score' => $score,
                    'share_text' => $module->shareText($challenge->snapshot, $replay['state'], $challenge->number, $score)
                        ."\n".$this->texts->get('share_link', ['link' => $this->ui->shareLink($play->user)]),
                    'finished_at' => $play->finished_at ?? now(),
                ]);

                if ($wasInProgress) {
                    $this->streaks->recordFinishedPlay($play->user, $challenge->game_day->toDateString());
                    $this->releaseSession($play);
                }
                $changed[] = $play;
            }

            AuditLog::record('challenge.answer_accepted', 'daily_challenge', $challenge->id, [
                'answer' => $answer, 'plays' => array_map(fn ($p) => $p->id, $changed),
            ]);
        });

        $notified = 0;
        foreach ($changed as $play) {
            $user = $play->user->fresh();
            if (! $user->is_test && $user->status === 'active' && ! $user->bot_paused
                && $user->last_inbound_at?->gte(now()->subMinutes(ResultsSummary::WINDOW_MINUTES))) {
                $this->sender->send($user, [OutboundMessage::text($this->texts->get('answer_accepted', [
                    'answer' => $answer, 'score' => $play->score,
                ]))], 'answer_accepted', $play->id);
                $notified++;
            }
        }

        return ['recalculated' => count($changed), 'notified' => $notified];
    }

    /** Vuelve a jugar los movimientos guardados con el snapshot actual. */
    public function replay(DailyChallenge $challenge, Play $play): array
    {
        $module = $this->registry->get($challenge->snapshot['_meta']['game']);
        $state = $module->initialState($challenge->snapshot);
        $out = ['state' => $state, 'outcome' => null, 'attempts' => 0, 'hints' => 0];

        foreach ($play->moves()->orderBy('move_no')->get() as $move) {
            $result = $module->handleInput($challenge->snapshot, $out['state'], $move->input_raw);
            $out = ['state' => $result->state, 'outcome' => $result->outcome, 'attempts' => $result->attempts, 'hints' => $result->hintsUsed];
            if ($result->finished) {
                break;
            }
        }

        return $out;
    }

    /** Anula el desafío: no cuenta para rankings ni corta rachas. */
    public function void(DailyChallenge $challenge, string $reason): int
    {
        return DB::transaction(function () use ($challenge, $reason) {
            $plays = $challenge->plays()->where('status', '!=', 'voided')->get();
            $challenge->plays()->update(['status' => 'voided']);
            $challenge->update(['status' => 'voided', 'closed_at' => now()]);
            $plays->each(fn (Play $play) => $this->releaseSession($play));

            AuditLog::record('challenge.voided', 'daily_challenge', $challenge->id, ['reason' => $reason, 'plays' => $plays->count()]);

            return $plays->count();
        });
    }

    /** Partidas de jugadores reales: si hay alguna, ya no se puede reemplazar el contenido. */
    public function realPlays(DailyChallenge $challenge): int
    {
        return $challenge->plays()->whereHas('user', fn ($q) => $q->where('is_test', false))->count();
    }

    /**
     * Cambia el juego o el contenido de un desafío publicado. Las partidas del simulador se borran siempre; las de
     * jugadores reales solo con $discardPlays (pueden volver a jugar el nuevo y se les recalcula la racha).
     */
    public function replace(DailyChallenge $challenge, ContentItem $content, bool $discardPlays = false): DailyChallenge
    {
        if ($challenge->status === 'voided') {
            throw new RuntimeException('El desafío está anulado.');
        }
        if (! $discardPlays && $this->realPlays($challenge) > 0) {
            throw new RuntimeException('Ya jugó gente este desafío: para cambiarlo marcá que se borren sus partidas.');
        }
        if (! in_array($content->status, ['approved', 'scheduled'], true)) {
            throw new RuntimeException('El contenido tiene que estar aprobado.');
        }
        if ($content->id === $challenge->content_item_id) {
            throw new RuntimeException('Ese es el contenido que ya está publicado.');
        }

        $day = $challenge->game_day->toDateString();

        $new = DB::transaction(function () use ($challenge, $content, $day, &$players) {
            $old = $challenge->contentItem;

            // Las partidas (del simulador o, si se pidió, de todos): se borran con sus movimientos y la marca en el chat.
            $plays = $challenge->plays()->get();
            $players = $plays->pluck('user_id')->unique();
            PlayMove::whereIn('play_id', $plays->pluck('id'))->delete();
            Message::whereIn('play_id', $plays->pluck('id'))->update(['play_id' => null]);
            $plays->each(fn (Play $play) => $this->releaseSession($play));
            Play::whereIn('id', $plays->pluck('id'))->delete();
            User::whereIn('id', $players)->get()->each(fn (User $user) => $this->streaks->recompute($user));

            ScheduleOverride::where('content_item_id', $content->id)->whereDate('game_day', '!=', $day)->update(['content_item_id' => null]);
            ScheduleOverride::updateOrCreate(['game_day' => $day], [
                'game_type_id' => $content->game_type_id,
                'content_item_id' => $content->id,
                'note' => 'Reemplazado desde el admin',
            ]);

            $challenge->delete();
            $old?->update(['status' => 'approved']);

            $new = $this->publisher->ensureForDay($day) ?? throw new RuntimeException('No se pudo publicar el contenido nuevo.');
            AuditLog::record('challenge.replaced', 'daily_challenge', $new->id, ['day' => $day, 'from' => $old?->id, 'to' => $content->id, 'plays_deleted' => $plays->count()]);

            return $new;
        });

        foreach ($players as $userId) {
            Cache::forget(BotKernel::afterGameKey($userId, $day));
        }

        return $new;
    }

    /** Si el jugador estaba en medio de esa partida, la sesión vuelve a idle. */
    private function releaseSession(Play $play): void
    {
        $session = UserSession::where('user_id', $play->user_id)->first();
        if ($session && $session->state === 'in_game' && ($session->context['play_id'] ?? null) === $play->id) {
            $session->set('idle');
        }
    }

    /** Conteos para el modal de "Enviar resultados". */
    public function resultsCounts(DailyChallenge $challenge, ResultsSummary $summary): array
    {
        $day = $challenge->game_day->toDateString();
        $finishedUsers = User::where('is_test', false)
            ->whereIn('id', Play::select('user_id')->where('daily_challenge_id', $challenge->id)->whereIn('status', Rankings::FINISHED));

        return [
            'eligible' => $summary->eligible($challenge)->count(),
            'received' => ResultsDelivery::whereDate('game_day', $day)->where('status', 'sent')->count(),
            'window_closed' => (clone $finishedUsers)->where('status', 'active')->where('notify_results', true)->where('bot_paused', false)
                ->where(fn ($q) => $q->whereNull('last_inbound_at')->orWhere('last_inbound_at', '<', now()->subMinutes(ResultsSummary::WINDOW_MINUTES)))
                ->whereNotIn('id', ResultsDelivery::select('user_id')->whereDate('game_day', $day))->count(),
            'opted_out' => (clone $finishedUsers)->where(fn ($q) => $q->where('notify_results', false)->orWhere('bot_paused', true)->orWhere('status', '!=', 'active'))->count(),
        ];
    }
}
