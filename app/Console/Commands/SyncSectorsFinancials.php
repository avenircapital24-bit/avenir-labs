<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SectorsApiService;
use Illuminate\Support\Facades\DB;

class SyncSectorsFinancials extends Command
{
    protected $signature = 'sectors:sync-financials {--ticker= : Specific ticker symbol to sync (e.g. BBCA)} {--limit= : Limit number of tickers to sync} {--only-missing : Only sync tickers that have no existing data in emiten_financials}';

    protected $description = 'Sync 5-year financial data from Sectors API to emiten_financials table';

    public function handle(SectorsApiService $sectors): int
    {
        $tickerParam = strtoupper(trim($this->option('ticker') ?? ''));
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;
        $onlyMissing = (bool) $this->option('only-missing');

        if (!empty($tickerParam)) {
            $this->info("Starting financial sync for single ticker: {$tickerParam}...");
            $count = $sectors->syncCompanyFinancials($tickerParam);
            $this->info("✓ Financial sync complete for {$tickerParam}. {$count} year(s) updated.");
            return Command::SUCCESS;
        }

        $query = DB::table('master_stocks')->select('code')->orderBy('code');
        
        if ($onlyMissing) {
            $query->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('emiten_financials')
                    ->whereColumn('emiten_financials.kode', 'master_stocks.code');
            });
        }

        if ($limit) {
            $query->limit($limit);
        }

        $stocks = $query->get();
        $total = $stocks->count();

        if ($total === 0) {
            $spQuery = DB::table('stock_prices')->select('kode as code')->distinct()->orderBy('kode');
            if ($onlyMissing) {
                $spQuery->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('emiten_financials')
                        ->whereColumn('emiten_financials.kode', 'stock_prices.kode');
                });
            }
            if ($limit) {
                $spQuery->limit($limit);
            }
            $stocks = $spQuery->get();
            $total = $stocks->count();
        }

        if ($total === 0) {
            $this->warn('No tickers found in master_stocks or stock_prices table.');
            return Command::SUCCESS;
        }

        $this->info("Starting 5-year financial sync for {$total} emiten...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $successCount = 0;
        $failedCount = 0;

        foreach ($stocks as $stock) {
            $code = $stock->code;
            try {
                $updated = $sectors->syncCompanyFinancials($code);
                if ($updated > 0) {
                    $successCount++;
                } else {
                    $failedCount++;
                }
            } catch (\Throwable $e) {
                $failedCount++;
                $this->error("\nError syncing {$code}: " . $e->getMessage());
            }
            $bar->advance();
            usleep(250000); // 250ms pause between tickers
        }

        $bar->finish();
        $this->newLine();
        $this->info("✓ Financial sync process finished. Success: {$successCount}, Failed/No Data: {$failedCount}");

        $this->info("Menyinkronkan data terbaru ke Avenir Terminal...");
        \Illuminate\Support\Facades\Artisan::call('terminal:build-data');

        return Command::SUCCESS;
    }
}
