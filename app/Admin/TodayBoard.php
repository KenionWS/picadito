<?php

namespace App\Admin;

use App\Models\DailyChallenge;
use App\Models\User;
use App\Support\GameClock;
use App\Telegram\DailyExtra;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Pantalla Hoy: qué sale esta semana y qué hay que resolver. */
class TodayBoard
{
    private const DAYS = 7;

    /** Con esta cantidad o menos en la fila ya conviene cargar más. */
    private const LOW_QUEUE = 2;

    public function __construct(private CalendarPlanner $planner, private DailyExtra $extra, private GameClock $clock) {}

    /**
     * Hoy y los seis días que siguen, con el juego del día y el extra de Telegram.
     *
     * @return list<array{date: CarbonImmutable, game: ?\App\Models\GameType, extra: string, problem: ?string, extra_problem: ?string}>
     */
    public function week(): array
    {
        $extras = collect($this->extra->upcoming(self::DAYS))->keyBy('day');

        return array_map(fn (array $row) => [
            'date' => CarbonImmutable::parse($row['day'])->locale('es'),
            'game' => $row['game'],
            'extra' => DailyExtra::NAMES[$extras[$row['day']]['code']],
            'problem' => $row['problem'],
            'extra_problem' => $extras[$row['day']]['problem'],
        ], $this->planner->upcoming($this->clock->gameDay(), self::DAYS));
    }

    /** Cuántos jugaron el extra de hoy, sin las cuentas de prueba. */
    public function extraPlayers(): int
    {
        return $this->extra->fixed()?->plays()->whereHas('user', fn ($q) => $q->where('is_test', false))->count() ?? 0;
    }

    /**
     * Lo que pide una mano, de lo más urgente a lo menos.
     *
     * @param  list<array>  $week  lo que devuelve week()
     * @return list<array{icon: string, text: string, note: string, action: string, url: string}>
     */
    public function pending(array $week, ?DailyChallenge $challenge, array $usage): array
    {
        $out = [];
        $add = function (string $icon, string $text, string $note, string $action, string $url) use (&$out) {
            $out[] = compact('icon', 'text', 'note', 'action', 'url');
        };

        $lastRun = Cache::get('bocho:cron-last-run');
        if (! $lastRun || Carbon::createFromTimestamp($lastRun)->lt(now()->subMinutes(10))) {
            $add('⏰', 'Las tareas automáticas no están corriendo', 'Sin eso no salen solos los avisos ni el resumen.', 'Revisar', route('admin.settings'));
        }

        if (! $challenge) {
            $add('🚫', 'Hoy no hay juego publicado', $week[0]['problem'] ?? 'Se publica solo a la hora de salida.', 'Elegir', route('admin.calendar'));
        } elseif ($challenge->status === 'voided') {
            $add('🚫', 'El juego de hoy está anulado', 'Nadie lo puede jugar.', 'Ver', route('admin.challenge'));
        }

        foreach (array_slice($week, 1) as $day) {
            if ($day['problem']) {
                $add('📅', 'El '.$day['date']->translatedFormat('l j').' no tiene juego', $day['problem'], 'Elegir', route('admin.calendar').'#d-'.$day['date']->toDateString());
            }
        }

        if ($waiting = User::awaitingReply()->count()) {
            $add('💬', $waiting === 1 ? '1 persona escribió algo que el bot no entendió' : "$waiting personas escribieron algo que el bot no entendió",
                'En las últimas 24 horas, sin respuesta tuya.', 'Ver', route('admin.conversations', ['estado' => 'sin_responder']));
        }

        if ($usage['percent'] >= 80) {
            $add('📈', "Ya se usó el {$usage['percent']}% de los mensajes gratis de WhatsApp", 'Vuelve a cero el '.$usage['resets']->format('d/m').'.', 'Ver', route('admin.challenge').'#mensajes');
        }

        foreach ($week as $day) {
            if ($day['extra_problem']) {
                $add('🎲', 'Extra del '.$day['date']->translatedFormat('l j').': cambia solo', $day['extra_problem'], 'Cargar', route('admin.photos'));
            }
        }

        $low = collect(DailyExtra::LOADED)
            ->mapWithKeys(fn ($code) => [$code => DailyExtra::GAMES[$code]::whereNull('game_day')->count()])
            ->filter(fn ($n) => $n <= self::LOW_QUEUE);
        if ($low->isNotEmpty()) {
            $add('📸', 'Quedan pocos extras cargados', $low->map(fn ($n, $code) => DailyExtra::NAMES[$code].': '.($n ?: 'ninguno'))->implode(' · '), 'Cargar', route('admin.photos'));
        }

        return $out;
    }
}
