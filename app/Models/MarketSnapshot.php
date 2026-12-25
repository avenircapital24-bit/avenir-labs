<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketSnapshot extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'date' => 'date',
        'sparkline_json' => 'array',
        'last_sync' => 'datetime',
        'value' => 'decimal:4',
        'change_abs' => 'decimal:4',
        'change_pct' => 'decimal:4',
    ];

    /**
     * Penutupan IHSG yang boleh dipakai: ada nilainya dan bukan perkiraan rata-rata sektor
     * ('calculated_auto', sisa fallback lama). Dipakai semua pembaca IHSG Desk Brief.
     */
    public function scopeIhsgResmi($query)
    {
        return $query->where('symbol_or_metric', 'IHSG')
            ->where('value', '>', 0)
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'calculated_auto'));
    }
}
