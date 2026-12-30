<?php

namespace App\Console\Commands;

use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildWatchlistV3Command extends Command
{
    protected $signature = 'watchlist:build-v3
        {--otomatis : Dari penjadwal: hanya jalan kalau ada data baru dan server lengang}
        {--ulang-picks : Hitung ulang seluruh riwayat Avenir Picks sebagai versi baru, misalnya setelah data IHSG dibetulkan}';

    protected $description = 'Menyusun halaman Technical Labs (Trading, Investing, AI Screener, Avenir Picks, Tesis) dari database';

    public function handle(DatasetExporter $exporter, WatchlistStore $store): int
    {
        DB::connection()->disableQueryLog();
        $this->info($this->option('otomatis') ? $store->otomatis($exporter) : $store->susun($exporter, (bool) $this->option('ulang-picks')));

        return self::SUCCESS;
    }
}
