<?php

namespace App\Http\Controllers\Admin;

use App\Admin\StatisticsExclusions;
use App\Admin\StatisticsStart;
use App\Duels\Duels;
use App\Http\Controllers\Controller;
use App\Models\Duel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Los duelos 1 vs 1: quién retó a quién, cómo salieron y quiénes retan más. Cuentan los mismos que en Estadísticas, salvo con ?todos=1. */
class DuelController extends Controller
{
    private const STATES = ['waiting' => 'Sin aceptar', 'playing' => 'Jugando', 'finished' => 'Terminados'];

    private const TOP = 10;

    public function index(Request $request, StatisticsStart $start, StatisticsExclusions $exclusions): View
    {
        $all = $request->boolean('todos');
        $game = array_key_exists((string) $request->query('juego'), Duels::GAMES) ? $request->query('juego') : '';
        $state = array_key_exists((string) $request->query('estado'), self::STATES) ? $request->query('estado') : '';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 40);
        $counted = fn () => Duel::query()->when(! $all, fn ($query) => $query->counted($start->at(), $exclusions->ids()));

        $duels = $counted()->with('rounds')
            ->when($game !== '', fn ($query) => $query->where('game', $game))
            ->when($state !== '', fn ($query) => $query->where('status', $state))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('p0_name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('p1_name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(30)
            ->appends(array_filter(['juego' => $game, 'estado' => $state, 'q' => $q, 'todos' => $all ? 1 : null]));

        // Quien entró a Bocho por ese duelo: le escribió al bot después de que lo retaran, y lo trajo quien lo retó.
        $brought = $counted()->join('users', 'users.id', '=', 'duels.p1_user_id')
            ->whereColumn('users.referred_by_user_id', 'duels.p0_user_id')->whereColumn('users.created_at', '>=', 'duels.created_at')
            ->pluck('duels.p1_user_id', 'duels.id');

        return view('admin.duels.index', [
            'duels' => $duels,
            'totals' => $counted()->toBase()->selectRaw("COUNT(*) AS created, COALESCE(SUM(status != 'waiting'), 0) AS accepted, COALESCE(SUM(p0_wins + p1_wins + ties), 0) AS rounds")->first(),
            'games' => $counted()->toBase()->groupBy('game')->selectRaw('game, COUNT(*) AS total')->orderByDesc('total')->pluck('total', 'game'),
            'top' => $counted()->toBase()->groupByRaw("COALESCE(CONCAT('u', p0_user_id), p0_browser)")
                ->selectRaw("MAX(p0_name) AS name, MAX(p0_user_id) AS user_id, COUNT(*) AS created, SUM(status != 'waiting') AS accepted")
                ->orderByDesc('accepted')->orderByDesc('created')->limit(self::TOP)->get(),
            'brought' => $brought,
            'states' => self::STATES,
            'filters' => ['juego' => $game, 'estado' => $state, 'q' => $q],
            'all' => $all,
            'since' => $start->at(),
            'excluded' => User::whereIn('id', $exclusions->ids())->get(),
        ]);
    }
}
