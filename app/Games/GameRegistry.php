<?php

namespace App\Games;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** Resuelve game_types.code => módulo, según config/games.php. */
class GameRegistry
{
    public function __construct(private Container $container) {}

    public function has(string $code): bool
    {
        return isset(config('games.modules')[$code]);
    }

    public function get(string $code): GameModule
    {
        $class = config('games.modules')[$code] ?? null;
        if ($class === null) {
            throw new InvalidArgumentException("No hay módulo registrado para el juego '$code'.");
        }

        return $this->container->make($class);
    }

    /** @return string[] */
    public function codes(): array
    {
        return array_keys(config('games.modules'));
    }
}
