<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Calendario de los juegos extra de Telegram: cuál salió, cuál toca y elegir el de cada día. */
class ExtraCalendarController extends Controller
{
    private const WEEKS = 5;

    private const WEEKS_AHEAD = 12;

    public function index(Request $request, DailyExtra $extra, GameClock $clock, Settings $settings): View
    {
        $today = CarbonImmutable::parse($clock->gameDay());
        $thisWeek = $today->startOfWeek(CarbonImmutable::MONDAY);
        $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde'))
            ? CarbonImmutable::parse($request->query('desde'))->startOfWeek(CarbonImmutable::MONDAY) : $thisWeek;
        $start = $start->min($thisWeek->addWeeks(self::WEEKS_AHEAD));
        $end = $start->addWeeks(self::WEEKS)->subDay();

        $games = $this->games($start, $today->min($end));
        $plans = $end->gte($today) ? collect($extra->upcoming((int) $today->diffInDays($end) + 1))->keyBy('day') : collect();
        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            $game = $games[$key] ?? null;
            $days[] = ($plans[$key] ?? ['code' => $game['code'] ?? null, 'source' => $game ? 'fixed' : 'none', 'item' => $game['item'] ?? null, 'pinned' => false, 'problem' => null])
                + ['past' => $day->lt($today), 'date' => $day, 'players' => $game['players'] ?? null];
        }

        return view('admin.calendar.extras', [
            'weeks' => array_chunk($days, 7),
            'start' => $start,
            'end' => $end,
            'prev' => $start->subWeeks(4)->toDateString(),
            'next' => $start->lt($thisWeek->addWeeks(self::WEEKS_AHEAD)) ? $start->addWeeks(4)->toDateString() : null,
            'isCurrent' => $start->equalTo($thisWeek),
            'today' => $today->toDateString(),
            'weekly' => (array) $settings->get('extra_weekly', []),
            'loaded' => collect(DailyExtra::LOADED)->mapWithKeys(fn ($code) => [$code => DailyExtra::GAMES[$code]::whereNull('game_day')->orderBy('id')->get()]),
            'pinnedItems' => DB::table('extra_schedule')->where('game_day', '>=', $today->toDateString())->whereNotNull('item_id')->get()
                ->mapWithKeys(fn ($pin) => [$pin->game.'-'.$pin->item_id => $pin->game_day]),
        ]);
    }

    public function updateWeekly(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['weekly' => ['required', 'array'], 'weekly.*' => ['nullable', Rule::in(array_keys(DailyExtra::GAMES))]]);
        $weekly = array_filter(array_intersect_key($data['weekly'], array_flip(range(1, 7))));
        AuditLog::record('extras.weekly', 'setting', 'extra_weekly', ['before' => $settings->get('extra_weekly', []), 'after' => $weekly]);
        $settings->set('extra_weekly', $weekly);

        return back()->with('status', 'Semana guardada. Si el de hoy ya salió, no cambia.');
    }

    public function store(Request $request, GameClock $clock, DailyExtra $extra): RedirectResponse
    {
        $data = $request->validate([
            'game_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$clock->gameDay()],
            'game' => ['required', Rule::in(array_keys(DailyExtra::GAMES))],
            'item_id' => ['nullable', 'integer'],
        ], ['game_day.after_or_equal' => 'Solo se pueden cambiar días de hoy en adelante.']);
        $loaded = in_array($data['game'], DailyExtra::LOADED, true);
        $itemId = $loaded ? ((int) ($data['item_id'] ?? 0) ?: null) : null;

        DB::transaction(function () use ($data, $loaded, $itemId, $extra, $clock) {
            $this->freeToday($data['game_day'], $clock, $extra);
            if ($loaded && ! DailyExtra::GAMES[$data['game']]::whereNull('game_day')->when($itemId, fn ($q) => $q->whereKey($itemId))->exists()) {
                throw ValidationException::withMessages(['game' => $itemId ? 'Eso ya no está en la fila.' : 'No hay ninguno en la fila: cargalo primero.']);
            }
            if ($itemId && DB::table('extra_schedule')->where('game', $data['game'])->where('item_id', $itemId)->where('game_day', '>=', $clock->gameDay())->where('game_day', '!=', $data['game_day'])->exists()) {
                throw ValidationException::withMessages(['game' => 'Eso ya está elegido para otro día.']);
            }
            DB::table('extra_schedule')->updateOrInsert(['game_day' => $data['game_day']],
                ['game' => $data['game'], 'item_id' => $itemId, 'created_at' => now(), 'updated_at' => now()]);
        });
        AuditLog::record('extras.day', 'extra_schedule', $data['game_day'], ['game' => $data['game'], 'item' => $itemId]);

        return back()->with('status', 'Listo: el '.CarbonImmutable::parse($data['game_day'])->format('d/m').' sale '.DailyExtra::NAMES[$data['game']].'.');
    }

    public function destroy(string $day, GameClock $clock, DailyExtra $extra): RedirectResponse
    {
        DB::transaction(function () use ($day, $clock, $extra) {
            $this->freeToday($day, $clock, $extra);
            DB::table('extra_schedule')->where('game_day', $day)->delete();
        });
        AuditLog::record('extras.day_removed', 'extra_schedule', $day);

        return back()->with('status', 'Ese día vuelve a ser automático.');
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

    /** Si es hoy y ya salió, se saca; pero no si alguien lo empezó. */
    private function freeToday(string $day, GameClock $clock, DailyExtra $extra): void
    {
        if ($day === $clock->gameDay() && ! $extra->clearToday()) {
            throw ValidationException::withMessages(['game' => 'El de hoy ya lo empezó alguien: no se puede cambiar.']);
        }
    }
}
