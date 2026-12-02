<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSession extends Model
{
    const CREATED_AT = null;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['context' => 'array'];

    protected $attributes = ['state' => 'idle'];

    public function set(string $state, ?array $context = null): void
    {
        $this->state = $state;
        $this->context = $context;
        $this->save();
    }
}
