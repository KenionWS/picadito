<?php

namespace App\Admin;

use App\Games\ChallengePublisher;
use App\Games\GameRegistry;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Previsión de los próximos días: qué juego toca y qué contenido saldría, simulando el mismo orden que usa
 * ChallengePublisher (asignado a la fecha → scheduled sin fecha → aprobado más viejo), consumiendo el banco día a día.
 */
class CalendarPlanner
{
    public function __construct(private ChallengePublisher $publisher, private GameRegistry $registry) {}

    /**
     * @return array<int, array{day: string, weekday: int, game: ?GameType, content: ?ContentItem, source: string, challenge: ?DailyChallenge, override: ?ScheduleOverride, problem: ?string}>
     */
    public function upcoming(string $from, int $days = 30): array
    {
        $start = CarbonImmutable::parse($from);
        $end = $start->addDays($days - 1);

        $challenges = DailyChallenge::with('contentItem')->whereBetween('game_day', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($c) => $c->game_day->toDateString());
        $overrides = ScheduleOverride::whereBetween('game_day', [$start->toDateString(), $end->toDateString()])
            ->get()->keyBy(fn ($o) => CarbonImmutable::parse($o->game_day)->toDateString());
        $reserved = ScheduleOverride::whereNotNull('content_item_id')->pluck('content_item_id')->all();

        // Cola de contenido disponible por juego, en el orden en que lo tomaría el publicador.
        $queues = [];
        $queue = function (GameType $game) use (&$queues, $reserved): Collection {
            return $queues[$game->id] ??= ContentItem::where('game_type_id', $game->id)
                ->whereIn('status', ['scheduled', 'approved'])->whereNotIn('id', $reserved)
                ->orderByRaw("status = 'scheduled' desc")->orderBy('created_at')->orderBy('id')->get();
        };

        $out = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            $override = $overrides[$key] ?? null;
            $row = ['day' => $key, 'weekday' => $day->isoWeekday(), 'game' => null, 'content' => null, 'source' => '',
                'challenge' => $challenges[$key] ?? null, 'override' => $override, 'problem' => null];

            if ($row['challenge']) {
                $row['game'] = $row['challenge']->gameType;
                $row['content'] = $row['challenge']->contentItem;
                $row['source'] = 'published';
                $out[] = $row;

                continue;
            }

            $game = $this->publisher->gameTypeFor($key);
            $row['game'] = $game;

            if (! $game) {
                $row['problem'] = 'No hay juego asignado a este día.';
            } elseif (! $game->is_active) {
                $row['problem'] = 'El juego está desactivado.';
            } elseif (! $this->registry->has($game->code)) {
                $row['problem'] = 'El juego no tiene módulo.';
            } elseif ($override?->content_item_id && ($assigned = ContentItem::find($override->content_item_id))
                && $assigned->game_type_id === $game->id && in_array($assigned->status, ['scheduled', 'approved'], true)) {
                $row['content'] = $assigned;
                $row['source'] = 'assigned';
            } else {
                $row['content'] = $queue($game)->shift();
                $row['source'] = 'auto';
                if (! $row['content']) {
                    $row['problem'] = 'No queda contenido aprobado de '.$game->name.'.';
                }
            }

            $out[] = $row;
        }

        return $out;
    }
}
