<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ranking de la semana mandado a un usuario. week_start es el lunes. */
class WeeklyNotice extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['week_start' => 'date'];
}
