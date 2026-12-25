<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResearchViewLog extends Model
{
    public $timestamps = false;

    /** Tanda kalau pembacanya datang lewat link yang dibagikan mitra penulisnya */
    protected static function booted(): void
    {
        static::creating(function ($log) {
            if (! $log->user_id && \App\Services\Honor\HonorMitra::mesin(request()->userAgent())) {
                $log->mesin = true;
            }
            if (\App\Services\Honor\HonorMitra::lewatLink('r', (int) $log->research_id)) {
                $log->lewat_link = true;
            }
        });
    }

    protected $fillable = [
        'research_id',
        'user_id',
        'ip_address',
        'created_at',
    ];

    public function research(): BelongsTo
    {
        return $this->belongsTo(Research::class);
    }
}
