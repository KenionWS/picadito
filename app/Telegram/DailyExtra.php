<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\CommonGame;
use App\Models\LiarGame;
use App\Models\LightsGame;
use App\Models\MinesGame;
use App\Models\PathGame;
use App\Models\PhotoGame;
use App\Models\TubesGame;
use App\Models\User;
use App\Models\ZoomGame;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Qué juego extra hay cada día en Telegram. Manda lo elegido en el calendario para esa fecha (extra_schedule), después la
 * semana tipo (setting extra_weekly) y, si no hay nada elegido, van por turnos: sale el que hace más que no sale. Los que
 * se cargan en el admin (LOADED) se saltean si no queda ninguno en la fila; los otros se arman solos. Queda fijado la
 * primera vez que alguien lo pide o se le ofrece.
 *
 * Para sumar un juego: agregarlo en GAMES, NAMES y COMMANDS, sus textos (btn_, extra_tagline., _notice y _none), crear su
 * tablero en today() y atenderlo en BotKernel.
 */
class DailyExtra
{
    /** @var array<string,class-string> modelo con game_day y plays() */
    public const GAMES = [
        'photo' => PhotoGame::class, 'mines' => MinesGame::class, 'lights' => LightsGame::class, 'tubes' => TubesGame::class,
        'common' => CommonGame::class, 'liar' => LiarGame::class, 'zoom' => ZoomGame::class,
        'path' => PathGame::class,
    ];

    /** Se cargan en el admin y esperan en la fila, sin game_day. */
    public const LOADED = ['photo', 'common', 'zoom'];

    /** Para el admin. */
    public const NAMES = [
        'photo' => '📸 Foto flash', 'mines' => '💣 Buscaminas', 'lights' => '💡 Apagá las luces', 'tubes' => '🧪 Tubos de colores',
        'common' => '🔗 Palabra en común', 'liar' => '🤥 ¿Quién miente?', 'zoom' => '🔍 Foto de cerca',
        'path' => '👣 El caminito',
    ];

    private const COMMANDS = [
        'photo' => 'FOTO', 'mines' => 'BUSCAMINAS', 'lights' => 'LUCES', 'tubes' => 'TUBOS',
        'common' => 'COMUN', 'liar' => 'MIENTE', 'zoom' => 'ZOOM',
        'path' => 'CAMINITO',
    ];

    public function __construct(private BotTexts $texts, private GameClock $clock, private Settings $settings) {}

    /** El de hoy. Si todavía no hay, lo fija. */
    public function today(): Model
    {
        if ($game = $this->fixed()) {
            return $game;
        }

        $day = $this->clock->gameDay();
        $plan = $this->upcoming(1)[0];
        try {
            switch ($plan['code']) {
                case 'photo':
                case 'common':
                case 'zoom':
                    $plan['item']->update(['game_day' => $day]);
                    break;
                case 'liar':
                    LiarGame::create(['game_day' => $day, 'payload' => ['cases' => LiarCases::generate()]]);
                    break;
                case 'mines':
                    $board = MinesBoard::generate();
                    MinesGame::create(['game_day' => $day, 'mines' => $board->mines, 'start' => $board->start]);
                    break;
                case 'lights':
                    [$start, $min] = LightsBoard::generate();
                    LightsGame::create(['game_day' => $day, 'start' => $start, 'min_taps' => $min]);
                    break;
                case 'path':
                    PathGame::create(['game_day' => $day, 'numbers' => PathBoard::generate()]);
                    break;
                case 'tubes':
                    [$start, $min] = TubesBoard::generate();
                    TubesGame::create(['game_day' => $day, 'start' => $start, 'min_moves' => $min]);
                    break;
            }
        } catch (UniqueConstraintViolationException) {
            // otro pedido en paralelo ya lo fijó
        }

        return $this->fixed();
    }

    /** El de hoy si ya se fijó, o null. */
    public function fixed(): ?Model
    {
        foreach (self::GAMES as $model) {
            if ($game = $model::whereDate('game_day', $this->clock->gameDay())->first()) {
                return $game;
            }
        }

        return null;
    }

    /** El de hoy, o el que saldría. Solo mira: no fija nada. */
    public function code(): string
    {
        return $this->upcoming(1)[0]['code'];
    }

