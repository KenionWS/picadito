<?php

namespace App\Admin;

use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** El juego extra de Telegram en el Calendario: cuál salió, cuál toca y de cuáles se puede elegir. */
class ExtraCalendar
{
    public function __construct(private DailyExtra $extra, private GameClock $clock, private Settings $settings) {}

    /**
     * Los días pasados salen de lo que salió; de hoy en adelante, de la previsión.
     *
     * @return array<string,array{code:?string,source:string,item:?Model,pinned:bool,problem:?string,players:?int}> por día
     */
    public function days(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $today = CarbonImmutable::parse($this->clock->gameDay());
        $games = $this->games($start, $today->min($end));
        $plans = $end->gte($today) ? collect($this->extra->upcoming((int) $today->diffInDays($end) + 1))->keyBy('day') : collect();

        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            $game = $games[$key] ?? null;
            $days[$key] = ($plans[$key] ?? ['code' => $game['code'] ?? null, 'source' => $game ? 'fixed' : 'none', 'item' => $game['item'] ?? null, 'pinned' => false, 'problem' => null])
                + ['players' => $game['players'] ?? null];
        }

        return $days;
    }

    /** @return array<int,string> día de la semana => juego; los que faltan van por turnos */
    public function weekly(): array
    {
        return (array) $this->settings->get('extra_weekly', []);
    }

    /** Lo cargado que espera en la fila. @return Collection<string,Collection<int,Model>> por juego */
    public function loaded(): Collection
    {
        return collect(DailyExtra::LOADED)->mapWithKeys(fn ($code) => [$code => DailyExtra::GAMES[$code]::whereNull('game_day')->orderBy('id')->get()]);
    }

    /** @return Collection<string,string> "juego-id" => fecha para la que está elegido */
    public function pinnedItems(): Collection
    {
        return DB::table('extra_schedule')->where('game_day', '>=', $this->clock->gameDay())->whereNotNull('item_id')->get()
            ->mapWithKeys(fn ($pin) => [$pin->game.'-'.$pin->item_id => $pin->game_day]);
    }

    /** @return array<string,string> juego => último día que salió */
    public function lastDays(): array
    {
        return array_filter(array_map(fn ($model) => $model::where('game_day', '<=', $this->clock->gameDay())->max('game_day'), DailyExtra::GAMES));
    }

    /** Los que ya salieron, con cuántos los terminaron. @return array<string,array{code:string,item:?Model,players:int}> por día */
    private function games(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        foreach (DailyExtra::GAMES as $code => $model) {
            $games = $model::whereBetween('game_day', [$from->toDateString(), $to->toDateString()])
                ->withCount(['plays as players_count' => fn ($q) => $q->whereNotNull('finished_at')->whereHas('user', fn ($u) => $u->where('is_test', false))])->get();
            foreach ($games as $game) {
                $out[$game->game_day->toDateString()] = ['code' => $code, 'item' => in_array($code, DailyExtra::LOADED, true) ? $game : null, 'players' => $game->players_count];
            }
        }

        return $out;
    }
}
