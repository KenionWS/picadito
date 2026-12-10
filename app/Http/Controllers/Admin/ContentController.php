<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ContentManager;
use App\Admin\ContentPayload;
use App\Games\GameRegistry;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\ScheduleOverride;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Banco de contenido por juego: alta/edición con formulario por juego, vista previa, estados e importación CSV. */
class ContentController extends Controller
{
    public function __construct(private ContentManager $manager, private GameRegistry $registry) {}

    public function index(Request $request): View
    {
        $games = GameType::orderBy('id')->get();
        $game = $games->firstWhere('code', $request->query('game')) ?? null;
        $status = in_array($request->query('status'), ContentManager::STATUSES, true) ? $request->query('status') : null;
        $q = trim((string) $request->query('q', ''));

        $items = ContentItem::with('gameType')
            ->when($game, fn ($query) => $query->where('game_type_id', $game->id))
            ->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', 'archived'))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('payload', 'like', '%'.$this->jsonNeedle($q).'%')
                ->orWhere('tags', 'like', '%'.$q.'%')))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        // Fecha en que se usó cada contenido (o para la que está asignado).
        $ids = $items->pluck('id');
        $usedOn = DailyChallenge::whereIn('content_item_id', $ids)->pluck('game_day', 'content_item_id');
        $assignedTo = ScheduleOverride::whereIn('content_item_id', $ids)->pluck('game_day', 'content_item_id');

        $counts = ContentItem::selectRaw('game_type_id, count(*) as n')->whereIn('status', ['approved', 'scheduled'])
            ->groupBy('game_type_id')->pluck('n', 'game_type_id');

        return view('admin.content.index', compact('items', 'games', 'game', 'status', 'q', 'usedOn', 'assignedTo', 'counts'));
    }

    public function create(Request $request): View
    {
        $game = GameType::where('code', $request->query('game'))->first();
        if (! $game) {
            return view('admin.content.pick', ['games' => GameType::orderBy('id')->get()]);
        }

        return $this->form($game, new ContentItem(['difficulty' => 2, 'status' => 'draft']));
    }

    public function store(Request $request): RedirectResponse
    {
        $game = GameType::where('code', $request->input('game'))->firstOrFail();
        [$payload, $meta] = $this->input($request, withStatus: true);

        [$validation, $duplicate] = $this->manager->check($game, $payload);
        if ($response = $this->rejection($validation, $duplicate)) {
            return $response;
        }

        $item = $this->manager->create($game, $payload, $meta, $request->user('admin')->id);

        return redirect()->route('admin.content.edit', $item)->with('status', 'Contenido creado.')
            ->with('warning', $validation->warnings ? implode(' ', $validation->warnings) : null);
    }

    public function edit(ContentItem $item): View
    {
        return $this->form($item->gameType, $item);
    }

    public function update(Request $request, ContentItem $item): RedirectResponse
    {
        [$payload, $meta] = $this->input($request, withStatus: false);

        [$validation, $duplicate] = $this->manager->check($item->gameType, $payload, $item);
        if ($response = $this->rejection($validation, $duplicate)) {
            return $response;
        }

        $this->manager->update($item, $payload, $meta);

        return back()->with('status', $item->status === 'used'
            ? 'Guardado. Ojo: este contenido ya se jugó; el desafío publicado no cambia.'
            : 'Guardado.')
            ->with('warning', $validation->warnings ? implode(' ', $validation->warnings) : null);
    }

    public function setStatus(Request $request, ContentItem $item): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['draft', 'approved', 'archived'])]])['status'];

        if ($item->status === 'used') {
            return back()->withErrors(['status' => 'Este contenido ya se jugó: no se puede cambiar de estado.']);
        }

        // Si estaba asignado a una fecha y se archiva o vuelve a borrador, se libera la fecha.
        if ($status !== 'approved') {
            ScheduleOverride::where('content_item_id', $item->id)->update(['content_item_id' => null]);
        }

        $this->manager->setStatus($item, $status);

        return back()->with('status', ['draft' => 'Pasó a borrador.', 'approved' => 'Aprobado: ya puede salir en el calendario.', 'archived' => 'Archivado.'][$status]);
    }

    /** Vista previa en vivo del formulario: valida y devuelve el HTML del módulo. */
    public function preview(Request $request): JsonResponse
    {
        $game = GameType::where('code', $request->input('game'))->firstOrFail();
        [$payload] = $this->input($request, withStatus: false);
        $module = $this->registry->get($game->code);
        $validation = $module->validateContent($payload);

        if (! $validation->passes()) {
            return response()->json(['ok' => false, 'errors' => $validation->errors, 'warnings' => $validation->warnings]);
        }

        try {
            $html = $module->adminPreview($payload);
        } catch (\Throwable $e) {
            report($e);
            $html = '<p class="muted">No se pudo armar la vista previa.</p>';
        }

        return response()->json(['ok' => true, 'html' => $html, 'warnings' => $validation->warnings]);
    }

    public function importForm(): View
    {
        return view('admin.content.import', ['games' => GameType::orderBy('id')->get(), 'report' => session('report')]);
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'game' => ['required', Rule::exists('game_types', 'code')],
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'status' => ['required', Rule::in(['draft', 'approved'])],
        ]);
        $game = GameType::where('code', $data['game'])->firstOrFail();

        $rows = ContentManager::readCsv($request->file('file')->getRealPath());
        if ($rows === []) {
            return back()->withErrors(['file' => 'El archivo no tiene filas (además del encabezado).']);
        }
        if (count($rows) > 500) {
            return back()->withErrors(['file' => 'Máximo 500 filas por archivo.']);
        }

        $result = $this->manager->import($game, $rows, $data['status'], $request->user('admin')->id);

        return redirect()->route('admin.content.import')
            ->with('status', "{$game->name}: se crearon {$result['created']} de ".count($rows).' filas.')
            ->with('report', $result['rows']);
    }

    public function template(GameType $game): Response
    {
        return response($this->manager->template($game), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="picadito-'.$game->code.'.csv"',
        ]);
    }

    // --- internos ---------------------------------------------------------------------------

    /** El payload se guarda con json_encode (tildes como \u00f3): se busca igual, escapado para LIKE. */
    private function jsonNeedle(string $q): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], substr(json_encode(mb_strtolower($q)), 1, -1));
    }

    private function form(GameType $game, ContentItem $item): View
    {
        $payload = old('payload', $item->exists ? $item->payload : []);

        return view('admin.content.form', [
            'game' => $game,
            'item' => $item,
            'p' => is_array($payload) ? $payload : [],
            'example' => $this->manager->example($game),
            'usedOn' => $item->exists ? DailyChallenge::where('content_item_id', $item->id)->value('game_day') : null,
        ]);
    }

    /** @return array{0: array, 1: array} payload normalizado y metadatos */
    private function input(Request $request, bool $withStatus): array
    {
        $request->validate([
            'payload' => ['required', 'array'],
            'difficulty' => ['nullable', Rule::in([1, 2, 3])],
            'tags' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['draft', 'approved'])],
        ]);

        $meta = [
            'difficulty' => (int) $request->input('difficulty', 2),
            'tags' => trim((string) $request->input('tags')) ?: null,
        ];
        if ($withStatus) {
            $meta['status'] = $request->input('status', 'draft');
        }

        return [ContentPayload::normalize($request->input('payload')), $meta];
    }

    private function rejection($validation, ?ContentItem $duplicate): ?RedirectResponse
    {
        if (! $validation->passes()) {
            return back()->withInput()->withErrors($validation->errors);
        }
        if ($duplicate) {
            return back()->withInput()->withErrors([
                'duplicate' => "Ya existe un contenido igual (#{$duplicate->id}, {$duplicate->status}).",
            ]);
        }

        return null;
    }
}
