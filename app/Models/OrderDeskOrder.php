<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDeskOrder extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'pf', 'side', 's', 'type', 'px', 'lot', 'sl', 'tp',
        'date', 'signal', 'src', 'note', 'status',
        'fill_px', 'fill_lot', 'fill_date', 'created_iso',
    ];

    protected $casts = [
        'px' => 'float',
        'lot' => 'integer',
        'sl' => 'float',
        'tp' => 'float',
        'fill_px' => 'float',
        'fill_lot' => 'integer',
        'picks_evidence' => 'array',
    ];
}

