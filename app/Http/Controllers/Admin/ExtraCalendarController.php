<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\GameClock;
use App\Telegram\DailyExtra;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Calendario: elegir el juego extra de Telegram de una fecha. La pantalla la arma CalendarController. */
class ExtraCalendarController extends Controller
{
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

    /** Si es hoy y ya salió, se saca; pero no si alguien lo empezó. */
    private function freeToday(string $day, GameClock $clock, DailyExtra $extra): void
    {
        if ($day === $clock->gameDay() && ! $extra->clearToday()) {
            throw ValidationException::withMessages(['game' => 'El de hoy ya lo empezó alguien: no se puede cambiar.']);
        }
    }
}
