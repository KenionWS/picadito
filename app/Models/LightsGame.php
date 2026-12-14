<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** El tablero de Apagá las luces de un día. */
class LightsGame extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['game_day' => 'date'];

    public function plays(): HasMany
    {
        return $this->hasMany(LightsPlay::class);
    }
}
