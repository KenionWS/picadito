<?php

namespace App\Admin;

use App\Games\Rankings;
use App\Models\Source;
use App\Models\User;
use App\Support\GameClock;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * De dónde viene la gente. Quien abre un link con ?de=<código> queda anotado con una cookie por 30 días: cuentan los duelos
 * que arme y, si entra a Telegram, su cuenta. Solo valen los códigos creados en el admin.
 */
class Sources
{
    public const COOKIE = 'bocho_de';

    private const DAYS = 30;

    public function __construct(private GameClock $clock, private StatisticsStart $start, private StatisticsExclusions $exclusions) {}

    /** Abrió una página con ?de=. Cada navegador cuenta una vez por día. */
    public function visited(Request $request): void
    {
        $code = $request->query('de');
        if (! is_string($code) || ! ($source = Source::byCode($code))) {
            return;
        }
        $request->attributes->set(self::COOKIE, $source);
        Cookie::queue(self::COOKIE, $source->code, 60 * 24 * self::DAYS);

        $day = $this->clock->gameDay();
        $key = "source.$source->id";
        if (Invitations::isPerson($request) && $request->session()->get($key) !== $day) {
            $request->session()->put($key, $day);
            $this->count($source->id, 'visits');
        }
    }

    /** De dónde vino quien está mirando la página. */
    public function current(Request $request): ?Source
    {
        $cookie = $request->cookie(self::COOKIE);

        return $request->attributes->get(self::COOKIE) ?? (is_string($cookie) ? Source::byCode($cookie) : null);
    }

    /** @param  'visits'|'duels'|'accepted'  $column */
    public function count(?int $sourceId, string $column): void
    {
        if ($sourceId) {
            DB::table('source_days')->upsert([['source_id' => $sourceId, 'game_day' => $this->clock->gameDay(), $column => 1]],
                ['source_id', 'game_day'], [$column => DB::raw("$column + 1")]);
        }
    }

    /**
     * Lo que trajo cada lugar, del que más gente trajo al que menos. Con "Empezar de cero", desde ese día.
     *
     * @return Collection<int,object{source:Source,visits:int,duels:int,accepted:int,joined:int,played:int,returned:int}>
     */
    public function summary(): Collection
    {
        $days = DB::table('source_days')->when($this->start->day(), fn ($q, $day) => $q->where('game_day', '>=', $day))
            ->groupBy('source_id')->selectRaw('source_id, SUM(visits) AS visits, SUM(duels) AS duels, SUM(accepted) AS accepted')->get()->keyBy('source_id');
        $users = User::whereNotNull('source_id')->where('is_test', false)->whereNotIn('id', $this->exclusions->ids())
            ->when($this->start->at(), fn ($q, $at) => $q->where('created_at', '>=', $at))->pluck('source_id', 'id');

        // En cuántos días distintos terminó algún juego cada persona, del día o extra.
        $played = DB::table('plays')->join('daily_challenges', 'daily_challenges.id', '=', 'plays.daily_challenge_id')
            ->whereIn('plays.user_id', $users->keys())->whereIn('plays.status', Rankings::FINISHED)
            ->selectRaw('plays.user_id, DATE(daily_challenges.game_day) AS day')
            ->union(DB::table('telegram_scores')->whereIn('user_id', $users->keys())->selectRaw('user_id, DATE(game_day) AS day'))
            ->get()->groupBy('user_id')->map->count();

        return Source::orderByDesc('id')->get()->map(function (Source $source) use ($days, $users, $played) {
            $mine = $users->filter(fn ($id) => $id === $source->id)->keys();
            $day = $days[$source->id] ?? null;

            return (object) [
                'source' => $source,
                'visits' => (int) $day?->visits, 'duels' => (int) $day?->duels, 'accepted' => (int) $day?->accepted,
                'joined' => $mine->count(),
                'played' => $mine->filter(fn ($id) => isset($played[$id]))->count(),
                'returned' => $mine->filter(fn ($id) => ($played[$id] ?? 0) > 1)->count(),
            ];
        })->sortBy([['joined', 'desc'], ['duels', 'desc'], ['visits', 'desc']])->values();
    }

    /** Si todavía no trajo a nadie, se puede borrar. */
    public function isUnused(Source $source): bool
    {
        return ! DB::table('source_days')->where('source_id', $source->id)->exists() && ! User::where('source_id', $source->id)->exists();
    }
}
