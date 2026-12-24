<?php

namespace App\Http\Controllers;

use App\Admin\Sources;
use App\Bot\AliasValidator;
use App\Bot\BotUi;
use App\Duels\Duels;
use App\Duels\FourInLine;
use App\Duels\MineHunt;
use App\Duels\Reversi;
use App\Duels\SecretCode;
use App\Duels\Tateti;
use App\Models\Duel;
use App\Models\Source;
use App\Models\User;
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
 * Los duelos 1 vs 1 en la web (/tateti y /buscaminas), sin cuenta: cada uno pone su nombre y una cookie recuerda su lugar. La página pregunta cada
 * tanto si hubo cambios (el hosting no tiene websockets). El rival puede estar en Telegram: DuelTable le avisa.
 */
class DuelController extends Controller
{
    public const COOKIE = 'bocho_duelos';

    /** Cómo se cuenta cada juego en las páginas. */
    private const COPY = [
        Tateti::CODE => ['name' => Tateti::NAME, 'dare' => 'al tateti', 'rules' => 'Cada uno tiene 3 fichas. Al poner la cuarta, se borra la más vieja.'],
        MineHunt::CODE => ['name' => MineHunt::NAME, 'dare' => 'al buscaminas', 'rules' => 'Acá las minas se buscan: si encontrás una, seguís. Gana quien junta 6 de las 11.'],
        FourInLine::CODE => ['name' => FourInLine::NAME, 'dare' => 'al 4 en línea', 'rules' => 'Elegís una columna y tu ficha cae. Gana quien junta 4 seguidas, también en diagonal.'],
        SecretCode::CODE => ['name' => SecretCode::NAME, 'dare' => 'al Código secreto', 'rules' => 'Cada uno esconde un número de 4 cifras. Gana quien descubre primero el del otro.'],
        Reversi::CODE => ['name' => Reversi::NAME, 'dare' => 'al Reversi', 'rules' => 'Encerrá las fichas del otro entre dos tuyas y te las quedás. Gana quien termina con más.'],
    ];

    public function __construct(
        private Duels $duels,
        private DuelTable $table,
        private TelegramBot $telegram,
        private BotTexts $texts,
        private AliasValidator $aliases,
        private Sources $sources,
    ) {}

    /** Para elegir a qué se juega o, si ya usó el duelo de hoy, cómo seguirlo. */
    public function index(Request $request): View
    {
        $browser = $this->browser($request);
        $spent = $this->duels->spent($browser);

        return view('public.duels', [
            'spent' => $spent,
            'copy' => $spent ? self::COPY[$spent->game] : null,
            'rival' => $spent?->name(Duel::other($spent->seatOfBrowser($browser))),
            'open' => $spent && ($spent->status === 'playing' || ! $spent->isSeriesOver()),
            'dailyUrl' => $this->dailyUrl($this->sources->current($request)),
        ]);
    }

    public function create(Request $request, string $game): View|RedirectResponse
    {
        if ($this->duels->spent($this->browser($request))) {
            return redirect()->route('duels.index');
        }

        return view('public.duel-new', ['game' => $game, 'copy' => self::COPY[$game],
            'others' => array_diff_key(self::COPY, [$game => 1])]);
    }

    public function store(Request $request, string $game): RedirectResponse
    {
        if ($this->duels->spent($this->browser($request))) {
            return redirect()->route('duels.index');
        }
        $name = $this->name($request);
        $browser = $this->browser($request) ?? Str::random(40);
        $duel = $this->duels->create($browser, $name, $game, $this->sources->current($request));

        return redirect($duel->url())->withCookie($this->cookie($browser));
    }

