<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\MarketDataService;
use App\Jobs\PersistYFinanceStockPricesJob;

class SyncMissingYFinancePricesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'yfinance:sync-missing {--symbol= : Kode emiten spesifik (opsional)} {--days=365 : Rentang hari historis}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pindai dan sinkronkan data harga historis dari Yahoo Finance API ke tabel stock_prices database untuk emiten dengan data bolong.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $symbolOpt = $this->option('symbol');
        $daysOpt = (int)$this->option('days');
        
        $range = '1Y';
        if ($daysOpt <= 30) $range = '1M';
        elseif ($daysOpt <= 90) $range = '3M';
        elseif ($daysOpt <= 180) $range = '6M';
        elseif ($daysOpt > 365) $range = '3Y';

        $marketService = new MarketDataService();

        if ($symbolOpt) {
            $symbols = [strtoupper(trim($symbolOpt))];
        } else {
            // Pick all master stocks
            $symbols = DB::table('master_stocks')
                ->whereNotNull('code')
                ->pluck('code')
                ->toArray();
        }

        $this->info("Memulai sinkronisasi data Yahoo Finance (" . count($symbols) . " emiten)...");
        $bar = $this->output->createProgressBar(count($symbols));
        $bar->start();

        $syncedCount = 0;

        foreach ($symbols as $sym) {
            $symClean = strtoupper(trim($sym));
            if (empty($symClean)) {
                $bar->advance();
                continue;
            }

            // Fetch historical OHLC from Yahoo Finance
            $hist = $marketService->getHistoricalData($symClean, $range, dailyImport: true);
            if (!empty($hist['points'])) {
                // Dispatch job directly synchronously during artisan command execution
                (new PersistYFinanceStockPricesJob($symClean, $hist['points'], '1d'))->handle();
                $syncedCount++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Selesai sinkronisasi $syncedCount emiten dari Yahoo Finance ke tabel database stock_prices.");

        // Automatically rebuild terminal dataset after sync
        $this->info("Memperbarui dataset Avenir Terminal...");
        $this->call('terminal:build-data');
    }
}
