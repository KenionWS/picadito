<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Settings;
use App\Telegram\TelegramBot;
use App\WhatsApp\Comeback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Reactivar: la plantilla de WhatsApp para invitar a volver a quien no escribe hace más de 24 h. */
class ComebackController extends Controller
{
    public const MAX_PER_SEND = 250;

    public function index(Comeback $comeback, TelegramBot $telegram): View
    {
        return view('admin.comeback.index', [
            'template' => $comeback->template(),
            'pending' => $comeback->pendingCount(),
            'results' => $comeback->results(),
            'telegram' => $telegram->enabled(),
            'rate' => (float) config('whatsapp.marketing_message_usd'),
            'linkUrl' => url('/t').'/{{1}}',
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $name = (string) ($request->validate(
            ['template' => ['nullable', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/']],
            ['template.regex' => 'Es el nombre tal cual está en Meta: minúsculas, números y guiones bajos.'],
        )['template'] ?? '');
        $before = $settings->get('comeback_template', '');
        $settings->set('comeback_template', $name);
        AuditLog::record('settings.comeback_updated', 'setting', 'comeback_template', ['before' => $before, 'after' => $name]);

        return back()->with('status', 'Guardado.');
    }

    public function send(Request $request, Comeback $comeback): RedirectResponse
    {
        $limit = (int) $request->validate(
            ['limit' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PER_SEND]],
            ['limit.*' => 'Poné un número de 1 a '.self::MAX_PER_SEND.'.'],
        )['limit'];

        try {
            $counts = $comeback->send($limit);
        } catch (RuntimeException $e) {
            return back()->withErrors(['limit' => $e->getMessage()]);
        }
        AuditLog::record('comeback.sent', 'setting', 'comeback_template', $counts + ['limit' => $limit]);

        $response = back()->with('status', "Invitaciones: {$counts['sent']} enviadas".($counts['failed'] ? ", {$counts['failed']} fallidas." : '.'));

        return $counts['failed']
            ? $response->withErrors(['limit' => "WhatsApp rechazó {$counts['failed']}: ".($counts['error'] ?? 'error desconocido').'. A esas personas se les puede reintentar mañana.'])
            : $response;
    }
}
