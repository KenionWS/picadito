<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de un acertijo de Telegram. El state lo define cada juego (App\Telegram\PuzzleFlow). */
class PuzzlePlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['state' => 'array', 'finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(PuzzleGame::class, 'puzzle_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
