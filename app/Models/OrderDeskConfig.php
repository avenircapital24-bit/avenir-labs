<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDeskConfig extends Model
{
    protected $fillable = ['pf', 'modal', 'buy_fee', 'sell_fee', 'cap', 'seed'];

    protected $casts = [
        'modal' => 'float',
        'buy_fee' => 'float',
        'sell_fee' => 'float',
        'cap' => 'float',
        'seed' => 'array',
    ];
}

