<?php

namespace App\Admin;

use App\Models\PhotoGame;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Prepara y guarda las fotos de los juegos de Telegram, en el disco privado y con un nombre al azar. */
class PhotoStore
{
    private const MAX_PIXELS = 40_000_000;

    /** Lo que se le pide a la foto en el formulario. */
    public static function rules(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:15360'];
    }

    public const MESSAGES = [
        'image.required' => 'Falta la foto.',
        'image.uploaded' => 'La foto no se pudo subir: es más pesada de lo que acepta el servidor.',
        'image.mimetypes' => 'La foto tiene que ser JPG, PNG o WebP.',
        'image.max' => 'La foto puede pesar hasta 15 MB.',
    ];

    /** La foto subida, ya derecha. */
    public function read(UploadedFile $file): GdImage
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

        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    /** Una que ya estaba guardada. */
    public function open(string $name): GdImage
    {
        $data = Storage::disk('local')->get(PhotoGame::DIR.'/'.$name);

        return ($data ? @imagecreatefromstring($data) : false)
            ?: throw ValidationException::withMessages(['image' => 'No encuentro el archivo de esa foto en el servidor: cargala de nuevo.']);
    }

    /**
     * La guarda como JPG nuevo: así entra en Telegram y pierde los datos ocultos (ubicación, cámara).
     *
     * @param  array{0:int,1:int,2:int,3:int}|null  $area  qué parte: x, y, ancho y alto; null = toda
     * @param  bool  $fill  agrandarla hasta ese tamaño si es más chica
     * @param  bool  $gray  en blanco y negro
     */
    public function save(GdImage $image, int $side = 1280, ?array $area = null, bool $fill = false, bool $gray = false): string
    {
        [$x, $y, $w, $h] = $area ?? [0, 0, imagesx($image), imagesy($image)];
        $scale = $side / max($w, $h);
        $scale = $fill ? $scale : min(1, $scale);
        $width = max(1, (int) round($w * $scale));
        $height = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($width, $height);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // fondo para las PNG transparentes
        imagecopyresampled($out, $image, 0, 0, $x, $y, $width, $height, $w, $h);
        if ($gray) {
            imagefilter($out, IMG_FILTER_GRAYSCALE);
        }

        ob_start();
        imagejpeg($out, null, 85);
        $name = Str::random(40).'.jpg';
        Storage::disk('local')->put(PhotoGame::DIR.'/'.$name, (string) ob_get_clean());

        return $name;
    }

    public function delete(string ...$names): void
    {
        Storage::disk('local')->delete(array_map(fn ($name) => PhotoGame::DIR.'/'.$name, $names));
    }
}
