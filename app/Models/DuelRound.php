<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una partida terminada de un duelo. */
class DuelRound extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['finished_at' => 'datetime'];
}
