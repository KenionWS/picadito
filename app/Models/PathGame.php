<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** El tablero de El caminito de un día. */
class PathGame extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['game_day' => 'date', 'numbers' => 'array'];

    public function plays(): HasMany
    {
        return $this->hasMany(PathPlay::class);
    }
}
