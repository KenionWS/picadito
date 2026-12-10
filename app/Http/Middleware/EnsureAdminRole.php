<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permisos del admin por rol: owner (todo), editor (contenido, calendario, conversaciones) y viewer (solo lectura).
 * Uso: ->middleware('admin.role:edit') o ->middleware('admin.role:owner').
 */
class EnsureAdminRole
{
    public function handle(Request $request, Closure $next, string $level = 'edit'): Response
    {
        $admin = $request->user('admin');

        $allowed = match ($level) {
            'owner' => $admin?->role === 'owner',
            default => $admin?->canEdit() ?? false,
        };

        abort_unless($allowed, 403, 'Tu rol no permite hacer esto.');

        return $next($request);
    }
}
