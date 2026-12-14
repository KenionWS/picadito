<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\League;
use App\Support\GameClock;
use App\Telegram\Leagues;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Las ligas privadas de Telegram: quiénes están, cómo van y ocultar las que tengan un nombre ofensivo. */
class LeagueController extends Controller
{
    public function index(Leagues $leagues, GameClock $clock): View
    {
        $page = League::with('owner')->withCount('members')->orderByDesc('members_count')->orderByDesc('id')->paginate(20);

        return view('admin.leagues.index', [
            'leagues' => $page,
            'standings' => $page->getCollection()->mapWithKeys(fn (League $l) => [$l->id => $leagues->standings($l, $clock->gameDay())]),
        ]);
    }

    /** Oculta (nadie la ve ni puede entrar, pero no se borra nada) o vuelve a mostrar. */
    public function toggle(League $league): RedirectResponse
    {
        $league->update(['status' => $league->status === 'active' ? 'hidden' : 'active']);
        AuditLog::record('league.'.$league->status, 'league', $league->id, ['name' => $league->name]);

        return back()->with('status', $league->status === 'hidden'
            ? "Ocultaste {$league->name}: ya no la ve nadie en Telegram."
            : "{$league->name} se ve de nuevo.");
    }
}
