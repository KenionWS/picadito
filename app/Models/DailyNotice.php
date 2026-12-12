<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aviso de "salió el juego de hoy" mandado a un usuario. */
class DailyNotice extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['game_day' => 'date'];
}
