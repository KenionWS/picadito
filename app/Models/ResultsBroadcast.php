<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResultsBroadcast extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'game_day' => 'date',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(ResultsDelivery::class, 'broadcast_id');
    }
}
