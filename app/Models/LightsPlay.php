<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de Apagá las luces. */
class LightsPlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(LightsGame::class, 'lights_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
