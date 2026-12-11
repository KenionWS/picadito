<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sirve los archivos de /brand (logos, favicon, imágenes para redes) sin duplicarlos en public/. */
class BrandController extends Controller
{
    public function __invoke(string $file): BinaryFileResponse
    {
        $path = base_path('brand/'.basename($file));
        abort_unless(is_file($path), 404);

        $type = str_ends_with($path, '.png') ? 'image/png' : 'image/svg+xml';

        return response()->file($path, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=86400']);
    }
}
