<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Sources;
use App\Admin\StatisticsStart;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Source;
use App\Telegram\TelegramBot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Difusión: un link para cada lugar donde se publica, y cuánta gente trajo. */
class SourceController extends Controller
{
    public function index(Sources $sources, StatisticsStart $start, TelegramBot $telegram): View
    {
        return view('admin.sources.index', [
            'rows' => $sources->summary(),
            'since' => $start->at(),
            'links' => fn (Source $source) => [
                'Duelos' => route('duels.index', ['de' => $source->code]),
                'Portada' => route('home', ['de' => $source->code]),
            ] + ($telegram->enabled() ? ['Directo a Telegram' => $telegram->playLink($source)] : []),
            'unused' => fn (Source $source) => $sources->isUnused($source),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:60']], ['name.*' => 'Poné el nombre del lugar, de hasta 60 letras.'])['name'];
        $source = Source::create(['name' => $name, 'code' => Source::newCode($name)]);
        AuditLog::record('source.created', 'source', $source->id, ['name' => $name]);

        return redirect()->route('admin.sources')->with('status', "Listo: ya podés copiar los links de $name.");
    }

    public function destroy(Source $source, Sources $sources): RedirectResponse
    {
        if (! $sources->isUnused($source)) {
            return back()->with('warning', "{$source->name} ya trajo gente: no se borra para no perder la cuenta.");
        }
        $source->delete();
        AuditLog::record('source.deleted', 'source', $source->id, ['name' => $source->name]);

        return back()->with('status', "Borraste {$source->name}.");
    }
}
