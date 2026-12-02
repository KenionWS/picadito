<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameType extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['config' => 'array', 'is_active' => 'boolean'];
}
