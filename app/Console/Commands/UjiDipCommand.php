<?php

namespace App\Console\Commands;

use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\UjiDip;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UjiDipCommand extends Command
{
    protected $signature = 'watchlist:uji-dip {--otomatis : Dari penjadwal: sekali jalan, saat server lengang}';

    protected $description = 'Backtest strategi MACD + RSI dip dengan konsensus sejak 2025. Hasilnya di api_sync_logs, Avenir Picks tidak berubah';

    public function handle(DatasetExporter $exporter, UjiDip $uji): int
    {
        DB::connection()->disableQueryLog();
        $this->info($this->option('otomatis') ? $uji->otomatis($exporter) : $uji->jalankan($exporter));

        return self::SUCCESS;
    }
}
