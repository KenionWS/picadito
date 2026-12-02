<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlayMove extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['result' => 'array'];
}
