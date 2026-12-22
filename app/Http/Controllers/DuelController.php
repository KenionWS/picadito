<?php

namespace App\Http\Controllers;

use App\Bot\AliasValidator;
use App\Bot\BotUi;
use App\Duels\Duels;
use App\Duels\Tateti;
use App\Models\Duel;
use App\Support\BotTexts;
use App\Telegram\DuelTable;
use App\Telegram\TelegramBot;
use App\Telegram\TelegramFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * El tateti 1 vs 1 en la web, sin cuenta: cada uno pone su nombre y una cookie recuerda su lugar. La página pregunta cada
 * tanto si hubo cambios (el hosting no tiene websockets). El rival puede estar en Telegram: DuelTable le avisa.
 */
class DuelController extends Controller
{
    public const COOKIE = 'bocho_duelos';

    public function __construct(
        private Duels $duels,
        private DuelTable $table,
        private TelegramBot $telegram,
        private BotTexts $texts,
        private AliasValidator $aliases,
    ) {}

    public function create(): View
    {
        return view('public.duel-new');
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $this->name($request);
        $browser = $this->browser($request) ?? Str::random(40);
        $duel = $this->duels->create($browser, $name);

        return redirect()->route('duels.show', $duel->code)->withCookie($this->cookie($browser));
    }

    public function show(Request $request, string $code): View|RedirectResponse
    {
        $duel = $this->duels->find($code);
        if (! $duel) {
            return redirect()->route('duels.create');
        }
        $seat = $duel->seatOfBrowser($this->browser($request));

        return view(match (true) {
            $seat !== null => 'public.duel',
            $duel->status === 'waiting' => 'public.duel-invited',
            default => 'public.duel-full',
        }, [
            'duel' => $duel,
            'state' => $seat === null ? null : $this->state($duel, $seat),
            'inviteUrl' => BotUi::waShareUrl($this->texts->get('duel_invite', ['name' => $duel->name(0), 'link' => route('duels.show', $duel->code)])),
            'telegramUrl' => $this->telegram->enabled() ? $this->telegram->duelLink($duel, $seat) : null,
        ]);
    }

    public function join(Request $request, string $code): RedirectResponse
    {
        $duel = $this->duels->find($code) ?? abort(404);
        $name = $this->name($request);
        $browser = $this->browser($request) ?? Str::random(40);
        if ($joined = $this->duels->join($duel, $browser, $name)) {
            $this->tell($joined);
        }

        // Si alguien aceptó primero, la página lo dice.
        return redirect()->route('duels.show', $duel->code)->withCookie($this->cookie($browser));
    }

    /** La página manda la versión que tiene: si no cambió nada, no hay nada que contestar. */
    public function poll(Request $request, string $code): JsonResponse|Response
    {
        [$duel, $seat] = $this->seated($request, $code);

        return $request->integer('v') === $duel->version ? response()->noContent() : response()->json($this->state($duel, $seat));
    }

    public function play(Request $request, string $code): JsonResponse
    {
        [$duel, $seat] = $this->seated($request, $code);
        $cell = $request->validate(['cell' => ['required', 'integer', 'between:0,'.(Tateti::CELLS - 1)]])['cell'];

        return $this->changed($duel, $seat, $this->duels->play($duel, $seat, (int) $cell));
    }

    public function rematch(Request $request, string $code): JsonResponse
    {
        [$duel, $seat] = $this->seated($request, $code);

        return $this->changed($duel, $seat, $this->duels->rematch($duel, $seat), fresh: true);
    }

    /** Contesta cómo quedó. Si no se pudo (los dos tocaron a la vez), cómo está ahora. */
    private function changed(Duel $duel, int $seat, ?Duel $changed, bool $fresh = false): JsonResponse
    {
        if ($changed) {
            $this->tell($changed, $fresh);
        }

        return response()->json($this->state($changed ?? $duel->refresh(), $seat));
    }

    /** Le avisa por Telegram a quien esté ahí, después de contestar: Telegram puede tardar. */
    private function tell(Duel $duel, bool $fresh = false): void
    {
        if ($duel->p0_user_id || $duel->p1_user_id) {
            defer(fn () => $this->table->sync($duel, $fresh));
        }
    }

    /** @return array{0:Duel,1:int} */
    private function seated(Request $request, string $code): array
    {
        $duel = $this->duels->find($code) ?? abort(404);

        return [$duel, $duel->seatOfBrowser($this->browser($request)) ?? abort(403)];
    }

    /** Lo que necesita la página para dibujar la partida. "me" es su lugar: 0 juega con azul y 1 con naranja. */
    private function state(Duel $duel, int $seat): array
    {
        $state = $duel->state;
        $result = null;
        if ($duel->status === 'finished') {
            [$animation, $text] = $this->table->outcome($duel);
            $result = ['streak' => $animation === 'hijo', 'html' => TelegramFormat::html($text), 'share' => $this->table->shareUrl($text)];
        }

        return [
            'v' => $duel->version,
            'status' => $duel->status,
            'me' => $seat,
            'turn' => $state['turn'],
            'marks' => $state['marks'],
            'fading' => Tateti::fading($state),
            'winner' => $state['winner'],
            'line' => $state['line'] ?? [],
            'names' => [$duel->name(0), $duel->name(1)],
            'wins' => [$duel->wins(0), $duel->wins(1)],
            'result' => $result,
        ];
    }

    /** El nombre que ve el rival: las mismas reglas que un alias, pero se puede repetir. */
    private function name(Request $request): string
    {
        $name = Str::squish((string) $request->string('name'));
        if ($error = $this->aliases->formatError($name)) {
            throw ValidationException::withMessages(['name' => $this->texts->get($error)]);
        }

        return $name;
    }

    private function browser(Request $request): ?string
    {
        $browser = $request->cookie(self::COOKIE);

        return is_string($browser) && strlen($browser) === 40 ? $browser : null;
    }

    private function cookie(string $browser): Cookie
    {
        return cookie(self::COOKIE, $browser, 60 * 24 * 365);
    }
}
