<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Play extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'state' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(DailyChallenge::class, 'daily_challenge_id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(PlayMove::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['won', 'lost'], true);
    }
}
