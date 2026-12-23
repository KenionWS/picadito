<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CalendarPlanner;
use App\Admin\ExtraCalendar;
use App\Games\GameRegistry;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use App\Models\ScheduleWeekly;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use App\Telegram\DailyExtra;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Calendario: el juego del día y el extra de Telegram de cada fecha, la semana tipo y lo fijado a mano. */
class CalendarController extends Controller
{
    /** Semanas que muestra la grilla y hasta cuántas para adelante se puede mirar (la previsión simula desde hoy). */
    private const WEEKS = 5;

    private const WEEKS_AHEAD = 12;

    public function index(Request $request, CalendarPlanner $planner, ExtraCalendar $extras, GameClock $clock, BotTexts $texts): View
    {
        $games = GameType::orderBy('id')->get();
        $today = CarbonImmutable::parse($clock->gameDay());
        $thisWeek = $today->startOfWeek(CarbonImmutable::MONDAY);

        $start = $thisWeek;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde'))) {
            $start = CarbonImmutable::parse($request->query('desde'))->startOfWeek(CarbonImmutable::MONDAY);
        }
        $start = $start->min($thisWeek->addWeeks(self::WEEKS_AHEAD));
        $end = $start->addWeeks(self::WEEKS)->subDay();
        $extraDays = $extras->days($start, $end);
        $days = array_map(fn (array $d) => $d + ['extra' => $extraDays[$d['day']]], $this->days($start, $end, $today, $planner));

        return view('admin.calendar.index', [
            'games' => $games,
            'weekly' => ScheduleWeekly::pluck('game_type_id', 'weekday'),
            'extraWeekly' => $extras->weekly(),
            'loaded' => $extras->loaded(),
            'pinnedItems' => $extras->pinnedItems(),
            'start' => $start,
            'end' => $end,
            'weeks' => array_chunk($days, 7),
            'prev' => $start->subWeeks(4)->toDateString(),
            'next' => $start->lt($thisWeek->addWeeks(self::WEEKS_AHEAD)) ? $start->addWeeks(4)->toDateString() : null,
            'isCurrent' => $start->equalTo($thisWeek),
            'today' => $today->toDateString(),
            // Para reconocer cada juego y contenido al elegir.
            'taglines' => $games->mapWithKeys(fn ($g) => [$g->code => $this->tagline($texts, 'game_tagline.'.$g->code)]),
            'extraTaglines' => collect(DailyExtra::GAMES)->map(fn ($model, $code) => $this->tagline($texts, 'extra_tagline.'.$code)),
            'lastPlayed' => DailyChallenge::where('game_day', '<=', $today->toDateString())->where('status', '!=', 'voided')
                ->groupBy('game_type_id')->selectRaw('game_type_id, max(game_day) as day')->pluck('day', 'game_type_id'),
            'extraLast' => $extras->lastDays(),
            'assignedOn' => ScheduleOverride::whereNotNull('content_item_id')->where('game_day', '>=', $today->toDateString())->get()
                ->mapWithKeys(fn ($o) => [$o->content_item_id => Carbon::parse($o->game_day)->toDateString()]),
            'autoOn' => collect($days)->where('source', 'auto')->filter(fn ($d) => $d['content'])->mapWithKeys(fn ($d) => [$d['content']->id => $d['day']]),
            'extraAutoOn' => collect($days)->where('past', false)->filter(fn ($d) => $d['extra']['item'] && $d['extra']['source'] !== 'fixed')
                ->mapWithKeys(fn ($d) => [$d['extra']['code'].'-'.$d['extra']['item']->id => $d['day']]),
            'content' => ContentItem::with('gameType')->whereIn('status', ['approved', 'scheduled'])
                ->orderBy('game_type_id')->orderBy('id')->get()->groupBy('game_type_id'),
        ]);
    }

    /** El contenido entero, como en Desafío del día, para verlo antes de elegirlo. */
    public function preview(ContentItem $item, GameRegistry $registry): Response
    {
        return response($registry->get($item->gameType->code)->adminPreview($item->payload));
    }

    /** La frase del juego que ve la gente; vacía si no tiene. */
    private function tagline(BotTexts $texts, string $key): string
    {
        $text = $texts->get($key);

        return $text === $key ? '' : mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    /**
     * Una fila por día entre $first y $last: los días pasados salen de lo publicado; de hoy en adelante, de la previsión.
     *
     * @return list<array>
     */
    private function days(CarbonImmutable $first, CarbonImmutable $last, CarbonImmutable $today, CalendarPlanner $planner): array
    {
        $days = [];
        $players = fn ($q) => $q->whereIn('status', ['won', 'lost']);

        if ($first->lt($today)) {
            $challenges = DailyChallenge::with(['contentItem', 'gameType'])->withCount(['plays as players_count' => $players])
                ->whereBetween('game_day', [$first->toDateString(), $today->subDay()->min($last)->toDateString()])
                ->get()->keyBy(fn ($c) => $c->game_day->toDateString());

            for ($day = $first; $day->lt($today) && $day->lte($last); $day = $day->addDay()) {
                $challenge = $challenges[$day->toDateString()] ?? null;
                $days[$day->toDateString()] = [
                    'day' => $day->toDateString(), 'weekday' => $day->isoWeekday(), 'past' => true,
                    'game' => $challenge?->gameType, 'content' => $challenge?->contentItem, 'challenge' => $challenge,
                    'source' => $challenge ? 'published' : 'none', 'override' => null, 'problem' => null,
                    'target' => null, 'warning' => $challenge?->snapshot['_meta']['difficulty_note'] ?? null,
                ];
            }
        }

        if ($last->gte($today)) {
            foreach ($planner->upcoming($today->toDateString(), (int) $today->diffInDays($last) + 1) as $row) {
                if ($row['day'] >= $first->toDateString()) {
                    $days[$row['day']] = $row + ['past' => false];
                }
            }

            $counts = DailyChallenge::whereIn('id', collect($days)->pluck('challenge')->filter()->pluck('id'))
                ->withCount(['plays as players_count' => $players])->pluck('players_count', 'id');
            foreach ($days as $key => $row) {
                if ($row['challenge'] && $row['challenge']->players_count === null) {
                    $days[$key]['challenge']->players_count = $counts[$row['challenge']->id] ?? 0;
                }
            }
        }

        return array_values($days);
    }

    public function updateWeekly(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'weekly' => ['required_without:extras', 'array'],
            'weekly.*' => ['required', Rule::exists('game_types', 'id')],
            'extras' => ['array'],
            'extras.*' => ['nullable', Rule::in(array_keys(DailyExtra::GAMES))],
        ]);

        $before = ScheduleWeekly::pluck('game_type_id', 'weekday')->all();
        foreach ($data['weekly'] ?? [] as $weekday => $gameId) {
            if ((int) $weekday >= 1 && (int) $weekday <= 7) {
                ScheduleWeekly::updateOrCreate(['weekday' => (int) $weekday], ['game_type_id' => (int) $gameId]);
            }
        }
        AuditLog::record('schedule.weekly', 'schedule_weekly', 'all', ['before' => $before, 'after' => ScheduleWeekly::pluck('game_type_id', 'weekday')->all()]);

        if (isset($data['extras'])) {
            $extras = array_filter(array_intersect_key($data['extras'], array_flip(range(1, 7))));
            AuditLog::record('extras.weekly', 'setting', 'extra_weekly', ['before' => $settings->get('extra_weekly', []), 'after' => $extras]);
            $settings->set('extra_weekly', $extras);
        }

        return back()->with('status', 'Semana guardada. Lo que ya salió no cambia.');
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
