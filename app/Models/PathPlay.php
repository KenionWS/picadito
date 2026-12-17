<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de El caminito. */
class PathPlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['path' => 'array', 'finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(PathGame::class, 'path_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
