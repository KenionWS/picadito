<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de Tubos de colores. */
class TubesPlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['tubes' => 'array', 'history' => 'array', 'finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(TubesGame::class, 'tubes_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
