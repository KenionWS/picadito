<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduleWeekly extends Model
{
    protected $table = 'schedule_weekly';

    protected $primaryKey = 'weekday';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
