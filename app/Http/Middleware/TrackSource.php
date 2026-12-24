<?php

namespace App\Http\Middleware;

use App\Admin\Sources;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Anota de dónde viene quien abre una página pública con ?de=<código>. */
class TrackSource
{
    public function __construct(private Sources $sources) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->sources->visited($request);

        return $next($request);
    }
}
