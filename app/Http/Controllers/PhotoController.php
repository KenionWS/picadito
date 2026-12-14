<?php

namespace App\Http\Controllers;

use App\Models\PhotoGame;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Sirve las fotos de Foto flash para que Telegram las baje. El nombre al azar hace de clave: el jugador no ve la URL. */
class PhotoController extends Controller
{
    public function __invoke(string $file): Response
    {
        $path = PhotoGame::DIR.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/jpeg', 'X-Robots-Tag' => 'noindex']);
    }
}
