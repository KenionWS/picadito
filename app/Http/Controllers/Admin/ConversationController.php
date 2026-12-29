<?php

namespace App\Http\Controllers\Admin;

use App\Admin\StatisticsExclusions;
use App\Admin\PlayReset;
use App\Bot\OutboundMessage;
use App\Bot\Stickers;
use App\Games\Rankings;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Play;
use App\Models\User;
use App\Support\GameClock;
use App\WhatsApp\Comeback;
use App\WhatsApp\Sender;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Conversaciones: bandeja tipo WhatsApp, con la lista por último mensaje, el chat y los datos del contacto. */
class ConversationController extends Controller
{
    private const PAGE = 50;

    /** La Cloud API solo deja escribir libremente dentro de las 24 h del último mensaje del usuario. Telegram, siempre. */
    private const WINDOW_HOURS = 24;

    private const FILTERS = ['sin_responder', 'sin_entender', 'pausadas', 'bloqueadas', 'prueba'];

    private const CHANNELS = ['whatsapp', 'telegram'];

    public function index(Request $request): View
    {
        // ?lista=1: solo las filas, para refrescar la lista sin recargar la página.
        return view($request->boolean('lista') ? 'admin.conversations.list' : 'admin.conversations.index', $this->listData($request));
    }

    public function show(Request $request, User $user): View
    {
        // ?panel=1: solo el chat, para abrirlo al lado de la lista sin recargar la página.
        return $request->boolean('panel')
            ? view('admin.conversations.pane', $this->paneData($user))
            : view('admin.conversations.index', $this->listData($request, $user) + $this->paneData($user));
    }

    /** Mensajes nuevos (after) para el auto-refresh del chat, o los anteriores a uno (before). */
    public function poll(Request $request, User $user): JsonResponse
    {
        if ($before = $request->integer('before')) {
            return response()->json($this->page($user, $before));
        }

        $messages = $user->messages()->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get();

        return response()->json([
            'messages' => $messages->map(fn (Message $m) => $this->present($m)),
            'window_ends_at' => $this->windowEndsAt($user)?->toIso8601String(),
        ]);
    }