    public function show(Request $request, string $game, string $code): View|RedirectResponse
    {
        $duel = $this->duels->find($code);
        if (! $duel) {
            return redirect()->route('duels.create', $game);
        }
        if ($duel->game !== $game) {
            return redirect($duel->url());
        }
        $seat = $duel->seatOfBrowser($this->browser($request));

        return view(match (true) {
            $seat !== null => 'public.duel',
            $duel->status === 'waiting' => 'public.duel-invited',
            default => 'public.duel-full',
        }, [
            'duel' => $duel,
            'copy' => self::COPY[$duel->game],
            'state' => $seat === null ? null : $this->state($duel, $seat),
            'inviteUrl' => BotUi::waShareUrl($this->table->text($duel->game, 'invite', ['name' => $duel->name(0), 'link' => $duel->url()])),
            'telegramUrl' => $this->telegram->enabled() ? $this->telegram->duelLink($duel, $seat) : null,
            'dailyUrl' => $this->dailyUrl($duel->source_id ? Source::find($duel->source_id) : null, $seat === 1 ? $duel->user(0) : null),
        ]);
    }

    public function join(Request $request, string $game, string $code): RedirectResponse
    {
        $duel = $this->duels->find($code) ?? abort(404);
        $name = $this->name($request);
        $browser = $this->browser($request) ?? Str::random(40);
        if ($joined = $this->duels->join($duel, $browser, $name)) {
            $this->tell($joined);
        }

        // Si alguien aceptó primero, la página lo dice.
        return redirect($duel->url())->withCookie($this->cookie($browser));
    }

    /** La página manda la versión que tiene: si no cambió nada, no hay nada que contestar. */
    public function poll(Request $request, string $game, string $code): JsonResponse|Response
    {
        [$duel, $seat] = $this->seated($request, $code);

        return $request->integer('v') === $duel->version ? response()->noContent() : response()->json($this->state($duel, $seat));
    }

    public function play(Request $request, string $game, string $code): JsonResponse
    {
        [$duel, $seat] = $this->seated($request, $code);
        $cell = $request->validate(['cell' => ['required', 'integer', 'between:0,'.($duel->rules()::CELLS - 1)]])['cell'];

        return $this->changed($duel, $seat, $this->duels->play($duel, $seat, (int) $cell));
    }

    public function rematch(Request $request, string $game, string $code): JsonResponse
    {
        [$duel, $seat] = $this->seated($request, $code);

        return $this->changed($duel, $seat, $this->duels->rematch($duel, $seat), fresh: true);
    }

    public function buzz(Request $request, string $game, string $code): JsonResponse
    {
        [$duel, $seat] = $this->seated($request, $code);
        $buzzed = $this->duels->buzz($duel, $seat);
        if ($buzzed && ($buzzed->p0_user_id || $buzzed->p1_user_id)) {
            defer(fn () => $this->table->buzzed($buzzed));
        }

        return response()->json($this->state($buzzed ?? $duel->refresh(), $seat));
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
            $more = match ($this->duels->canRematch($duel, $seat)) {
                'next' => "\n".$this->texts->get('duel_series_on'),
                'tomorrow' => ' '.$this->texts->get('duel_series_tomorrow'),
                default => '',
            };
            $result = ['streak' => $animation === 'hijo', 'html' => nl2br(TelegramFormat::html(preg_replace('/\n+/', "\n", $text.$more))), 'share' => $this->table->shareUrl($duel, $text)];
        }

        return [
            'v' => $duel->version,
            'status' => $duel->status,
            'me' => $seat,
            'turn' => $state['turn'],
            'winner' => $state['winner'],
            'names' => [$duel->name(0), $duel->name(1)],
            'wins' => array_slice($duel->series(), 0, 2),
            'over' => $duel->status === 'finished' && $duel->isSeriesOver(),
            'rematch' => $this->duels->canRematch($duel, $seat),
            'result' => $result,
            'buzz' => ($state['buzz'] ?? null) ? $state['buzz'] + ['wait' => $this->duels->buzzWait($duel), 'left' => Duels::BUZZ_MAX - $state['buzz']['n']] : null,
        ] + $duel->rules()::view($state, $seat);
    }

    /** El juego del día. Si vino por un duelo de alguien con cuenta, cuenta como su invitado. */
    private function dailyUrl(?Source $source, ?User $host = null): string
    {
        return match (true) {
            ! $this->telegram->enabled() => BotUi::waLink(),
            $host !== null => $this->telegram->referralLink($host),
            default => $this->telegram->playLink($source),
        };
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
