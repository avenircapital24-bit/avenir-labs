<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('market:fetch')->everyMinute();
Schedule::command('news:fetch-rss')->everyFifteenMinutes();

// // Sync Sectors API data setiap hari jam 17:00 WIB (10:00 UTC) — setelah market close
// // + jam 07:00 WIB (00:00 UTC) untuk pre-market brief
// Schedule::command('sectors:sync')->dailyAt('10:00')->timezone('UTC');
// Schedule::command('sectors:sync')->dailyAt('00:00')->timezone('UTC');

// Buat draft Desk Brief setiap hari pada jam 17:05 WIB (10:05 UTC)
// Sinkronisasi data dan pembuatan draft Desk Brief diulang setiap 15 menit
// Antara jam 17:00 hingga 19:00 WIB.
// Jika di jam 17:00 data Sectors belum keluar, ia akan mencoba lagi jam 17:15, 17:30, dst.
Schedule::command('sectors:fetch-ihsg')
    ->everyFifteenMinutes()
    ->between('17:00', '19:00')
    ->timezone('Asia/Jakarta');

// 1. Sync EOD Stock Prices dari Yahoo Finance setelah market close (Senin-Jumat jam 16:30 WIB)
Schedule::command('yfinance:sync-missing')
    ->weekdays()
    ->at('16:30')
    ->timezone('Asia/Jakarta');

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

// 4. Sync Laporan Keuangan Kuartalan terbaru dari Sectors API (Setiap Hari jam 20:00 WIB)
Schedule::command('sectors:sync-financials')
    ->dailyAt('20:00')
    ->timezone('Asia/Jakarta');

// 5. Rebuild Avenir Terminal dataset secara otomatis (Setiap Hari jam 20:30 WIB)
Schedule::command('terminal:build-data')
    ->dailyAt('20:30')
    ->timezone('Asia/Jakarta');