    private function listData(Request $request, ?User $selected = null): array
    {
        $q = trim((string) $request->query('q', ''));
        $filter = in_array($request->query('estado'), self::FILTERS, true) ? $request->query('estado') : '';
        $channel = in_array($request->query('canal'), self::CHANNELS, true) ? $request->query('canal') : '';
        $digits = preg_match('/\p{L}/u', $q) ? '' : preg_replace('/\D/', '', $q); // con letras no es un teléfono
        // Un código de invitación, solo o como llega en el link: RE22J9, j-RE22J9-142 o /start j-RE22J9.
        $code = preg_match('/^(?:\/start\s+)?(?:j-)?([a-z0-9]{4,12})(?:-\d{1,6})?$/i', $q, $m) ? strtoupper($m[1]) : '';
        $lastInbound = fn () => Message::selectRaw('max(id)')->whereColumn('user_id', 'users.id')->where('direction', 'in');

        $users = User::query()
            ->select('users.*')
            ->selectSub(Message::selectRaw('max(id)')->whereColumn('user_id', 'users.id'), 'last_message_id')
            ->selectSub($lastInbound(), 'last_inbound_id')
            ->where('is_test', $filter === 'prueba')
            ->when($filter === 'pausadas', fn ($query) => $query->where('bot_paused', true))
            ->when($channel !== '', fn ($query) => $query->onChannel($channel))
            ->when($filter === 'bloqueadas', fn ($query) => $query->where('status', 'blocked'))
            ->when($filter === 'sin_responder', fn ($query) => $query->awaitingReply())
            ->when($filter === 'sin_entender', fn ($query) => $query->whereExists(
                Message::from('messages as m')->selectRaw('1')->where('m.understood', false)
                    ->where('m.id', '=', Message::from('messages as li')->selectRaw('max(li.id)')->whereColumn('li.user_id', 'users.id')->where('li.direction', 'in'))))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('alias', 'like', "%$q%")
                ->orWhere('profile_name', 'like', "%$q%")
                ->when($digits !== '', fn ($w) => $w->orWhere('wa_id', 'like', "%$digits%"))
                ->when($code !== '', fn ($w) => $w->orWhere('referral_code', $code) // de quién es y a quiénes trajo
                    ->orWhereHas('referrer', fn ($r) => $r->where('referral_code', $code)))))
            ->orderByDesc('last_message_id')->orderByDesc('id')
            ->paginate(30)->withPath(route('admin.conversations'));
        $params = array_filter(['q' => $q, 'estado' => $filter, 'canal' => $channel]);
        $users->appends($params);

        return [
            'users' => $users,
            'lastMessages' => Message::whereIn('id', $users->pluck('last_message_id')->filter())
                ->get(['id', 'type', 'body', 'direction', 'sent_by', 'created_at'])->keyBy('id'),
            'lastInbound' => Message::whereIn('id', $users->pluck('last_inbound_id')->filter())->where('understood', false)->pluck('id', 'id'),
            'q' => $q,
            'filter' => $filter,
            'channel' => $channel,
            'selected' => $selected,
            'homeUrl' => route('admin.conversations', $params),
            'listUrl' => route('admin.conversations', $params + ['lista' => 1] + ($users->currentPage() > 1 ? ['page' => $users->currentPage()] : [])),
        ];
    }

    private function paneData(User $user): array
    {
        return [
            'user' => $user,
            'data' => [
                'id' => $user->id,
                'name' => $user->displayName(),
                'channel' => $user->channel(),
                'telegram_blocked' => $user->telegram_blocked,
                'window_ends_at' => $this->windowEndsAt($user)?->toIso8601String(),
                'urls' => ['messages' => route('admin.conversations.poll', $user)],
            ] + $this->page($user),
            'plays' => $user->plays()->with('challenge')->orderByDesc('id')->limit(5)->get(),
            'finishedPlays' => $user->plays()->whereIn('status', Rankings::FINISHED)->count(),
            'today' => app(GameClock::class)->gameDay(),
            'telegramUsername' => $this->telegramUsername($user),
        ];
    }

    /** El @usuario de Telegram, del último mensaje que mandó. Es opcional: no todos tienen. */
    private function telegramUsername(User $user): ?string
    {
        if ($user->telegram_id === null) {
            return null;
        }
        $update = $user->messages()->where('direction', 'in')->where('channel', 'telegram')->orderByDesc('id')->first()?->payload['update'] ?? [];

        return $update['callback_query']['from']['username'] ?? $update['message']['from']['username'] ?? null;
    }

    /** Una tanda de mensajes: los últimos, o los anteriores a $before. */
    private function page(User $user, int $before = 0): array
    {
        $messages = $user->messages()->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();

        return [
            'messages' => $messages->map(fn (Message $m) => $this->present($m)),
            'has_older' => $messages->isNotEmpty() && $user->messages()->where('id', '<', $messages->first()->id)->exists(),
        ];
    }

    /** Iniciales para el avatar: "Ana Paz" → AP; un teléfono → sus dos últimos dígitos. */
    public static function initials(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (! $words) {
            return '?';
        }
        if (ctype_digit(implode('', $words))) {
            return substr(implode('', $words), -2);
        }

        return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1] ?? '', 0, 1));
    }

    public function reply(Request $request, User $user, Sender $sender): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);

        if ($user->channel() === 'telegram' && $user->telegram_blocked) {
            return $this->replyError($request, 'Bloqueó el bot en Telegram: no se le puede escribir hasta que vuelva a escribir.');
        }
        if ($user->channel() === 'whatsapp' && ! $this->windowEndsAt($user)?->isFuture()) {
            return $this->replyError($request, 'Pasaron más de 24 h desde el último mensaje del usuario: WhatsApp no deja escribirle libremente.');
        }

        [$message] = $sender->send($user, [OutboundMessage::text($data['text'])], 'admin_reply', null, 'admin', $request->user('admin')->id);
        AuditLog::record('conversation.reply', 'user', $user->id, ['message_id' => $message->id]);

        if ($message->delivery_status === 'failed') {
            $app = $message->channel === 'telegram' ? 'Telegram' : 'WhatsApp';

            return $this->replyError($request, $app.' rechazó el mensaje: '.($message->error['message'] ?? 'error desconocido'));
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Mensaje enviado.');
    }

    private function replyError(Request $request, string $error): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $error], 422) : back()->withErrors(['text' => $error]);
    }

    /**
     * Saca la marca de "el bot no entendió" sin contestar. Viene el mensaje que se estaba viendo: si mientras tanto
     * escribió otra cosa que tampoco se entendió, esa sigue marcada.
     */
    public function unmark(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'integer']]);
        $message = $user->messages()->where('direction', 'in')->findOrFail($data['message']);

        if ($message->understood === false) {
            $message->update(['understood' => true]);
            AuditLog::record('conversation.unmarked', 'user', $user->id, ['message_id' => $message->id]);
        }

        return back()->with('status', 'Conversación desmarcada.');
    }

    public function togglePause(User $user): RedirectResponse
    {
        $user->update(['bot_paused' => ! $user->bot_paused]);
        AuditLog::record($user->bot_paused ? 'user.bot_paused' : 'user.bot_resumed', 'user', $user->id);

        return back()->with('status', $user->bot_paused
            ? 'Bot pausado: el usuario no recibe respuestas automáticas hasta que lo reanudes.'
            : 'Bot reanudado.');
    }

    /** Que lo que hace esta cuenta no cuente en Estadísticas, o que vuelva a contar. */
    public function toggleStats(User $user, StatisticsExclusions $exclusions): RedirectResponse
    {
        return back()->with('status', $exclusions->toggle($user)
            ? 'Lo que hace esta persona ya no cuenta en Estadísticas. Juega igual que siempre.'
            : 'Esta persona vuelve a contar en Estadísticas.');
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
            'image_url' => $m->type === 'sticker' ? Stickers::previewUrl(Stickers::nameFromBody($m->body)) : ($m->payload['image']['link'] ?? $m->payload['photo'] ?? null),
            'sticker' => $m->type === 'sticker',
            'buttons' => match (true) {
                $m->type === 'template' => [Comeback::BUTTON_TELEGRAM, Comeback::BUTTON_WHATSAPP],
                // Las filas con varios botones son el tablero de un juego: no se listan.
                $m->channel === 'telegram' => array_column(array_merge([], ...array_filter($m->payload['reply_markup']['inline_keyboard'] ?? [], fn ($row) => count($row) === 1)), 'text'),
                default => array_map(fn ($b) => $b['reply']['title'] ?? '', $m->payload['interactive']['action']['buttons'] ?? []),
            },
            'channel' => $m->channel,
            'intent' => $m->intent,
            'understood' => $m->understood,
            'delivery' => $m->delivery_status,
            'error' => $m->error['message'] ?? null,
            'time' => $m->created_at?->format('H:i'),
            'day' => match (true) {
                $m->created_at === null => '',
                $m->created_at->isToday() => 'Hoy',
                $m->created_at->isYesterday() => 'Ayer',
                default => $m->created_at->format('d/m/Y'),
            },
        ];
    }
}
