<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sirve los SVG de /brand (logo y favicon del admin) sin duplicarlos en public/. */
class BrandController extends Controller
{
    public function __invoke(string $file): BinaryFileResponse
    {
        $path = base_path('brand/'.basename($file));
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']);
    }
}
