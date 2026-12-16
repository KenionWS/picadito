<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** El tablero de Tubos de colores de un día. */
class TubesGame extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['game_day' => 'date', 'start' => 'array'];

    public function plays(): HasMany
    {
        return $this->hasMany(TubesPlay::class);
    }
}
