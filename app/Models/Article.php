<?php

namespace App\Models;

use App\Events\ArticlePublished;
use App\Traits\HasSeoMeta;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasSeoMeta;

    public const CATEGORIES = [
        'Analisis Saham',
        'Makro & Ekonomi',
        'Sektor & Industri',
        'Edukasi',
        'Strategi Investasi',
        'Aksi Korporasi',
        'Market Insight',
    ];

    protected $guarded = [];

    protected $casts = [
        'published_at' => 'datetime',
        'is_paid' => 'boolean',
    ];

    protected $dispatchesEvents = [
        // We can use model events or explicit dispatch when status changes to 'published'
    ];

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tickers()
    {
        return $this->belongsToMany(Ticker::class);
    }

    // Helper method to publish and dispatch event
    public function publish()
    {
        $this->update(['status' => 'published', 'published_at' => now()]);
        ArticlePublished::dispatch($this);
    }

    public function views()
    {
        return $this->hasMany(ArticleViewLog::class);
    }

    public function likes()
    {
        return $this->morphMany(AppLike::class, 'likeable');
    }

    public function comments()
    {
        return $this->morphMany(AppComment::class, 'commentable');
    }

    public function shares()
    {
        return $this->morphMany(AppShare::class, 'shareable');
    }

    public function bookmarks()
    {
        return $this->hasMany(ArticleBookmark::class);
    }
}
