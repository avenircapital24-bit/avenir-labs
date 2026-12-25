<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArticleViewLog extends Model
{
    public $timestamps = false;

    /** Tanda kalau pembacanya datang lewat link yang dibagikan mitra penulisnya */
    protected static function booted(): void
    {
        static::creating(fn ($log) => $log->lewat_link = \App\Services\Honor\HonorMitra::lewatLink('a', (int) $log->article_id));
    }
    
    protected $fillable = [
        'article_id',
        'user_id',
        'ip_address',
        'created_at'
    ];

    public function article()
    {
        return $this->belongsTo(Article::class);
    }
}
