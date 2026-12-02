<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentItem extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array'];

    public function gameType(): BelongsTo
    {
        return $this->belongsTo(GameType::class);
    }
}
