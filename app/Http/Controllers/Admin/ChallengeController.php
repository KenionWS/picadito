<?php

namespace App\Http\Controllers\Admin;

use App\Admin\ChallengeAdmin;
use App\Admin\ContentSummary;
use App\Admin\MessageUsage;
use App\Games\ChallengePublisher;
use App\Games\DailyNoticeSender;
use App\Games\ResultsSummary;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\DailyChallenge;
use App\Models\DailyNotice;
use App\Models\Play;
use App\Models\ResultsBroadcast;
use App\Models\User;
use App\Support\GameClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Desafío del día: cómo va, correcciones en vivo y envío del resumen de resultados. */
class ChallengeController extends Controller
{
    public function __construct(private ChallengeAdmin $admin, private GameClock $clock) {}

    public function show(Request $request, ResultsSummary $summary, ChallengePublisher $publisher): View
    {
        $day = $request->query('day', $this->clock->gameDay());
        if ($day === $this->clock->gameDay()) {
            $publisher->ensureForDay($day); // si el cron no corrió y nadie escribió, el de hoy sale acá (idempotente)
        }
        $challenge = DailyChallenge::with(['contentItem', 'gameType'])->whereDate('game_day', $day)->first();
        $recent = DailyChallenge::with('gameType')->orderByDesc('game_day')->limit(14)->get();

        $usage = app(MessageUsage::class)->current();

        if (! $challenge) {
            return view('admin.challenge.show', compact('day', 'challenge', 'recent', 'usage'));
        }

        $sample = User::where('is_test', false)
            ->whereIn('id', Play::select('user_id')->where('daily_challenge_id', $challenge->id)->where('status', 'won'))
            ->first() ?? new User(['alias' => 'Ejemplo', 'current_streak' => 3]);

        return view('admin.challenge.show', [
            'day' => $day,
            'challenge' => $challenge,
            'recent' => $recent,
            'usage' => $usage,
            'noticePending' => $challenge->status === 'live' && $day === $this->clock->gameDay() ? app(DailyNoticeSender::class)->pendingCount($challenge) : null,
            'notices' => DailyNotice::whereDate('game_day', $day)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'stats' => $this->admin->stats($challenge),
            'canAccept' => $this->admin->canAcceptAnswers($challenge),
            'realPlays' => $this->admin->realPlays($challenge),
            'replacements' => ContentItem::with('gameType')->whereIn('status', ['approved', 'scheduled'])
                ->orderByRaw('game_type_id = ? desc', [$challenge->game_type_id])->orderBy('game_type_id')->orderBy('id')->get(),
            'preview' => $challenge->status === 'voided' ? null : $summary->message($challenge, $sample)->body,
            'counts' => $this->admin->resultsCounts($challenge, $summary),
            'broadcasts' => ResultsBroadcast::whereDate('game_day', $challenge->game_day->toDateString())->orderByDesc('id')->get(),
            'isToday' => $challenge->game_day->toDateString() === $this->clock->gameDay(),
        ]);
    }

    public function accept(Request $request, DailyChallenge $challenge): RedirectResponse
    {
        $answer = $request->validate(['answer' => ['required', 'string', 'max:100']])['answer'];

        try {
            $result = $this->admin->acceptAnswer($challenge, $answer);
        } catch (RuntimeException $e) {
            return back()->withErrors(['answer' => $e->getMessage()]);
        }

        return back()->with('status', "«{$answer}» ahora es válida. Partidas recalculadas: {$result['recalculated']}; avisos por WhatsApp: {$result['notified']}.");
    }

    public function void(Request $request, DailyChallenge $challenge): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];
        if ($challenge->status === 'voided') {
            return back()->withErrors(['reason' => 'Ya estaba anulado.']);
        }

        $plays = $this->admin->void($challenge, $reason);

        return back()->with('status', "Desafío anulado ({$plays} partidas). No cuenta para rankings ni corta rachas.");
    }

    public function replace(Request $request, DailyChallenge $challenge): RedirectResponse
    {
        $data = $request->validate(['content_item_id' => ['required', 'integer'], 'discard_plays' => ['nullable', 'boolean']]);
        $content = ContentItem::with('gameType')->findOrFail($data['content_item_id']);

        try {
            $new = $this->admin->replace($challenge, $content, (bool) ($data['discard_plays'] ?? false));
        } catch (RuntimeException $e) {
            return back()->withErrors(['content_item_id' => $e->getMessage()]);
        }

        return redirect()->route('admin.challenge', ['day' => $new->game_day->toDateString()])
            ->with('status', 'Listo: ahora sale '.$content->gameType->name.' «'.ContentSummary::of($content).'».');
    }

    /** Manda ya el aviso del juego de hoy a los activos que no jugaron ni lo recibieron. */
    public function sendNotice(DailyChallenge $challenge, DailyNoticeSender $notices): RedirectResponse
    {
        if ($challenge->status !== 'live' || $challenge->game_day->toDateString() !== $this->clock->gameDay()) {
            return back()->withErrors(['notice' => 'Solo se puede avisar el juego de hoy.']);
        }

        $counts = $notices->sendNow($challenge);
        $left = $notices->pendingCount($challenge);
        AuditLog::record('challenge.notice_sent', 'daily_challenge', $challenge->id, $counts + ['left' => $left]);

        return back()->with('status', "Aviso: {$counts['sent']} enviados"
            .($counts['failed'] ? ", {$counts['failed']} fallidos" : '')
            .($left ? ". Faltan $left: apretá de nuevo para seguir." : '.'));
    }

    public function sendResults(Request $request, DailyChallenge $challenge, ResultsSummary $summary): RedirectResponse
    {
        if ($challenge->status === 'voided') {
            return back()->withErrors(['results' => 'El desafío está anulado: no hay resultados para mandar.']);
        }

        $broadcast = $summary->start($challenge->game_day->toDateString(), 'admin', $request->user('admin')->id);
        AuditLog::record('results.sent', 'results_broadcast', $broadcast->id, ['day' => $challenge->game_day->toDateString()]);

        return back()->with('status', 'Envío del resumen encolado. Solo les llega a quienes todavía no lo recibieron hoy.');
    }

    /** Progreso de los envíos del día (para refrescar la tabla). */
    public function broadcasts(DailyChallenge $challenge): JsonResponse
    {
        return response()->json(ResultsBroadcast::whereDate('game_day', $challenge->game_day->toDateString())->orderByDesc('id')->get()
            ->map(fn (ResultsBroadcast $b) => $b->only(['id', 'triggered_by', 'status', 'eligible', 'sent', 'skipped', 'failed'])
                + ['started_at' => $b->started_at?->format('H:i:s')]));
    }
}
