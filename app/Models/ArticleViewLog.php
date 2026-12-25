<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArticleViewLog extends Model
{
    public $timestamps = false;

    /** Tanda kalau pembacanya datang lewat link yang dibagikan mitra penulisnya */
    protected static function booted(): void
    {
        static::creating(function ($log) {
            // Tanpa ini jamnya memakai jam server database (UTC), tujuh jam lebih awal dari jam tayang tulisannya
            $log->created_at ??= now();
            if (! $log->user_id && \App\Services\Honor\HonorMitra::mesin(request()->userAgent())) {
                $log->mesin = true;
            }
            if (\App\Services\Honor\HonorMitra::lewatLink('a', (int) $log->article_id)) {
                $log->lewat_link = true;
            }
        });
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
