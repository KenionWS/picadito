<?php

namespace App\Models;

use App\Telegram\MinesBoard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** El tablero de Buscaminas de un día. */
class MinesGame extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['mines' => 'array', 'game_day' => 'date'];

    public function plays(): HasMany
    {
        return $this->hasMany(MinesPlay::class);
    }

    public function board(): MinesBoard
    {
        return new MinesBoard($this->mines, $this->start);
    }
}
