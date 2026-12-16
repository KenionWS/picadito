<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PhotoGame;
use App\Support\GameClock;
use App\Telegram\DailyExtra;
use App\Telegram\ExtraNotice;
use App\Telegram\PhotoFlash;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramRanking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Los juegos extra de Telegram: cuál toca hoy, el ranking y la fila de fotos de Foto flash con sus preguntas. */
class PhotoGameController extends Controller
{
    private const MAX_SIDE = 1280;

    private const MAX_PIXELS = 40_000_000;

    public const OPTIONS = 4;

    public function index(GameClock $clock, TelegramRanking $ranking, ExtraNotice $notice, DailyExtra $extra, TelegramBot $bot): View
    {
        $real = fn ($q) => $q->whereNotNull('finished_at')->whereHas('user', fn ($u) => $u->where('is_test', false));

        return view('admin.photos.index', [
            'queue' => PhotoGame::whereNull('game_day')->orderBy('id')->get(),
            'played' => PhotoGame::whereNotNull('game_day')->orderByDesc('game_day')
                ->withCount('plays')->withAvg(['plays' => $real], 'score')->paginate(30),
            'today' => $clock->gameDay(),
            'outOn' => collect($extra->upcoming(60))->where('source', '!=', 'fixed')->filter(fn ($d) => $d['photo'])->mapWithKeys(fn ($d) => [$d['photo']->id => $d['day']]),
            'link' => $bot->enabled() ? $bot->extraLink() : null,
            'extra' => DailyExtra::NAMES[$extra->code()],
            'boards' => collect(DailyExtra::GAMES)->except('photo')
                ->flatMap(fn ($model, $code) => $model::withCount(['plays', 'plays as won_count' => fn ($q) => $q->where('status', 'won')])
                    ->withAvg(['plays' => $real], 'score')->orderByDesc('game_day')->limit(14)->get()
                    ->each(fn ($game) => $game->name = DailyExtra::NAMES[$code])->all())
                ->sortByDesc('game_day')->take(14),
            'notice' => ['pending' => $notice->pendingCount(), 'sent' => $notice->sentCount()],
            'rankings' => ['Hoy' => $ranking->day($clock->gameDay()), 'Esta semana' => $ranking->week($clock->gameDay())],
        ]);
    }

    /** Avisa por Telegram cuál es el juego extra de hoy. */
    public function notify(ExtraNotice $notice): RedirectResponse
    {
        $counts = $notice->send();
        $left = $notice->pendingCount();
        AuditLog::record('telegram.extra_notice_sent', 'telegram_notice', app(GameClock::class)->gameDay(), $counts + ['left' => $left]);

        return back()->with('status', "Aviso: {$counts['sent']} enviados por Telegram"
            .($counts['failed'] ? ", {$counts['failed']} fallidos" : '')
            .($left ? ". Faltan $left: apretá de nuevo para seguir." : '.'));
    }

    /** Pone esta foto como la de hoy, sea de la fila o una que ya salió. La que estaba vuelve a la fila. */
    public function useToday(PhotoGame $photo, GameClock $clock, DailyExtra $extra): RedirectResponse
    {
        $day = $clock->gameDay();
        DB::transaction(function () use ($photo, $day, $extra) {
            if ($photo->game_day?->toDateString() === $day) {
                return;
            }
            if (! $extra->clearToday()) {
                throw ValidationException::withMessages(['reuse' => 'El juego extra de hoy ya lo empezó alguien: no se puede cambiar. Dejá esta foto en la fila y sale otro día.']);
            }
            DB::table('extra_schedule')->where('photo_game_id', $photo->id)->orWhere('game_day', $day)->delete();
            $this->reusable($photo)->update(['game_day' => $day]);
        });
        AuditLog::record('photo.used_today', 'photo_game', $photo->id);

        return redirect()->route('admin.photos')->with('status', 'Listo: es la foto de hoy. Podés avisarla por Telegram.');
    }

    /** Devuelve a la fila una foto que ya salió. */
    public function requeue(PhotoGame $photo, GameClock $clock): RedirectResponse
    {
        if ($photo->game_day?->toDateString() === $clock->gameDay()) {
            throw ValidationException::withMessages(['reuse' => 'Es la foto de hoy: para cambiarla, poné otra.']);
        }
        if ($photo->game_day) {
            $this->reusable($photo)->update(['game_day' => null]);
            AuditLog::record('photo.requeued', 'photo_game', $photo->id);
        }

        return redirect()->route('admin.photos')->with('status', 'La foto volvió a la fila.');
    }

    /** Si ya la jugó alguien se usa una copia, así quedan las partidas y el promedio de aquel día. */
    private function reusable(PhotoGame $photo): PhotoGame
    {
        if (! $photo->plays()->exists()) {
            return $photo;
        }
        $name = Str::random(40).'.jpg';
        $disk = Storage::disk('local');
        if (! $disk->exists(PhotoGame::DIR.'/'.$photo->image) || ! $disk->copy(PhotoGame::DIR.'/'.$photo->image, PhotoGame::DIR.'/'.$name)) {
            throw ValidationException::withMessages(['reuse' => 'No encuentro el archivo de esa foto en el servidor: cargala de nuevo.']);
        }

        return PhotoGame::create(['questions' => $photo->questions, 'image' => $name]);
    }

    public function create(): View
    {
        return view('admin.photos.form', ['photo' => new PhotoGame(['questions' => []])]);
    }

