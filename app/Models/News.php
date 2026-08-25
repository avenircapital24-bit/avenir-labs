<?php

namespace App\Models;

use App\Traits\HasSeoMeta;
use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    use HasSeoMeta;

    protected $guarded = [];

    protected $casts = [
        'published_at' => 'date',
        'is_paid' => 'boolean',
    ];

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function tickers()
    {
        return $this->belongsToMany(Ticker::class, 'news_ticker');
    }
}
