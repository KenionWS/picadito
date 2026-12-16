<?php

namespace App\Telegram;

use App\Bot\BotReply;
use App\Bot\OutboundMessage;
use App\Models\LightsGame;
use App\Models\MinesGame;
use App\Models\PhotoGame;
use App\Models\TubesGame;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\GameClock;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Qué juego extra hay cada día en Telegram. Manda lo elegido en el calendario para esa fecha (extra_schedule), después la
 * semana tipo (setting extra_weekly) y, si no hay nada elegido, van por turnos: sale el que hace más que no sale. Foto flash se saltea
 * si no hay fotos en la fila; los otros se arman solos. Queda fijado la primera vez que alguien lo pide o se le ofrece.
 *
 * Para sumar un juego: agregarlo en GAMES, NAMES y COMMANDS, sus textos (btn_, extra_tagline., _notice y _none), crear su
 * tablero en today() y atenderlo en BotKernel.
 */
class DailyExtra
{
    /** @var array<string,class-string> modelo con game_day y plays() */
    public const GAMES = ['photo' => PhotoGame::class, 'mines' => MinesGame::class, 'lights' => LightsGame::class, 'tubes' => TubesGame::class];

    /** Para el admin. */
    public const NAMES = ['photo' => '📸 Foto flash', 'mines' => '💣 Buscaminas', 'lights' => '💡 Apagá las luces', 'tubes' => '🧪 Tubos de colores'];

    private const COMMANDS = ['photo' => 'FOTO', 'mines' => 'BUSCAMINAS', 'lights' => 'LUCES', 'tubes' => 'TUBOS'];

    public function __construct(private BotTexts $texts, private GameClock $clock, private Settings $settings) {}

    /** El de hoy. Si todavía no hay, lo fija. */
    public function today(): PhotoGame|MinesGame|LightsGame|TubesGame
    {
        if ($game = $this->fixed()) {
            return $game;
        }

        $day = $this->clock->gameDay();
        $plan = $this->upcoming(1)[0];
        try {
            switch ($plan['code']) {
                case 'photo':
                    $plan['photo']->update(['game_day' => $day]);
                    break;
                case 'mines':
                    $board = MinesBoard::generate();
                    MinesGame::create(['game_day' => $day, 'mines' => $board->mines, 'start' => $board->start]);
                    break;
                case 'lights':
                    [$start, $min] = LightsBoard::generate();
                    LightsGame::create(['game_day' => $day, 'start' => $start, 'min_taps' => $min]);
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
    public function fixed(): PhotoGame|MinesGame|LightsGame|TubesGame|null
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
     *
     * @return list<array{day:string,code:string,source:string,photo:?PhotoGame,pinned:bool,problem:?string}>
     */
    public function upcoming(int $days): array
    {
        $today = $this->clock->gameDay();
        $pins = DB::table('extra_schedule')->where('game_day', '>=', $today)->get()->keyBy('game_day');
        $weekly = (array) $this->settings->get('extra_weekly', []);
        $queue = PhotoGame::whereNull('game_day')->orderBy('id')->get()->keyBy('id');
        $free = $queue->except($pins->pluck('photo_game_id')->filter()->all()); // las elegidas para una fecha no salen antes
        $last = array_map(fn ($model) => (string) $model::whereDate('game_day', '<', $today)->max('game_day'), self::GAMES);

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = CarbonImmutable::parse($today)->addDays($i);
            $pin = $pins[$date->toDateString()] ?? null;
            $row = ['day' => $date->toDateString(), 'code' => null, 'source' => 'auto', 'photo' => null, 'pinned' => $pin !== null, 'problem' => null];

            if ($i === 0 && ($game = $this->fixed())) {
                $row['code'] = array_search($game::class, self::GAMES, true);
                $row['source'] = 'fixed';
                $row['photo'] = $game instanceof PhotoGame ? $game : null;
            } else {
                $own = $queue[$pin?->photo_game_id ?? 0] ?? null;
                $chosen = ['assigned' => $pin?->game, 'weekly' => $weekly[$date->isoWeekday()] ?? null];
                foreach ($chosen as $source => $code) {
                    if ($row['code'] !== null || ! isset(self::GAMES[$code ?? ''])) {
                        continue;
                    }
                    if ($code === 'photo' && ! ($source === 'assigned' && $own) && $free->isEmpty()) {
                        $row['problem'] = 'Tocaba Foto flash y no hay fotos en la fila.';

                        continue;
                    }
                    $row['code'] = $code;
                    $row['source'] = $source;
                }
                $row['code'] ??= $this->turn($last, $free->isNotEmpty());
                if ($row['code'] === 'photo') {
                    $row['photo'] = $row['source'] === 'assigned' && $own ? $own : $free->shift();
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
            foreach (self::GAMES as $model) {
                $game = $model::whereDate('game_day', $this->clock->gameDay())->lockForUpdate()->first();
                if ($game?->plays()->exists()) {
                    return false;
                }
                $game instanceof PhotoGame ? $game->update(['game_day' => null]) : $game?->delete(); // la foto vuelve a la fila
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

    /** El que hace más que no sale; si empatan, por el orden de GAMES. @param  array<string,string>  $last  código => último día */
    private function turn(array $last, bool $hasPhotos): string
    {
        if (! $hasPhotos) {
            unset($last['photo']);
        }

        return array_search(min($last), $last, true);
    }
}
