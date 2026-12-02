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

/**
 * Publica el desafío de un día de juego: cierra los anteriores (las partidas a medias pasan a abandoned),
 * elige el juego (override por fecha o calendario semanal), toma contenido aprobado y congela el snapshot.
 * Es idempotente: si el desafío del día ya existe, lo devuelve.
 */
class ChallengePublisher
{
    public function __construct(private GameRegistry $registry) {}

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

    /** Cierra los desafíos live de días anteriores. */
    public function closeBefore(string $day): void
    {
        DailyChallenge::where('status', 'live')->whereDate('game_day', '<', $day)->get()
            ->each(function (DailyChallenge $challenge) {
                $challenge->plays()->where('status', 'in_progress')->update(['status' => 'abandoned', 'score' => 0]);
                $challenge->update(['status' => 'closed', 'closed_at' => now()]);
            });
    }

    private function publish(string $day, GameType $gameType): ?DailyChallenge
    {
        $this->closeBefore($day);

        // Primero el contenido asignado a mano (scheduled); si no, el aprobado más viejo.
        $content = ContentItem::where('game_type_id', $gameType->id)->where('status', 'scheduled')->orderBy('id')->lockForUpdate()->first()
            ?? ContentItem::where('game_type_id', $gameType->id)->where('status', 'approved')->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();

        if (! $content) {
            return null;
        }

        $module = $this->registry->get($gameType->code);
        $config = array_merge($gameType->config ?? [], ['rules_text' => $gameType->rules_text]);
        $snapshot = $module->buildChallenge($content->payload, $config);
        $snapshot['_meta'] = ['game' => $gameType->code, 'name' => $gameType->name, 'emoji' => $gameType->emoji];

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
