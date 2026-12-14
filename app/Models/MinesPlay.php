<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de Buscaminas. */
class MinesPlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['opened' => 'array', 'flags' => 'array', 'flag_mode' => 'boolean', 'finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(MinesGame::class, 'mines_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
