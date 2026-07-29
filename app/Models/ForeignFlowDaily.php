<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForeignFlowDaily extends Model
{
    protected $table = 'foreign_flow_daily';

    protected $fillable = [
        'date',
        'kode',
        'foreign_buy',
        'foreign_sell',
        'source',
    ];

    protected $casts = [
        'date'         => 'date',
        'foreign_buy'  => 'float',
        'foreign_sell' => 'float',
        'foreign_net'  => 'float',
    ];
}
