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

// 2. Import file EOD Ringkasan Saham dari storage jika ada (Senin-Jumat jam 16:45 WIB)
Schedule::command('eod:import-stored-files')
    ->weekdays()
    ->at('16:45')
    ->timezone('Asia/Jakarta');

// 3. Rebuild Foreign Flow & Top Movers 1x sehari (Senin-Jumat jam 17:30 WIB)
Schedule::command('deskbrief:rebuild-foreign-flow')
    ->weekdays()
    ->at('17:30')
    ->timezone('Asia/Jakarta');

// 4. Rebuild Avenir Terminal dataset secara otomatis dari Database Excel (Setiap Hari jam 20:30 WIB)
Schedule::command('terminal:build-data')
    ->dailyAt('20:30')
    ->timezone('Asia/Jakarta');

// 5. Sync Broker Summary dari Sectors API otomatis setiap hari kerja jam 18:30 WIB
//    (Setelah market close jam 16:00 WIB, beri buffer ~2.5 jam agar data tersedia di Sectors API)
//    Coverage: SEMUA emiten di master_stocks untuk 1 hari sebelumnya (kemarin / T-0 market day)
Schedule::command('broker:sync-from-sectors', ['--date' => now()->timezone('Asia/Jakarta')->toDateString()])
    ->weekdays()
    ->at('18:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->runInBackground();

// 6. Monitoring & Notifikasi Laporan Keuangan Baru IDX (Senin-Jumat jam 19:00 WIB setelah penutupan bursa)
// Schedule::command('idx:fetch-financial-reports')
//     ->weekdays()
//     ->at('19:00')
//     ->timezone('Asia/Jakarta')
//     ->withoutOverlapping()
//     ->runInBackground();

// 7. Check and dispatch scheduled Brevo email blasts (Setiap Menit)
Schedule::command('email-blast:process-scheduled')
    ->everyMinute()
    ->withoutOverlapping();