    /**
     * Qué toca hoy y los días que siguen, si entra alguien todos los días (los turnos dependen de lo que ya salió).
     * source: fixed (ya salió), assigned (elegido para esa fecha), weekly (semana tipo) o auto (por turnos).
     * item es la foto o el acertijo cargado que sale ese día.
     *
     * @return list<array{day:string,code:string,source:string,item:?Model,pinned:bool,problem:?string}>
     */
    public function upcoming(int $days): array
    {
        $today = $this->clock->gameDay();
        $pins = DB::table('extra_schedule')->where('game_day', '>=', $today)->get()->keyBy('game_day');
        $weekly = (array) $this->settings->get('extra_weekly', []);
        $queue = $free = [];
        foreach (self::LOADED as $code) {
            $queue[$code] = self::GAMES[$code]::whereNull('game_day')->orderBy('id')->get()->keyBy('id');
            $free[$code] = $queue[$code]->except($pins->where('game', $code)->pluck('item_id')->filter()->all()); // lo elegido para una fecha no sale antes
        }
        $last = array_map(fn ($model) => (string) $model::whereDate('game_day', '<', $today)->max('game_day'), self::GAMES);

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = CarbonImmutable::parse($today)->addDays($i);
            $pin = $pins[$date->toDateString()] ?? null;
            $row = ['day' => $date->toDateString(), 'code' => null, 'source' => 'auto', 'item' => null, 'pinned' => $pin !== null, 'problem' => null];

            if ($i === 0 && ($game = $this->fixed())) {
                $row['code'] = array_search($game::class, self::GAMES, true);
                $row['source'] = 'fixed';
                $row['item'] = isset($queue[$row['code']]) ? $game : null;
            } else {
                $own = $pin ? ($queue[$pin->game] ?? collect())->get($pin->item_id ?? 0) : null;
                $chosen = ['assigned' => $pin?->game, 'weekly' => $weekly[$date->isoWeekday()] ?? null];
                foreach ($chosen as $source => $code) {
                    if ($row['code'] !== null || ! isset(self::GAMES[$code ?? ''])) {
                        continue;
                    }
                    if (isset($free[$code]) && ! ($source === 'assigned' && $own) && $free[$code]->isEmpty()) {
                        $row['problem'] = 'Tocaba '.self::NAMES[$code].' y no hay ninguno en la fila.';

                        continue;
                    }
                    $row['code'] = $code;
                    $row['source'] = $source;
                }
                $row['code'] ??= $this->turn($last, $free);
                if (isset($free[$row['code']])) {
                    $row['item'] = $row['source'] === 'assigned' && $own ? $own : $free[$row['code']]->shift();
                }
            }

            $last[$row['code']] = $row['day'];
            $out[] = $row;
        }

        return $out;
    }

    /** Saca el de hoy para poder poner otro. Si ya lo empezó alguien, no lo toca y devuelve false. */
    public function clearToday(): bool
    {
        return DB::transaction(function () {
            foreach (self::GAMES as $code => $model) {
                $game = $model::whereDate('game_day', $this->clock->gameDay())->lockForUpdate()->first();
                if ($game?->plays()->exists()) {
                    return false;
                }
                in_array($code, self::LOADED, true) ? $game?->update(['game_day' => null]) : $game?->delete(); // lo cargado vuelve a la fila
            }

            return true;
        });
    }

    /** Botón para jugarlo: solo a quien está en Telegram y todavía no lo terminó. */
    public function button(User $user): array
    {
        if ($user->channel() !== 'telegram') {
            return [];
        }
        $game = $this->today();

        return $game->plays()->where('user_id', $user->id)->whereNotNull('finished_at')->exists() ? [] : $this->playButton();
    }

    public function playButton(): array
    {
        $code = $this->code();

        return [self::COMMANDS[$code] => $this->texts->get('btn_'.$code)];
    }

    /** "¿Otro juego? Hoy en Telegram: 💣 Buscaminas. Encontrá las minas...". */
    public function invite(): string
    {
        $code = $this->code();

        return $this->texts->get('extra_invite', [
            'game' => $this->texts->get('btn_'.$code), 'tagline' => $this->texts->get('extra_tagline.'.$code),
        ]);
    }

    /** Pidió un juego que hoy no toca: se le ofrece el que sí. */
    public function notToday(User $user, string $code): BotReply
    {
        $button = $this->button($user);
        $text = $this->texts->get($code.'_none');

        return new BotReply([$button ? OutboundMessage::buttons($text, $button) : OutboundMessage::text($text)], $code.'_none');
    }

    /**
     * El que hace más que no sale; si empatan, por el orden de GAMES.
     *
     * @param  array<string,string>  $last  código => último día
     * @param  array<string,Collection>  $free  código => los que quedan en la fila
     */
    private function turn(array $last, array $free): string
    {
        $last = array_filter($last, fn ($code) => ! isset($free[$code]) || $free[$code]->isNotEmpty(), ARRAY_FILTER_USE_KEY);

        return array_search(min($last), $last, true);
    }
}
