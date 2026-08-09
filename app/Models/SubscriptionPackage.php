<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionPackage extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'price', 'period_text', 'per_month_text', 'save_text',
        'duration_days', 'badge', 'special_bg', 'image_path',
        'discount_percent', 'discount_end_at', 'is_active'
    ];

    protected $casts = [
        'special_bg' => 'boolean',
        'is_active' => 'boolean',
        'discount_end_at' => 'datetime',
    ];

    protected $appends = [
        'active_price',
        'has_active_discount',
        'computed_per_month_text',
        'computed_save_text',
    ];

    /**
     * Get the active discounted price if applicable.
     */
    public function getActivePriceAttribute()
    {
        if ($this->discount_percent > 0 && $this->discount_end_at && $this->discount_end_at->isFuture()) {
            return (int) round($this->price * (1 - ($this->discount_percent / 100)));
        }
        return $this->price;
    }

    /**
     * Check if the package has an active discount.
     */
    public function getHasActiveDiscountAttribute()
    {
        return $this->discount_percent > 0 && $this->discount_end_at && $this->discount_end_at->isFuture();
    }

    /**
     * Get dynamic per_month_text based on active_price.
     */
    public function getComputedPerMonthTextAttribute()
    {
        $activePrice = $this->active_price;

        // Untuk paket tahunan / multi-bulan (> 31 hari)
        if ($this->duration_days > 31) {
            $months = (int) round($this->duration_days / 30.4167);
            if ($months <= 0) $months = 12;
            $monthlyCost = (int) round($activePrice / $months);
            return '≈ Rp ' . number_format($monthlyCost, 0, ',', '.') . ' / bulan';
        }

        // Untuk paket bulanan (<= 31 hari), harga per bulan sudah menjadi harga utama,
        // jadi per_month_text tidak perlu mengulang angka ganda/lama.
        return null;
    }

    /**
     * Get dynamic save_text if applicable.
     */
    public function getComputedSaveTextAttribute()
    {
        if (!empty($this->save_text)) {
            return $this->save_text;
        }

        return null;
    }
}

