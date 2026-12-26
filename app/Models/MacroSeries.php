<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MacroSeries extends Model
{
    protected $table = 'macro_series';

    protected $fillable = [
        'series_key',
        'label',
        'region',
        'frequency',
        'unit',
        'period_label',
        'as_of_date',
        'value',
        'previous_value',
        'source',
        'status',
        'is_optional',
        'notes',
        'updated_by',
    ];

    protected $casts = [
        'as_of_date' => 'date:Y-m-d',
        'value' => 'float',
        'previous_value' => 'float',
        'is_optional' => 'boolean',
    ];
}