    public function edit(PhotoGame $photo): View
    {
        return view('admin.photos.form', ['photo' => $photo]);
    }

    public function store(Request $request): RedirectResponse
    {
        $questions = $this->questions($request, imageRequired: true);
        $photo = PhotoGame::create(['questions' => $questions, 'image' => $this->saveImage($request->file('image'))]);
        AuditLog::record('photo.created', 'photo_game', $photo->id);

        return redirect()->route('admin.photos')->with('status', 'Foto cargada: quedó en la fila.');
    }

    public function update(Request $request, PhotoGame $photo): RedirectResponse
    {
        $this->abortIfPlayed($photo);
        $data = ['questions' => $this->questions($request)];
        $old = null;
        if ($request->hasFile('image')) {
            $old = $photo->image;
            $data['image'] = $this->saveImage($request->file('image'));
        }
        $photo->update($data);
        if ($old) {
            Storage::disk('local')->delete(PhotoGame::DIR.'/'.$old);
        }
        AuditLog::record('photo.updated', 'photo_game', $photo->id);

        return redirect()->route('admin.photos')->with('status', 'Foto guardada.');
    }

    public function destroy(PhotoGame $photo): RedirectResponse
    {
        $this->abortIfPlayed($photo);
        $photo->delete();
        Storage::disk('local')->delete(PhotoGame::DIR.'/'.$photo->image);
        AuditLog::record('photo.deleted', 'photo_game', $photo->id);

        return redirect()->route('admin.photos')->with('status', 'Foto borrada.');
    }

    private function abortIfPlayed(PhotoGame $photo): void
    {
        if ($photo->plays()->exists()) {
            throw ValidationException::withMessages(['questions' => 'Ya la jugó alguien: no se puede cambiar.']);
        }
    }

    private function questions(Request $request, bool $imageRequired = false): array
    {
        $data = $request->validate([
            'image' => [$imageRequired ? 'required' : 'nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:15360'],
            'questions' => ['required', 'array', 'size:'.PhotoFlash::QUESTIONS],
            'questions.*.text' => ['required', 'string', 'max:200'],
            'mode' => ['nullable', 'in:options,written'],
            ...($request->input('mode') === 'written' ? [
                'questions.*.written' => ['required', 'string', 'max:100'],
                'questions.*.aliases' => ['nullable', 'string', 'max:500'],
            ] : [
                'questions.*.options' => ['required', 'array', 'max:'.self::OPTIONS],
                'questions.*.options.*' => ['nullable', 'string', 'max:24'],
                'questions.*.answer' => ['required', 'integer', 'min:0', 'max:'.(self::OPTIONS - 1)],
            ]),
        ], [
            'image.required' => 'Falta la foto.',
            'image.uploaded' => 'La foto no se pudo subir: es más pesada de lo que acepta el servidor.',
            'image.mimetypes' => 'La foto tiene que ser JPG, PNG o WebP.',
            'image.max' => 'La foto puede pesar hasta 15 MB.',
            'questions.*.text.required' => 'Faltan preguntas: son '.PhotoFlash::QUESTIONS.'.',
            'questions.*.options.*.max' => 'Cada opción tiene hasta 24 caracteres.',
            'questions.*.written.required' => 'Escribí la respuesta de cada pregunta.',
            'questions.*.answer.required' => 'Marcá la respuesta correcta de cada pregunta.',
        ]);

        if ($request->input('mode') === 'written') {
            return array_map(fn ($question) => ['text' => trim($question['text']), 'answer' => trim($question['written']),
                'aliases' => array_values(array_filter(array_map('trim', explode(',', (string) ($question['aliases'] ?? '')))))],
                array_values($data['questions']));
        }

        $out = [];
        foreach (array_values($data['questions']) as $i => $question) {
            $options = array_filter(array_map(fn ($o) => trim((string) $o), $question['options']), fn ($o) => $o !== '');
            $correct = $options[(int) $question['answer']] ?? null;
            $options = array_values($options);
            if (count($options) < 2 || $correct === null || count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
                throw ValidationException::withMessages(['questions' => 'Pregunta '.($i + 1).': poné al menos dos opciones distintas, y marcá como correcta una que no esté vacía.']);
            }
            $out[] = ['text' => trim($question['text']), 'options' => $options, 'answer' => array_search($correct, $options, true)];
        }

        return $out;
    }

    /** La achica y la guarda de nuevo como JPG: así entra en Telegram y pierde los datos ocultos (ubicación, cámara). */
    private function saveImage(UploadedFile $file): string
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['image' => $why]);
        if (! function_exists('imagecreatefromstring')) {
            $fail('El servidor no tiene la extensión GD de PHP, que hace falta para preparar la foto.');
        }
        $size = @getimagesize($file->getPathname());
        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS) {
            $fail($size ? 'La foto es demasiado grande: achicala antes de subirla.' : 'No se pudo leer la foto: probá con otra en JPG.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file->getPathname())) ?: $fail('No se pudo leer la foto: probá con otra en JPG.');

        $exif = function_exists('exif_read_data') ? (@exif_read_data($file->getPathname()) ?: []) : [];
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        $image = $angle ? imagerotate($image, $angle, 0) : $image;

        $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $out = imagecreatetruecolor($width, $height);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // fondo para las PNG transparentes
        imagecopyresampled($out, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($out, null, 85);
        $name = Str::random(40).'.jpg';
        Storage::disk('local')->put(PhotoGame::DIR.'/'.$name, (string) ob_get_clean());

        return $name;
    }
}
