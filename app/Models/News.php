<?php

namespace App\Models;

use App\Traits\HasSeoMeta;
use App\Traits\MencatatPernahTayang;
use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    use HasSeoMeta, MencatatPernahTayang;

    protected $guarded = [];

    protected $casts = [
        'published_at' => 'datetime',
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

    public function comments()
    {
        return $this->morphMany(AppComment::class, 'commentable');
    }

    public function likes()
    {
        return $this->morphMany(AppLike::class, 'likeable');
    }

    public function shares()
    {
        return $this->morphMany(AppShare::class, 'shareable');
    }

    public function views()
    {
        return $this->hasMany(NewsViewLog::class);
    }

    public function bookmarks()
    {
        return $this->hasMany(NewsBookmark::class);
    }
}
