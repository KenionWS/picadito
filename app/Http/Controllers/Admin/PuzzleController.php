<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PhotoStore;
use App\Bot\CommandRouter;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PuzzleGame;
use App\Telegram\CloseUp;
use App\Telegram\CommonWord;
use App\Telegram\DailyExtra;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Carga los acertijos de Telegram que esperan en la fila: Palabra en común (common) y Foto de cerca (zoom). */
class PuzzleController extends Controller
{
    /** La foto original de Foto de cerca se guarda más grande, para que el detalle se vea nítido. */
    private const ZOOM_SIDE = 4500;

    private const CROP_SIDE = 1000;

    public function __construct(private PhotoStore $store, private CommandRouter $router) {}

    public function create(string $kind): View
    {
        return $this->form(new PuzzleGame(['payload' => []]), $kind);
    }

    public function edit(PuzzleGame $puzzle): View
    {
        $this->abortIfNotLoaded($puzzle);

        return $this->form($puzzle, $puzzle->kind);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $puzzle = PuzzleGame::make()->forceFill(['kind' => $kind, 'payload' => $this->payload($request, $kind)]);
        $puzzle->save();
        AuditLog::record('puzzle.created', 'puzzle_game', $puzzle->id, ['kind' => $kind]);

        return redirect()->route('admin.photos')->with('status', 'Listo: quedó en la fila de '.DailyExtra::NAMES[$kind].'.');
    }

    public function update(Request $request, PuzzleGame $puzzle): RedirectResponse
    {
        $this->abortIfNotLoaded($puzzle);
        $this->abortIfPlayed($puzzle);
        $before = $this->files($puzzle);
        $puzzle->update(['payload' => $this->payload($request, $puzzle->kind, $puzzle)]);
        $this->store->delete(...array_diff($before, $this->files($puzzle)));
        AuditLog::record('puzzle.updated', 'puzzle_game', $puzzle->id);

        return redirect()->route('admin.photos')->with('status', 'Cambios guardados.');
    }

    public function destroy(PuzzleGame $puzzle): RedirectResponse
    {
        $this->abortIfNotLoaded($puzzle);
        $this->abortIfPlayed($puzzle);
        $puzzle->delete();
        $this->store->delete(...$this->files($puzzle));
        AuditLog::record('puzzle.deleted', 'puzzle_game', $puzzle->id);

        return redirect()->route('admin.photos')->with('status', 'Borrado.');
    }

    private function form(PuzzleGame $puzzle, string $kind): View
    {
        return view('admin.puzzles.'.$kind, [
            'puzzle' => $puzzle,
            'name' => DailyExtra::NAMES[$kind],
            'action' => $puzzle->exists ? route('admin.puzzles.update', $puzzle) : route('admin.puzzles.store', $kind),
        ]);
    }

    private function payload(Request $request, string $kind, ?PuzzleGame $puzzle = null): array
    {
        return $kind === 'zoom' ? $this->zoom($request, $puzzle) : $this->common($request);
    }

    private function common(Request $request): array
    {
        $data = $request->validate([
            'rounds' => ['required', 'array', 'size:'.CommonWord::ROUNDS],
            'rounds.*.words' => ['required', 'array', 'size:3'],
            'rounds.*.words.*' => ['required', 'string', 'max:30'],
            'rounds.*.answer' => ['required', 'string', 'max:30'],
            'rounds.*.aliases' => ['nullable', 'string', 'max:300'],
            'rounds.*.explanation' => ['nullable', 'string', 'max:200'],
        ], [
            'rounds.*.words.*.required' => 'Faltan palabras: son tres por ronda.',
            'rounds.*.answer.required' => 'Falta la respuesta de alguna ronda.',
        ]);

        return ['rounds' => array_map(fn ($round) => [
            'words' => array_values(array_map('trim', $round['words'])),
            'explanation' => trim((string) ($round['explanation'] ?? '')),
        ] + $this->answer('rounds', $round['answer'], $round['aliases'] ?? null), array_values($data['rounds']))];
    }

