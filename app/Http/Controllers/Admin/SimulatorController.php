<?php

namespace App\Http\Controllers\Admin;

use App\Bot\InboundProcessor;
use App\Bot\OutboundMessage;
use App\Bot\Stickers;
use App\Http\Controllers\Controller;
use App\Models\DailyChallenge;
use App\Models\Message;
use App\Models\Play;
use App\Models\PlayMove;
use App\Models\User;
use App\Models\UserSession;
use App\Support\GameClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Chat de prueba contra el mismo Router y GameEngine, sin pasar por WhatsApp.
 * Cada admin tiene su usuario de test (is_test = 1): queda fuera de rankings y métricas.
 */
class SimulatorController extends Controller
{
    public function show(Request $request, GameClock $clock): View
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

        return view('admin.simulator', [
            'history' => $history,
            'challenges' => $challenges,
            'today' => $clock->gameDay(),
            'testUser' => $user,
        ]);
    }

    public function send(Request $request, InboundProcessor $processor, GameClock $clock): JsonResponse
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

        try {
            $reply = $processor->process($message);
        } catch (LockTimeoutException) {
            return response()->json(['error' => 'Hay otro mensaje procesándose, probá de nuevo.'], 409);
        }

        return response()->json([
            'intent' => $reply?->intent,
            'understood' => $reply?->understood,
            'replies' => array_map(fn (OutboundMessage $m) => $m->toArray(), $reply?->messages ?? []),
        ]);
    }

    /** Borra todo lo del usuario de test para arrancar de cero (vuelve a pasar por el onboarding). */
    public function reset(Request $request): JsonResponse
    {
        abort_unless($request->user('admin')->canEdit(), 403);

        $user = $this->testUser($request);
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

    private function testUser(Request $request): User
    {
        $admin = $request->user('admin');

        return User::firstOrCreate(
            ['wa_id' => 'sim-'.$admin->id],
            ['is_test' => true, 'profile_name' => 'Simulador '.$admin->id],
        );
    }
}
