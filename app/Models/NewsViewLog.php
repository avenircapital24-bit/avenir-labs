<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsViewLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'news_id',
        'user_id',
        'ip_address',
        'created_at',
    ];

    public function news()
    {
        return $this->belongsTo(News::class);
    }
}
