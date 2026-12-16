<?php

namespace App\Models;

/** Palabra en común: payload rounds: {words, answer, aliases, explanation}. */
class CommonGame extends PuzzleGame
{
    public const KIND = 'common';
}
