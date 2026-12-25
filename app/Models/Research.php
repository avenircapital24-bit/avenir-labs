<?php

namespace App\Models;

use App\Traits\HasSeoMeta;
use App\Traits\MencatatPernahTayang;
use App\Traits\TerkunciSetelahDinilai;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Research extends Model
{
    use HasSeoMeta, MencatatPernahTayang, TerkunciSetelahDinilai;

    protected $guarded = [];

    protected $hidden = ['pdf_path'];
    protected $appends = ['has_pdf'];

    public function getHasPdfAttribute(): bool
    {
        return filled($this->attributes['pdf_path'] ?? null);
    }

    protected $casts = [
        'is_premium' => 'boolean',
    ];

    /** Riset yang boleh dilihat umum. Draft, menunggu persetujuan, ditolak, dan terjadwal tidak termasuk. */
    public function scopeTayang(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), 'published');
    }

    /** Yang belum tayang cuma bisa dibuka admin, tim internal, dan penulisnya sendiri */
    public function bolehDibukaOleh(?User $user): bool
    {
        return $this->status === 'published' || ($user && ($user->hasAnyRole(['admin', 'tim_internal']) || $user->id === $this->author_id));
    }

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
