<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BrokerSummary extends Model
{
    use HasFactory;

    protected $table = 'broker_summaries';

    protected $fillable = [
        'kode',
        'date',
        'broker_code',
        'market',
        'buy_value',
        'buy_lot',
        'buy_freq',
        'buy_avg',
        'sell_value',
        'sell_lot',
        'sell_freq',
        'sell_avg',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'buy_value' => 'float',
        'buy_lot' => 'float',
        'buy_freq' => 'integer',
        'buy_avg' => 'float',
        'sell_value' => 'float',
        'sell_lot' => 'float',
        'sell_freq' => 'integer',
        'sell_avg' => 'float',
    ];
}
