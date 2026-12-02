<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyChallenge extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'game_day' => 'date',
        'snapshot' => 'array',
        'published_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function gameType(): BelongsTo
    {
        return $this->belongsTo(GameType::class);
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }
}
