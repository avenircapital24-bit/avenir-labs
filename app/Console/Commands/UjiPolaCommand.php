<?php

namespace App\Console\Commands;

use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\UjiPola;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UjiPolaCommand extends Command
{
    protected $signature = 'watchlist:uji-pola {--otomatis : Dari penjadwal: sekali jalan, saat server lengang}';

    protected $description = 'Backtest Avenir Picks dengan dan tanpa pola Terminal sejak 2025. Hasilnya di api_sync_logs, Avenir Picks tidak berubah';

    public function handle(DatasetExporter $exporter, UjiPola $uji): int
    {
        DB::connection()->disableQueryLog();
        $this->info($this->option('otomatis') ? $uji->otomatis($exporter) : $uji->jalankan($exporter));

        return self::SUCCESS;
    }
}
