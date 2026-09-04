<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SubscriptionPackageSeeder extends Seeder
{
    /**
     * Run the database seeds.\n     */
    public function run(): void
    {
        \Illuminate\Support\Facades\DB::table('subscription_packages')->truncate();

        \App\Models\SubscriptionPackage::create([
            'id' => 'pro_bulan',
            'name' => 'Avenir Pro (Bulanan)',
            'price' => 99000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 59.400 / bulan',
            'save_text' => 'Akses Research Desk, Artikel, & Market News',
            'duration_days' => 30,
            'badge' => 'Pro',
            'special_bg' => false,
            'image_path' => null,
            'discount_percent' => 40,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'pro_tahun',
            'name' => 'Avenir Pro (Tahunan)',
            'price' => 999000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 49.950 / bulan',
            'save_text' => 'Hemat 40% untuk langganan 1 tahun',
            'duration_days' => 365,
            'badge' => 'Pro - Hemat',
            'special_bg' => false,
            'image_path' => null,
            'discount_percent' => 40,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'plat_bulan',
            'name' => 'Avenir Platinum (Bulanan)',
            'price' => 149000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 89.400 / bulan',
            'save_text' => 'Akses Desk Brief, Ownership, & Terminal',
            'duration_days' => 30,
            'badge' => 'Platinum',
            'special_bg' => false,
            'image_path' => null,
            'discount_percent' => 40,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'plat_tahun',
            'name' => 'Avenir Platinum (Tahunan)',
            'price' => 1422000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 71.100 / bulan',
            'save_text' => 'Hemat 40% untuk langganan 1 tahun',
            'duration_days' => 365,
            'badge' => 'Platinum - Best Value',
            'special_bg' => false,
            'image_path' => null,
            'discount_percent' => 40,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'bundle_bulan',
            'name' => 'Avenir Pro + Platinum (Bulanan)',
            'price' => 249000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 124.500 / bulan',
            'save_text' => 'Akses Penuh Seluruh Fitur Avenir',
            'duration_days' => 30,
            'badge' => 'All-in-One',
            'special_bg' => false,
            'image_path' => null,
            'discount_percent' => 50,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'bundle_tahun',
            'name' => 'Avenir Pro + Platinum (Tahunan)',
            'price' => 2229000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 92.875 / bulan',
            'save_text' => 'Hemat 50% untuk akses penuh seluruh fitur',
            'duration_days' => 365,
            'badge' => 'Paling Populer',
            'special_bg' => true,
            'image_path' => null,
            'discount_percent' => 50,
            'discount_end_at' => now()->addYears(5),
            'is_active' => true,
        ]);
    }
}
