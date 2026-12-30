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
     * Penutupan IHSG yang boleh dipakai: ada nilainya dan bukan isian otomatis. Dua sisa pengisi lama yang ditolak:
     * 'calculated_auto', dan baris 'ringkasan_saham' dengan perubahan persis 0, yaitu salinan penutupan sesi sebelumnya.
     * Pembaca IHSG di market_snapshots memakai ini, supaya semua halaman menampilkan sesi terakhir yang sama.
     */
    public function scopeIhsgResmi($query)
    {
        return $query->where('symbol_or_metric', 'IHSG')
            ->where('value', '>', 0)
            ->where(fn ($q) => $q->whereNull('source')
                ->orWhereNotIn('source', ['calculated_auto', 'ringkasan_saham'])
                ->orWhere(fn ($r) => $r->where('source', 'ringkasan_saham')->where('change_abs', '!=', 0)));
    }
}