    private function zoom(Request $request, ?PuzzleGame $puzzle): array
    {
        $data = $request->validate([
            'image' => PhotoStore::rules(! $puzzle),
            'x' => ['required', 'numeric', 'between:0,1'],
            'y' => ['required', 'numeric', 'between:0,1'],
            'levels' => ['required', 'array', 'size:'.count(CloseUp::POINTS)],
            'levels.*' => ['required', 'integer', 'between:2,100'],
            'gray' => ['nullable', 'integer', 'between:0,'.count(CloseUp::POINTS)],
            'question' => ['nullable', 'string', 'max:100'],
            'answer' => ['required', 'string', 'max:60'],
            'aliases' => ['nullable', 'string', 'max:500'],
        ], PhotoStore::MESSAGES + ['answer.required' => 'Falta la respuesta.']);
        $answer = $this->answer('answer', $data['answer'], $data['aliases'] ?? null); // antes de guardar archivos

        $old = $puzzle?->payload;
        $view = [
            'x' => (float) $data['x'], 'y' => (float) $data['y'],
            'levels' => array_map('intval', array_values($data['levels'])),
            'gray' => (int) ($data['gray'] ?? 0), // cuántos pasos, desde el primero, van en blanco y negro
        ];
        foreach (array_slice($view['levels'], 1) as $i => $level) {
            if ($level <= $view['levels'][$i]) {
                throw ValidationException::withMessages(['levels' => 'Cada paso tiene que mostrar más que el anterior.']);
            }
        }
        if ($request->hasFile('image')) {
            $photo = $this->store->read($request->file('image'));
            $image = $this->store->save($photo, self::ZOOM_SIDE);
            $photo = $this->store->open($image);
        } else {
            $image = $old['image'];
            $photo = $view == array_intersect_key($old, $view) ? null : $this->store->open($image);
        }
        $crops = fn () => array_map(fn ($level, $i) => $this->store->save($photo, self::CROP_SIDE,
            self::area(imagesx($photo), imagesy($photo), $view['x'], $view['y'], $level / 100), fill: $level < 100, gray: $i < $view['gray']),
            $view['levels'], array_keys($view['levels']));

        return $answer + $view + [
            'question' => trim((string) ($data['question'] ?? '')) ?: '¿Qué es?',
            'image' => $image,
            'whole' => $photo ? $this->store->save($photo) : $old['whole'],
            'crops' => $photo ? $crops() : $old['crops'],
        ];
    }

    /** El recorte de ese tamaño con el punto elegido en el medio, sin salirse de la foto. @return array{0:int,1:int,2:int,3:int} */
    public static function area(int $width, int $height, float $x, float $y, float $part): array
    {
        $w = max(1, (int) round($width * $part));
        $h = max(1, (int) round($height * $part));

        return [
            min($width - $w, max(0, (int) round($x * $width - $w / 2))),
            min($height - $h, max(0, (int) round($y * $height - $h / 2))),
            $w, $h,
        ];
    }

    /** @return array{answer:string,aliases:string[]} */
    private function answer(string $field, string $answer, ?string $aliases): array
    {
        $answer = trim($answer);
        $aliases = array_values(array_filter(array_map('trim', explode(',', (string) $aliases))));
        foreach ([$answer, ...$aliases] as $word) {
            if ($this->router->isExact($word)) {
                throw ValidationException::withMessages([$field => "\"$word\" es un comando del bot: si alguien lo escribe, no cuenta como respuesta. Usá otra palabra."]);
            }
        }

        return ['answer' => $answer, 'aliases' => $aliases];
    }

    /** @return string[] */
    private function files(PuzzleGame $puzzle): array
    {
        return array_filter([$puzzle->payload['image'] ?? null, $puzzle->payload['whole'] ?? null, ...$puzzle->payload['crops'] ?? []]);
    }

    private function abortIfNotLoaded(PuzzleGame $puzzle): void
    {
        abort_unless(in_array($puzzle->kind, DailyExtra::LOADED, true), 404);
    }

    private function abortIfPlayed(PuzzleGame $puzzle): void
    {
        if ($puzzle->plays()->exists()) {
            throw ValidationException::withMessages(['answer' => 'Ya lo jugó alguien: no se puede cambiar.']);
        }
    }
}
