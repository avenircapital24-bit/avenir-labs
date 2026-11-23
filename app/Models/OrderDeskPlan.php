<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDeskPlan extends Model
{
    protected $fillable = ['plan_key', 'pf', 'date', 'items'];

    protected $casts = [
        'items' => 'array',
    ];
}

