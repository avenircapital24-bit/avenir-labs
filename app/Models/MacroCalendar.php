<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MacroCalendar extends Model
{
    protected $table = 'macro_calendar';

    protected $fillable = [
        'region',
        'event_date',
        'time_wib',
        'event_name',
        'period_label',
        'impact',
        'actual',
        'forecast',
        'previous',
        'source',
        'updated_by',
    ];

    protected $casts = [
        'event_date' => 'date:Y-m-d',
    ];
}
