<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 1. Cronjob Berita RSS (NONAKTIF default — aktifkan hanya jika NEWS_RSS_ENABLED=true)
if (config('services.news.rss_enabled', false)) {
    Schedule::command('news:fetch-rss')->everyFifteenMinutes();
}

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

// 2b. Sync harga harian GOLD & BRENT dari Yahoo Finance saat tutup bursa (Senin-Jumat jam 16:30 WIB)
Schedule::command('commodities:sync-daily')
    ->weekdays()
    ->at('16:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// 3. Rebuild Foreign Flow & Top Movers 1x sehari (Senin-Jumat jam 17:30 WIB)
Schedule::command('deskbrief:rebuild-foreign-flow')
    ->weekdays()
    ->at('17:30')
    ->timezone('Asia/Jakarta')
    ->when($isTradingDay);

// Helper pengecekan kebutuhan sync broker summary: hanya jalankan jika EOD ada & cakupan broker_summaries RG belum lengkap (<90%)
$needsBrokerSync = fn () => \App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate(
    now()->timezone('Asia/Jakarta')->toDateString(),
    'RG'
);

// 4. Sync Broker Summary dari Invezgo API otomatis setiap hari kerja (18:30 - 21:30 WIB dengan retry window)
Schedule::command('broker:sync-from-invezgo', [
    '--date' => now()->timezone('Asia/Jakarta')->toDateString(),
    '--market' => 'RG',
    '--bangun-ulang', // data Flow Terminal dibangun ulang kalau ada baris yang masuk
    '--lewati-kosong', // yang sudah tiga kali kosong tidak ditanya lagi, kecuali di percobaan terakhir
    '--kabari-mulai' => '21:30', // percobaan terakhir malam itu
])
    ->weekdays()
    ->environments(['production'])
    ->everyFifteenMinutes()
    ->between('18:30', '21:40') // lewat sedikit dari 21:30, karena cron baru jalan beberapa detik sesudahnya
    ->timezone('Asia/Jakarta')
    ->when($needsBrokerSync)
    ->withoutOverlapping(30)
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

// 7. Pembersihan & Backup Otomatis ke Cloudflare R2 (Setiap Hari Minggu)
Schedule::call(function () {
    // Bersihkan file og-cache yang berumur lebih dari 7 hari
    $ogDir = storage_path('app/public/og-cache');
    if (file_exists($ogDir)) {
        exec("find " . escapeshellarg($ogDir) . " -type f -mtime +7 -delete");
    }
})->weeklyOn(0, '02:00')->timezone('Asia/Jakarta');

// Arsipkan file upload laporan keuangan lama ke format ZIP lalu backup aman ke Cloudflare R2 (S3)
Schedule::command('backup:financial-uploads-to-r2 --days=3')
    ->weeklyOn(0, '02:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// 8. Monitoring & Notifikasi Laporan Keuangan Baru IDX (Senin-Jumat jam 19:00 WIB setelah penutupan bursa)
Schedule::command('idx:fetch-financial-reports')
    ->weekdays()
    ->at('19:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->runInBackground();

// 9. Sinkronisasi Data Makro Harian: 18:00 sesudah JISDOR terbit dan pasar SBN tutup, 20:00 sesudah INDONIA terbit (19:30),
// 07:30 tiap hari untuk data Amerika Serikat yang terbit malam sebelumnya. Baris yang sudah ada tidak digandakan.
foreach ([['18:00', true], ['20:00', true], ['07:30', false]] as [$jam, $hariKerja]) {
    $tarikMakro = Schedule::command('macro:sync-daily')
        ->dailyAt($jam)
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping()
        ->runInBackground();
    if ($hariKerja) {
        $tarikMakro->weekdays();
    }
}

// Terbitkan artikel, riset, dan berita yang dijadwalkan dari dashboard admin
Schedule::command('cms:terbitkan-terjadwal')
    ->everyMinute()
    ->withoutOverlapping();

// Kunci honor tulisan mitra yang sudah tayang, bagi dana pembaca, dan tutup batch honor bulan yang sudah selesai (cuma mencatat, tidak mentransfer)
Schedule::command('honor:harian')
    ->dailyAt('00:20')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Proyeksi harga AI di Terminal: menilai proyeksi lama, lalu membuat yang baru kalau agent-nya dinyalakan admin.
// Diulang sampai malam dan sekali pagi harinya, karena data penutupan kadang masuk terlambat. Emiten yang sudah diproses dilewati.
foreach (['19:45', '20:45', '21:45', '22:45', '07:30'] as $jam) {
    Schedule::command('proyeksi:harian')
        ->dailyAt($jam)
        ->timezone('Asia/Jakarta')
        ->withoutOverlapping(60)
        ->runInBackground();
}

// 10. Laporan keuangan menu Finansial Terminal: file xlsx yang belum masuk dikerjakan sedikit-sedikit, dan daftar filenya dilihat lagi sehari sekali.
// Berhenti sendiri saat disk atau memori menipis dan saat situs dibangun. Jeda 18.25 sampai 20.00 WIB, saat data Terminal dibangun.
// Cara mematikannya ada di config/services.php, bagian laporan_keuangan.
Schedule::command('fs:isi --detik=200')
    ->everyFiveMinutes()
    ->when(fn () => config('services.laporan_keuangan.isi_otomatis'))
    ->skip(fn () => now()->between('18:25', '20:00'))
    ->skip(fn () => \App\Console\Commands\BangunFundamentalSekaliCommand::sedangJalan())
    ->withoutOverlapping(20)
    ->runInBackground();

// 11. Data Fundamental dihitung ulang satu kali sesudah kodenya berubah, dengan harga EOD yang sedang tampil. Tidak jalan lagi sampai VERSI di perintahnya diganti.
Schedule::command('terminal:fundamental-sekali')
    ->everyMinute()
    ->when(fn () => \App\Console\Commands\BangunFundamentalSekaliCommand::perlu())
    ->withoutOverlapping(30)
    ->runInBackground();

// 12. Angka Fundamental semua emiten diperiksa sesudah data Terminal selesai dihitung. Hanya membaca, temuannya dicatat di api_sync_logs (provider pemeriksa-terminal).
Schedule::command('terminal:periksa-data')
    ->everyFiveMinutes()
    ->when(fn () => \App\Console\Commands\PeriksaDataTerminalCommand::perlu())
    ->withoutOverlapping(15)
    ->runInBackground();

// 13. Halaman Technical Labs dihitung ulang sesudah watchlist:calculate (19.15, impor EOD, tombol admin) atau sesudah cara menghitungnya berubah.
// Menunggu kalau situs sedang dibangun, memori kurang, atau perintah data lain sedang jalan.
Schedule::command('watchlist:build-v3 --otomatis')
    ->everyMinute()
    ->when(fn () => app(\App\Services\WatchlistV3\WatchlistStore::class)->perlu())
    ->withoutOverlapping(30)
    ->runInBackground();

// 14. Backtest strategi MACD + RSI dip, sekali jalan sesudah Technical Labs siap. Hasilnya di api_sync_logs (provider uji-dip), halaman tidak berubah.
Schedule::command('watchlist:uji-dip --otomatis')
    ->everyMinute()
    ->when(fn () => app(\App\Services\WatchlistV3\UjiDip::class)->perlu())
    ->withoutOverlapping(30)
    ->runInBackground();

// 15. Daftar sinyal semua emiten untuk menu Algo dan Pola di Terminal, sesudah data Terminal selesai dibangun. Tidak membaca database.
Schedule::command('terminal:sinyal')
    ->everyMinute()
    ->when(fn () => \App\Console\Commands\SinyalTerminalCommand::perlu())
    ->withoutOverlapping(20)
    ->runInBackground();

// 16. Backtest Avenir Picks dengan dan tanpa pola Terminal, sekali jalan sesudah pola selesai dihitung. Hasilnya di api_sync_logs (provider uji-pola), halaman tidak berubah.
Schedule::command('watchlist:uji-pola --otomatis')
    ->everyMinute()
    ->when(fn () => app(\App\Services\WatchlistV3\UjiPola::class)->perlu())
    ->withoutOverlapping(30)
    ->runInBackground();
