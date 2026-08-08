<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SubscriptionPackageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \Illuminate\Support\Facades\DB::table('subscription_packages')->truncate();

        \App\Models\SubscriptionPackage::create([
            'id' => 'pro_bulan',
            'name' => 'Avenir Pro (Bulanan)',
            'price' => 99000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 99.000 / bulan',
            'save_text' => 'Akses Research Desk, Artikel, & Market News',
            'duration_days' => 30,
            'badge' => 'Pro',
            'special_bg' => false,
            'image_path' => '/images/subscription/plan-bulanan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'pro_tahun',
            'name' => 'Avenir Pro (Tahunan)',
            'price' => 999000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 83.250 / bulan',
            'save_text' => 'Hemat Rp 189.000 vs bulanan',
            'duration_days' => 365,
            'badge' => 'Pro - Hemat',
            'special_bg' => false,
            'image_path' => '/images/subscription/plan-12bulan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'plat_bulan',
            'name' => 'Avenir Platinum (Bulanan)',
            'price' => 199000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 199.000 / bulan',
            'save_text' => 'Akses Desk Brief, Ownership, & Terminal',
            'duration_days' => 30,
            'badge' => 'Platinum',
            'special_bg' => false,
            'image_path' => '/images/subscription/plan-3bulan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'plat_tahun',
            'name' => 'Avenir Platinum (Tahunan)',
            'price' => 1899000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 158.250 / bulan',
            'save_text' => 'Hemat Rp 489.000 vs bulanan',
            'duration_days' => 365,
            'badge' => 'Platinum - Best Value',
            'special_bg' => false,
            'image_path' => '/images/subscription/plan-6bulan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'bundle_bulan',
            'name' => 'Avenir Pro + Platinum (Bulanan)',
            'price' => 249000,
            'period_text' => '/ bulan',
            'per_month_text' => 'Rp 249.000 / bulan',
            'save_text' => 'Akses Penuh Seluruh Fitur Avenir',
            'duration_days' => 30,
            'badge' => 'All-in-One',
            'special_bg' => false,
            'image_path' => '/images/subscription/plan-bulanan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);

        \App\Models\SubscriptionPackage::create([
            'id' => 'bundle_tahun',
            'name' => 'Avenir Pro + Platinum (Tahunan)',
            'price' => 2299000,
            'period_text' => '/ tahun',
            'per_month_text' => '≈ Rp 191.583 / bulan',
            'save_text' => 'Hemat Rp 689.000 vs bulanan',
            'duration_days' => 365,
            'badge' => 'Paling Populer',
            'special_bg' => true,
            'image_path' => '/images/subscription/plan-12bulan.png',
            'discount_percent' => 0,
            'discount_end_at' => null,
            'is_active' => true,
        ]);
    }
}
