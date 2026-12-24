<?php

namespace App\Models;

use App\Traits\HasSeoMeta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Research extends Model
{
    use HasSeoMeta;

    protected $guarded = [];

    protected $hidden = ['pdf_path'];
    protected $appends = ['has_pdf'];

    public function getHasPdfAttribute(): bool
    {
        return filled($this->attributes['pdf_path'] ?? null);
    }

    protected $casts = [
        'is_premium' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function emiten(): BelongsTo
    {
        return $this->belongsTo(Ticker::class, 'ticker', 'symbol');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function viewLogs(): HasMany
    {
        return $this->hasMany(ResearchViewLog::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(ResearchBookmark::class);
    }

    public function likes()
    {
        return $this->morphMany(AppLike::class, 'likeable');
    }

    public function polyComments()
    {
        return $this->morphMany(AppComment::class, 'commentable');
    }

    public function shares()
    {
        return $this->morphMany(AppShare::class, 'shareable');
    }
}
