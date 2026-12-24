<?php

namespace App\Admin;

use App\Games\Rankings;
use App\Models\User;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto rinden las invitaciones: páginas abiertas, toques en el botón para jugar, y personas que llegaron y jugaron.
 * De las visitas se guarda solo el total por día. Cada navegador cuenta una vez por día y los robots no cuentan
 * (WhatsApp abre el link solo, para armar la vista previa).
 */
class Invitations
{
    private const BOTS = '/bot|crawl|spider|preview|facebookexternalhit|facebot|^whatsapp|curl|wget|python|headless/i';

    public function __construct(private GameClock $clock, private StatisticsStart $start, private StatisticsExclusions $exclusions) {}

    public function opened(Request $request, string $kind): void
    {
        $this->count($request, $kind, 'opens');
    }

    public function clicked(Request $request, string $kind): void
    {
        $this->count($request, $kind, 'clicks');
    }

    /** Los últimos días hasta ese inclusive. @return array{opens:int,clicks:int,arrived:int,finished:int} */
    public function summary(string $day, int $days = 30): array
    {
        $from = CarbonImmutable::parse($day)->subDays($days - 1)->toDateString();
        $since = $this->start->at();
        $first = $this->start->day();
        $from = max($from, (string) $first);
        $skip = $first && $from === $first && $day >= $first ? $this->start->visitsBefore() : ['opens' => 0, 'clicks' => 0];
        $visits = DB::table('invitation_visits')->whereBetween('game_day', [$from, $day])
            ->selectRaw('COALESCE(SUM(opens), 0) AS opens, COALESCE(SUM(clicks), 0) AS clicks')->first();

        $arrived = User::where('is_test', false)->whereNotIn('id', $this->exclusions->ids())->whereNotNull('referred_by_user_id')->get(['id', 'created_at'])
            ->filter(function (User $u) use ($from, $day, $since) {
                $joined = $this->clock->gameDay($u->created_at->toImmutable());

                return $joined >= $from && $joined <= $day && (! $since || $u->created_at->gte($since));
            })->pluck('id');
        $finished = DB::table('plays')->whereIn('user_id', $arrived)->whereIn('status', Rankings::FINISHED)->distinct()->count('user_id');

        return ['opens' => max(0, $visits->opens - $skip['opens']), 'clicks' => max(0, $visits->clicks - $skip['clicks']), 'arrived' => $arrived->count(), 'finished' => $finished];
    }

    /** No es un robot armando la vista previa. */
    public static function isPerson(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent !== '' && ! preg_match(self::BOTS, $agent);
    }

    private function count(Request $request, string $kind, string $column): void
    {
        $day = $this->clock->gameDay();
        $key = "invitation.$kind.$column";
        if (! self::isPerson($request) || $request->session()->get($key) === $day) {
            return;
        }
        $request->session()->put($key, $day);

        DB::table('invitation_visits')->upsert(
            [['game_day' => $day, 'kind' => $kind, $column => 1]],
            ['game_day', 'kind'],
            [$column => DB::raw("$column + 1")],
        );
    }
}
