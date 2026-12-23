<?php

namespace App\Console\Commands;

use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Console\Command;

class BuildWatchlistV3Command extends Command
{
    protected $signature = 'watchlist:build-v3';

    protected $description = 'Menyusun halaman Watchlist (Trading, Investing, AI Screener, Avenir Picks, Tesis) dari database';

    public function handle(DatasetExporter $exporter, WatchlistStore $store): int
    {
        $this->info($store->susun($exporter));

        return self::SUCCESS;
    }
}
