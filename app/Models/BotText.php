<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotText extends Model
{
    const CREATED_AT = null;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];
}
