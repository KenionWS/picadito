<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PlayReset;
use App\Bot\OutboundMessage;
use App\Bot\Stickers;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Play;
use App\Models\User;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Conversaciones: lista de usuarios por último mensaje y chat tipo WhatsApp. */
class ConversationController extends Controller
{
    private const PAGE = 50;

    /** La Cloud API solo deja escribir libremente dentro de las 24 h del último mensaje del usuario. */
    private const WINDOW_HOURS = 24;

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $showTest = $request->boolean('test');

        $users = User::query()
            ->select('users.*')
            ->selectSub(Message::selectRaw('max(created_at)')->whereColumn('user_id', 'users.id'), 'last_message_at')
            ->selectSub(Message::select('body')->whereColumn('user_id', 'users.id')->orderByDesc('id')->limit(1), 'last_body')
            ->when(! $showTest, fn ($query) => $query->where('is_test', false))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('alias', 'like', "%$q%")
                ->orWhere('profile_name', 'like', "%$q%")
                ->orWhere('wa_id', 'like', '%'.preg_replace('/\D/', '', $q).'%')))
            ->orderByDesc('last_message_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.conversations.index', compact('users', 'q', 'showTest'));
    }

    public function show(Request $request, User $user, GameClock $clock): View
    {
        $before = $request->integer('before');
        $messages = $user->messages()
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();

        $hasOlder = $messages->isNotEmpty() && $user->messages()->where('id', '<', $messages->first()->id)->exists();

        return view('admin.conversations.show', [
            'user' => $user,
            'messages' => $messages->map(fn (Message $m) => $this->present($m)),
            'hasOlder' => $hasOlder,
            'olderUrl' => $hasOlder ? route('admin.conversations.show', [$user, 'before' => $messages->first()->id]) : null,
            'windowEndsAt' => $this->windowEndsAt($user),
            'plays' => $user->plays()->with('challenge')->orderByDesc('id')->limit(5)->get(),
            'today' => $clock->gameDay(),
        ]);
    }

    /** Mensajes nuevos para el auto-refresh del chat. */
    public function poll(Request $request, User $user): JsonResponse
    {
        $messages = $user->messages()->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get();
        $user->refresh();

        return response()->json([
            'messages' => $messages->map(fn (Message $m) => $this->present($m)),
            'window_ends_at' => $this->windowEndsAt($user)?->toIso8601String(),
        ]);
    }

    public function reply(Request $request, User $user, Sender $sender): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);

        if (! $this->windowEndsAt($user)?->isFuture()) {
            return back()->withErrors(['text' => 'Pasaron más de 24 h desde el último mensaje del usuario: WhatsApp no deja escribirle libremente.']);
        }

        [$message] = $sender->send($user, [OutboundMessage::text($data['text'])], 'admin_reply', null, 'admin', $request->user('admin')->id);
        AuditLog::record('conversation.reply', 'user', $user->id, ['message_id' => $message->id]);

        return $message->delivery_status === 'failed'
            ? back()->withErrors(['text' => 'WhatsApp rechazó el mensaje: '.($message->error['message'] ?? 'error desconocido')])
            : back()->with('status', 'Mensaje enviado.');
    }

    public function togglePause(User $user): RedirectResponse
    {
        $user->update(['bot_paused' => ! $user->bot_paused]);
        AuditLog::record($user->bot_paused ? 'user.bot_paused' : 'user.bot_resumed', 'user', $user->id);

        return back()->with('status', $user->bot_paused
            ? 'Bot pausado: el usuario no recibe respuestas automáticas hasta que lo reanudes.'
            : 'Bot reanudado.');
    }

    /** Borra la partida para que el usuario pueda volver a jugar ese desafío (para pruebas). */
    public function resetPlay(User $user, Play $play, PlayReset $reset): RedirectResponse
    {
        abort_unless($play->user_id === $user->id, 404);

        $summary = ['challenge' => $play->daily_challenge_id, 'status' => $play->status, 'score' => $play->score];
        $reset->reset($play);
        AuditLog::record('play.reset', 'user', $user->id, $summary);

        return back()->with('status', 'Partida borrada: ya puede volver a jugar el desafío mandando JUGAR.');
    }

    public function toggleBlock(User $user): RedirectResponse
    {
        $blocked = $user->status === 'blocked';
        $user->update(['status' => $blocked ? 'active' : 'blocked']);
        AuditLog::record($blocked ? 'user.unblocked' : 'user.blocked', 'user', $user->id);

        return back()->with('status', $blocked ? 'Usuario desbloqueado.' : 'Usuario bloqueado: el bot ya no le responde.');
    }

    private function windowEndsAt(User $user): ?CarbonInterface
    {
        return $user->last_inbound_at?->copy()->addHours(self::WINDOW_HOURS);
    }

    private function present(Message $m): array
    {
        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'sent_by' => $m->sent_by,
            'body' => $m->type === 'sticker' ? '' : ($m->body ?? ''),
            'image_url' => $m->type === 'sticker' ? Stickers::previewUrl(Stickers::nameFromBody($m->body)) : ($m->payload['image']['link'] ?? null),
            'sticker' => $m->type === 'sticker',
            'buttons' => array_map(
                fn ($b) => $b['reply']['title'] ?? '',
                $m->payload['interactive']['action']['buttons'] ?? [],
            ),
            'intent' => $m->intent,
            'understood' => $m->understood,
            'delivery' => $m->delivery_status,
            'error' => $m->error['message'] ?? null,
            'time' => $m->created_at?->timezone(config('app.timezone'))->format('d/m H:i'),
        ];
    }
}
