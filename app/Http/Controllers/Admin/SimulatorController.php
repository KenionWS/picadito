<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ContentSummary;
use App\Bot\BotReply;
use App\Bot\InboundProcessor;
use App\Bot\OutboundMessage;
use App\Bot\Stickers;
use App\Games\GamePreview;
use App\Games\GameRegistry;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\GameType;
use App\Models\Message;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\User;
use App\Models\UserSession;
use App\Support\GameClock;
use App\WhatsApp\Sender;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Chat de prueba contra el mismo Router y GameEngine, sin pasar por WhatsApp.
 * También deja probar cualquier contenido, publicado o no (GamePreview).
 * Cada admin tiene su usuario de test (is_test = 1): queda fuera de rankings y métricas.
 */
class SimulatorController extends Controller
{
    public function show(Request $request, GameClock $clock, GameRegistry $registry, GamePreview $preview): View
    {
        $user = $this->testUser($request);

        $history = Message::where('user_id', $user->id)->orderBy('id')->limit(200)->get()
            ->map(fn (Message $m) => [
                'direction' => $m->direction,
                'body' => $m->type === 'sticker' ? '' : $m->body,
                'buttons' => $m->payload['interactive']['action']['buttons'] ?? [],
                'image_url' => $m->type === 'sticker' ? Stickers::previewUrl(Stickers::nameFromBody($m->body)) : ($m->payload['image']['link'] ?? null),
                'sticker' => $m->type === 'sticker',
                'intent' => $m->intent,
            ]);

        $challenges = DailyChallenge::with('gameType')->orderByDesc('game_day')->limit(30)->get();

        $statuses = ['approved' => 'sin usar', 'scheduled' => 'programado', 'draft' => 'borrador', 'used' => 'ya salió', 'archived' => 'archivado'];
        $items = ContentItem::with('gameType')->orderBy('id')->get()
            ->sortBy(fn (ContentItem $c) => array_search($c->status, array_keys($statuses), true))->groupBy('game_type_id');
        $games = GameType::orderBy('id')->get()->filter(fn (GameType $g) => $registry->has($g->code))->map(fn (GameType $g) => [
            'name' => trim($g->emoji.' '.$g->name).($g->is_active ? '' : ' (apagado)'),
            'items' => $items->get($g->id, collect())->map(fn (ContentItem $c) => [
                'id' => $c->id,
                'label' => '#'.$c->id.' '.ContentSummary::of($c).' · '.([1 => 'fácil', 2 => 'media', 3 => 'difícil'][$c->difficulty] ?? '').' · '.($statuses[$c->status] ?? $c->status),
            ])->values(),
        ])->values();

        return view('admin.simulator', [
            'games' => $games,
            'previewing' => $this->previewName($preview->current($user)),
            'history' => $history,
            'challenges' => $challenges,
            'today' => $clock->gameDay(),
            'testUser' => $user,
        ]);
    }

    public function send(Request $request, InboundProcessor $processor, GameClock $clock, GamePreview $preview, Sender $sender): JsonResponse
    {
        abort_unless($request->user('admin')->canEdit(), 403);

        $data = $request->validate([
            'text' => 'required|string|max:500',
            'title' => 'nullable|string|max:100',      // si viene de un botón: el título que se ve
            'date' => 'nullable|date_format:Y-m-d',    // jugar el desafío de otra fecha
        ]);

        if (! empty($data['date'])) {
            abort_unless(DailyChallenge::whereDate('game_day', $data['date'])->exists(), 422, 'No hay desafío para esa fecha.');
            $clock->travelTo(CarbonImmutable::parse($data['date'].' 12:00', config('app.timezone')));
        }

        $user = $this->testUser($request);
        $user->update(['last_inbound_at' => now()]);
        $isButton = ! empty($data['title']);

        $message = Message::create([
            'user_id' => $user->id,
            'direction' => 'in',
            'type' => $isButton ? 'button_reply' : 'text',
            'body' => $isButton ? $data['title'] : $data['text'],
            'payload' => $isButton
                ? ['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $data['text'], 'title' => $data['title']]]]
                : ['type' => 'text', 'text' => ['body' => $data['text']]],
            'sent_by' => 'user',
        ]);

        // Con una partida de prueba abierta contesta esa partida, salvo que se haya elegido otra fecha.
        if (empty($data['date']) && ($reply = $preview->handle($user, $data['text']))) {
            $message->update(['intent' => $reply->intent, 'understood' => $reply->understood]);
            $sender->send($user, $reply->messages, $reply->intent);

            return $this->replyJson($reply, $user, $preview);
        }

        try {
            $reply = $processor->process($message);
        } catch (LockTimeoutException) {
            return response()->json(['error' => 'Hay otro mensaje procesándose, probá de nuevo.'], 409);
        }

        return $this->replyJson($reply, $user, $preview);
    }

    /** Arranca una partida de prueba con cualquier contenido: no publica nada ni cambia el calendario. */
    public function preview(Request $request, GamePreview $preview, Sender $sender): JsonResponse
    {
        abort_unless($request->user('admin')->canEdit(), 403);

        $id = $request->validate(['content_item_id' => 'required|integer'])['content_item_id'];
        $content = ContentItem::with('gameType')->findOrFail($id);
        $user = $this->testUser($request);

        try {
            $reply = $preview->start($user, $content);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $sender->send($user, $reply->messages, $reply->intent);

        return $this->replyJson($reply, $user, $preview);
    }

    public function stopPreview(Request $request, GamePreview $preview): JsonResponse
    {
        abort_unless($request->user('admin')->canEdit(), 403);
        $preview->stop($this->testUser($request));

        return response()->json(['ok' => true]);
    }

    /** Borra todo lo del usuario de test para arrancar de cero (vuelve a pasar por el onboarding). */
    public function reset(Request $request, GamePreview $preview): JsonResponse
    {
        abort_unless($request->user('admin')->canEdit(), 403);

        $user = $this->testUser($request);
        $preview->stop($user);
        DB::transaction(function () use ($user) {
            $playIds = Play::where('user_id', $user->id)->pluck('id');
            PlayMove::whereIn('play_id', $playIds)->delete();
            Play::whereIn('id', $playIds)->delete();
            Message::where('user_id', $user->id)->delete();
            UserSession::where('user_id', $user->id)->delete();
            $user->delete();
        });

        return response()->json(['ok' => true]);
    }

    private function replyJson(?BotReply $reply, User $user, GamePreview $preview): JsonResponse
    {
        return response()->json([
            'intent' => $reply?->intent,
            'understood' => $reply?->understood,
            'replies' => array_map(fn (OutboundMessage $m) => $m->toArray(), $reply?->messages ?? []),
            'previewing' => $this->previewName($preview->current($user)),
        ]);
    }

    /** "🔤 Palabra oculta #12" de la partida de prueba abierta, o null. */
    private function previewName(?array $current): ?string
    {
        return $current ? trim(($current['snapshot']['_meta']['emoji'] ?? '').' '.$current['snapshot']['_meta']['name']).' #'.$current['content_id'] : null;
    }

    private function testUser(Request $request): User
    {
        $admin = $request->user('admin');

        return User::firstOrCreate(
            ['wa_id' => 'sim-'.$admin->id],
            ['is_test' => true, 'profile_name' => 'Simulador '.$admin->id],
        );
    }
}
