<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alguien entró a jugar por el link del desafío de otro. Se resuelve cuando termina su partida. */
class RivalMatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['resolved_at' => 'datetime'];

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(DailyChallenge::class, 'daily_challenge_id');
    }

    public function challenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'challenger_id');
    }

    public function rival(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rival_id');
    }

    /** Quién ganó, o null si empataron. */
    public function winnerId(): ?int
    {
        return match ($this->challenger_score <=> $this->rival_score) {
            1 => $this->challenger_id,
            -1 => $this->rival_id,
            default => null,
        };
    }
}
