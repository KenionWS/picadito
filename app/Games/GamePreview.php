<?php

namespace App\Games;

use App\Bot\BotReply;
use App\Bot\BotUi;
use App\Models\ContentItem;
use App\Models\User;
use App\Support\BotTexts;
use App\Support\TextNormalizer;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Partida de prueba del simulador con cualquier contenido, esté publicado o no. Usa los mismos módulos y textos que
 * el juego real, pero el estado vive en cache: no crea desafíos ni partidas y no toca calendario, contenido ni rachas.
 */
class GamePreview
{
    private const HOURS = 24;

    public function __construct(
        private GameRegistry $registry,
        private ChallengePublisher $publisher,
        private GameEngine $engine,
        private BotTexts $texts,
        private BotUi $ui,
    ) {}

    /** @throws RuntimeException si el contenido no se puede jugar (por ejemplo, un borrador incompleto) */
    public function start(User $user, ContentItem $content): BotReply
    {
        $game = $content->gameType;
        if (! $this->registry->has($game->code)) {
            throw new RuntimeException('Ese juego todavía no se puede jugar.');
        }
        $module = $this->registry->get($game->code);
        $errors = $module->validateContent($content->payload ?? [])->errors;
        if ($errors) {
            throw new RuntimeException('Al contenido le falta algo para poder jugarlo: '.reset($errors));
        }

        $snapshot = $this->publisher->snapshot($game, $content);
        $state = $module->initialState($snapshot);
        $this->put($user, ['content_id' => $content->id, 'snapshot' => $snapshot, 'state' => $state]);

        return new BotReply($module->intro($snapshot, $state), 'preview_start');
    }

    /** @return BotReply|null null si no hay partida de prueba (o se salió con MENU): contesta el bot de siempre */
    public function handle(User $user, string $input): ?BotReply
    {
        $preview = $this->current($user);
        if (! $preview) {
            return null;
        }

        $command = TextNormalizer::normalize($input);
        if ($command === 'menu') {
            $this->stop($user);

            return null;
        }

        $snapshot = $preview['snapshot'];
        if ($command === 'reglas') {
            return BotReply::text($this->engine->rulesText($snapshot), 'preview_rules');
        }

        $module = $this->registry->get($snapshot['_meta']['game']);
        $result = $module->handleInput($snapshot, $preview['state'], $input);

        if (! $result->finished) {
            $this->put($user, ['state' => $result->state] + $preview);

            return new BotReply($result->messages, $result->valid ? 'preview_move' : 'preview_invalid');
        }

        $this->stop($user);
        $score = $module->score($snapshot, $result->state, $result->outcome);
        $share = $module->shareText($snapshot, $result->state, 0, $score)
            ."\n".$this->texts->get('share_link', ['link' => $this->ui->shareLink($user)]);

        return new BotReply(
            $this->engine->finishedMessages($user, $module, $result, $score, $share, ['position' => 1, 'players' => 1], collect(), max(1, (int) $user->current_streak)),
            'preview_finished',
        );
    }

    /** @return array{content_id:int,snapshot:array,state:array}|null */
    public function current(User $user): ?array
    {
        return Cache::get($this->key($user));
    }

    public function stop(User $user): void
    {
        Cache::forget($this->key($user));
    }

    private function put(User $user, array $preview): void
    {
        Cache::put($this->key($user), $preview, now()->addHours(self::HOURS));
    }

    private function key(User $user): string
    {
        return 'bocho:sim-preview:'.$user->id;
    }
}
