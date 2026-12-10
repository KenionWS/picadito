<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CalendarPlanner;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use App\Models\ScheduleWeekly;
use App\Support\GameClock;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Calendario: juego por día de la semana, overrides por fecha y previsión de los próximos 30 días. */
class CalendarController extends Controller
{
    public function index(CalendarPlanner $planner, GameClock $clock): View
    {
        $games = GameType::orderBy('id')->get();

        return view('admin.calendar.index', [
            'games' => $games,
            'weekly' => ScheduleWeekly::pluck('game_type_id', 'weekday'),
            'days' => $planner->upcoming($clock->gameDay(), 30),
            'today' => $clock->gameDay(),
            'content' => ContentItem::with('gameType')->whereIn('status', ['approved', 'scheduled'])
                ->orderBy('game_type_id')->orderBy('id')->get()->groupBy('game_type_id'),
        ]);
    }

    public function updateWeekly(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'weekly' => ['required', 'array'],
            'weekly.*' => ['required', Rule::exists('game_types', 'id')],
        ]);

        $before = ScheduleWeekly::pluck('game_type_id', 'weekday')->all();
        foreach ($data['weekly'] as $weekday => $gameId) {
            if ((int) $weekday >= 1 && (int) $weekday <= 7) {
                ScheduleWeekly::updateOrCreate(['weekday' => (int) $weekday], ['game_type_id' => (int) $gameId]);
            }
        }
        AuditLog::record('schedule.weekly', 'schedule_weekly', 'all', ['before' => $before, 'after' => ScheduleWeekly::pluck('game_type_id', 'weekday')->all()]);

        return back()->with('status', 'Calendario semanal guardado. Los días ya publicados no cambian.');
    }

    /** Fija el juego (y opcionalmente el contenido) de una fecha. */
    public function storeOverride(Request $request, GameClock $clock): RedirectResponse
    {
        $data = $request->validate([
            'game_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$clock->gameDay()],
            'game_type_id' => ['required', Rule::exists('game_types', 'id')],
            'content_item_id' => ['nullable', Rule::exists('content_items', 'id')],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'game_day.after_or_equal' => 'Solo se pueden cambiar días de hoy en adelante.',
        ]);

        if (DailyChallenge::whereDate('game_day', $data['game_day'])->exists()) {
            return back()->withErrors(['game_day' => 'Ese día ya está publicado. Para cambiarlo usá "Reemplazar contenido" en Desafío del día.']);
        }

        $content = isset($data['content_item_id']) ? ContentItem::find($data['content_item_id']) : null;
        if ($content && ((int) $content->game_type_id !== (int) $data['game_type_id'] || ! in_array($content->status, ['approved', 'scheduled'], true))) {
            return back()->withErrors(['content_item_id' => 'El contenido tiene que ser del mismo juego y estar aprobado.']);
        }
        if ($content && ScheduleOverride::where('content_item_id', $content->id)->whereDate('game_day', '!=', $data['game_day'])->exists()) {
            return back()->withErrors(['content_item_id' => 'Ese contenido ya está asignado a otra fecha.']);
        }

        DB::transaction(function () use ($data, $content) {
            $previous = ScheduleOverride::whereDate('game_day', $data['game_day'])->first();
            $this->releaseContent($previous, keep: $content?->id);

            ScheduleOverride::updateOrCreate(['game_day' => $data['game_day']], [
                'game_type_id' => $data['game_type_id'],
                'content_item_id' => $content?->id,
                'note' => $data['note'] ?? null,
            ]);
            $content?->update(['status' => 'scheduled']);

            AuditLog::record('schedule.override', 'schedule_override', $data['game_day'], [
                'before' => $previous?->only(['game_type_id', 'content_item_id']),
                'after' => ['game_type_id' => (int) $data['game_type_id'], 'content_item_id' => $content?->id],
            ]);
        });

        return back()->with('status', 'Listo: el '.Carbon::parse($data['game_day'])->format('d/m').' queda fijado.');
    }

    public function destroyOverride(string $day): RedirectResponse
    {
        $override = ScheduleOverride::whereDate('game_day', $day)->firstOrFail();
        if (DailyChallenge::whereDate('game_day', $day)->exists()) {
            return back()->withErrors(['game_day' => 'Ese día ya está publicado.']);
        }

        DB::transaction(function () use ($override, $day) {
            $this->releaseContent($override);
            ScheduleOverride::whereDate('game_day', $day)->delete();
            AuditLog::record('schedule.override_removed', 'schedule_override', $day, $override->only(['game_type_id', 'content_item_id']));
        });

        return back()->with('status', 'El día vuelve a seguir el calendario semanal.');
    }

    /** Un contenido que estaba asignado a una fecha y deja de estarlo vuelve a aprobado. */
    private function releaseContent(?ScheduleOverride $override, ?int $keep = null): void
    {
        if ($override?->content_item_id && $override->content_item_id !== $keep) {
            ContentItem::whereKey($override->content_item_id)->where('status', 'scheduled')->update(['status' => 'approved']);
        }
    }
}
