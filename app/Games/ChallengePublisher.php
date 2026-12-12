<?php

namespace App\Games;

use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use App\Models\ScheduleWeekly;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Publica el desafío de un día de juego: cierra los anteriores (las partidas a medias pasan a abandoned),
 * elige el juego (override por fecha o calendario semanal), toma contenido aprobado según la curva de
 * dificultad semanal y congela el snapshot.
 * Es idempotente: si el desafío del día ya existe, lo devuelve.
 */
class ChallengePublisher
{
    public function __construct(private GameRegistry $registry, private DifficultyCurve $curve) {}

    public function ensureForDay(string $day): ?DailyChallenge
    {
        $existing = DailyChallenge::whereDate('game_day', $day)->first();
        if ($existing) {
            return $existing;
        }

        $gameType = $this->gameTypeFor($day);
        if (! $gameType || ! $gameType->is_active || ! $this->registry->has($gameType->code)) {
            return null;
        }

        try {
            return DB::transaction(fn () => $this->publish($day, $gameType));
        } catch (UniqueConstraintViolationException) {
            // Otro proceso lo publicó al mismo tiempo.
            return DailyChallenge::whereDate('game_day', $day)->first();
        }
    }

    public function gameTypeFor(string $day): ?GameType
    {
        $override = ScheduleOverride::whereDate('game_day', $day)->first();
        if ($override) {
            return GameType::find($override->game_type_id);
        }

        $weekly = ScheduleWeekly::find(CarbonImmutable::parse($day)->isoWeekday());

        return $weekly ? GameType::find($weekly->game_type_id) : null;
    }

    /**
     * Contenido para ese día, en este orden:
     * 1. el asignado a mano a esa fecha en el calendario (override con content_item_id);
     * 2. uno marcado scheduled que no esté asignado a otra fecha;
     * 3. el aprobado más viejo con la dificultad que le toca al día según la curva semanal; si no hay, el de la
     *    dificultad más cercana (primero la menor, después la mayor), con una nota para el admin.
     *
     * @return array{0: ?ContentItem, 1: ?string} el contenido y, si hubo que cambiar de dificultad, la nota
     */
    public function pickContent(string $day, GameType $gameType): array
    {
        $override = ScheduleOverride::whereDate('game_day', $day)->first();
        if ($override?->content_item_id) {
            $assigned = ContentItem::whereKey($override->content_item_id)->where('game_type_id', $gameType->id)
                ->whereIn('status', ['scheduled', 'approved'])->lockForUpdate()->first();
            if ($assigned) {
                return [$assigned, null];
            }
        }

        $reserved = ScheduleOverride::whereNotNull('content_item_id')->whereDate('game_day', '!=', $day)->select('content_item_id');

        $scheduled = ContentItem::where('game_type_id', $gameType->id)->where('status', 'scheduled')
            ->whereNotIn('id', $reserved)->orderBy('id')->lockForUpdate()->first();
        if ($scheduled) {
            return [$scheduled, null];
        }

        $weekday = CarbonImmutable::parse($day)->isoWeekday();
        $target = $this->curve->forWeekday($weekday);
        foreach (DifficultyCurve::searchOrder($target) as $level) {
            $content = ContentItem::where('game_type_id', $gameType->id)->where('status', 'approved')
                ->where('difficulty', $level)->whereNotIn('id', $reserved)
                ->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
            if ($content) {
                return [$content, $level === $target ? null : DifficultyCurve::fallbackNote($weekday, $target, $level)];
            }
        }

        return [null, null];
    }

    public function contentFor(string $day, GameType $gameType): ?ContentItem
    {
        return $this->pickContent($day, $gameType)[0];
    }

    /** Cierra los desafíos live de días anteriores. */
    public function closeBefore(string $day): void
    {
        DailyChallenge::where('status', 'live')->whereDate('game_day', '<', $day)->get()
            ->each(function (DailyChallenge $challenge) {
                $challenge->plays()->where('status', 'in_progress')->update(['status' => 'abandoned', 'score' => 0]);
                $challenge->update(['status' => 'closed', 'closed_at' => now()]);
            });
    }

    /** Contenido + configuración del juego, tal como se congela al publicar. No guarda nada. */
    public function snapshot(GameType $gameType, ContentItem $content): array
    {
        $config = array_merge($gameType->config ?? [], ['rules_text' => $gameType->rules_text]);
        $snapshot = $this->registry->get($gameType->code)->buildChallenge($content->payload, $config);
        $snapshot['_meta'] = ['game' => $gameType->code, 'name' => $gameType->name, 'emoji' => $gameType->emoji,
            'difficulty' => $content->difficulty];

        return $snapshot;
    }

    private function publish(string $day, GameType $gameType): ?DailyChallenge
    {
        $this->closeBefore($day);

        [$content, $note] = $this->pickContent($day, $gameType);

        if (! $content) {
            return null;
        }
        if ($note) {
            Log::warning('Curva de dificultad: '.$note, ['day' => $day, 'game' => $gameType->code, 'content_item_id' => $content->id]);
        }

        $snapshot = $this->snapshot($gameType, $content);
        if ($note) {
            $snapshot['_meta']['difficulty_note'] = $note;
        }

        $challenge = DailyChallenge::create([
            'game_day' => $day,
            'number' => (int) DailyChallenge::max('number') + 1,
            'game_type_id' => $gameType->id,
            'content_item_id' => $content->id,
            'snapshot' => $snapshot,
            'status' => 'live',
            'published_at' => now(),
        ]);

        $content->update(['status' => 'used']);

        return $challenge;
    }
}
