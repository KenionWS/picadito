<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partida de Foto flash: watching (mirando la foto) → answering → finished. */
class PhotoPlay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'shown_at' => 'datetime', 'finished_at' => 'datetime'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(PhotoGame::class, 'photo_game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
