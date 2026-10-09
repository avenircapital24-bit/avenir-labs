<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 1. Cronjob Berita RSS (AKTIF - Hanya Berita yang Menggunakan API Eksternal)
Schedule::command('news:fetch-rss')->everyFifteenMinutes();

// -----------------------------------------------------------------------------
// CATATAN PENTING & ATURAN PLATFORM:
// Penarikan data Laporan Keuangan & EOD Stock Prices dari API Luar (Sectors API & yfinance)
// sengaja DI-NONAKTIFKAN pada Cronjob Background.
// SELURUH Data Laporan Keuangan & Harga EOD MURNI (100%) diambil dari Database hasil Upload Excel di Panel Admin.
// -----------------------------------------------------------------------------
// Schedule::command('market:fetch')->everyMinute();
// Schedule::command('yfinance:sync-missing')->weekdays()->at('16:30')->timezone('Asia/Jakarta');
// Schedule::command('sectors:sync-financials')->dailyAt('20:00')->timezone('Asia/Jakarta');
// Schedule::command('sectors:fetch-ihsg')->everyFifteenMinutes()->between('17:00', '19:00')->timezone('Asia/Jakarta');
// Schedule::command('sectors:sync')->dailyAt('10:00')->timezone('UTC');

// Helper pengecekan hari bursa: hanya jalankan jika hari kerja & bukan tanggal merah bursa
$isTradingDay = function () {
    $today = now()->timezone('Asia/Jakarta')->toDateString();
    // Jika tidak ada data harga atau volume = 0 di tabel stock_prices hari ini, anggap libur bursa
    return \Illuminate\Support\Facades\DB::table('stock_prices')
        ->where('date', $today)
        ->where('volume', '>', 0)
        ->exists();
};

// 2. Import file EOD Ringkasan Saham dari storage jika ada (Senin-Jumat jam 16:45 WIB)
Schedule::command('eod:import-stored-files')
    ->weekdays()
    ->at('16:45')
    ->timezone('Asia/Jakarta');

// 3. Rebuild Foreign Flow & Top Movers 1x sehari (Senin-Jumat jam 17:30 WIB)
Schedule::command('deskbrief:rebuild-foreign-flow')
    ->weekdays()
    ->at('17:30')
    ->timezone('Asia/Jakarta')
    ->when($isTradingDay);

// 4. Sync Broker Summary dari Invezgo API otomatis setiap hari kerja jam 18:30 WIB
Schedule::command('broker:sync-from-invezgo', [
    '--date' => now()->timezone('Asia/Jakarta')->toDateString(),
    '--market' => 'RG'
])
    ->weekdays()
    ->at('18:30')
    ->timezone('Asia/Jakarta')
    ->when($isTradingDay)
    ->withoutOverlapping()
    ->runInBackground();

// 5. Rebuild Avenir Terminal dataset (Senin-Jumat jam 19:00 WIB, hanya jika hari bursa aktif)
Schedule::command('terminal:build-data')
    ->weekdays()
    ->at('19:00')
    ->timezone('Asia/Jakarta')
    ->when($isTradingDay);

// 6. Kalkulasi 29 Screener Watchlist Harian (Senin-Jumat jam 19:15 WIB, hanya jika hari bursa aktif)
Schedule::command('watchlist:calculate')
    ->weekdays()
    ->at('19:15')
    ->timezone('Asia/Jakarta')
    ->when($isTradingDay);

// Check and dispatch scheduled Brevo email blasts (Setiap Menit)
Schedule::command('email-blast:process-scheduled')
    ->everyMinute()
    ->withoutOverlapping();
