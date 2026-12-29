<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarketSyncRollbackCommand extends Command
{
    protected $signature = 'market:sync-rollback {timestamp : Folder timestamp backup di market_sync}';

    protected $description = 'Rollback data pasar Demo (OHLCV, foreign flow, dan watchlist JSON) ke snapshot backup sebelum sinkronisasi';

    public function handle(): int
    {
        $ts = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $this->argument('timestamp'));
        $backupBase = rtrim((string) config('services.market_sync.backup_dir', '/home/avenir/backups/market_sync'), '/');
        $targetStorage = rtrim((string) (config('services.market_sync.target_storage') ?: storage_path('app')), '/');
        $backupDir = "{$backupBase}/{$ts}";

        if (!is_dir($backupDir) || !is_file("{$backupDir}/manifest.json")) {
            $this->error("Backup tidak ditemukan di {$backupDir}");
            return self::FAILURE;
        }

        $manifest = json_decode((string) file_get_contents("{$backupDir}/manifest.json"), true);
        $sinceDate = $manifest['since_date'] ?? null;

        DB::transaction(function () use ($backupDir, $sinceDate) {
            $genCols = function (string $table): array {
                if (DB::getDriverName() !== 'mysql') {
                    return [];
                }
                return DB::table('information_schema.COLUMNS')
                    ->whereRaw('TABLE_SCHEMA = DATABASE()')
                    ->where('TABLE_NAME', $table)
                    ->where('EXTRA', 'like', '%GENERATED%')
                    ->pluck('COLUMN_NAME')
                    ->all();
            };

            if ($sinceDate && is_file("{$backupDir}/stock_prices.json")) {
                $rows = json_decode((string) file_get_contents("{$backupDir}/stock_prices.json"), true) ?: [];
                $skip = $genCols('stock_prices');
                DB::table('stock_prices')->where('date', '>=', $sinceDate)->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    $clean = array_map(function ($r) use ($skip) {
                        unset($r['id']);
                        foreach ($skip as $s) {
                            unset($r[$s]);
                        }
                        return $r;
                    }, $chunk);
                    DB::table('stock_prices')->insert($clean);
                }
            }

            if ($sinceDate && Schema::hasTable('foreign_flow_daily') && is_file("{$backupDir}/foreign_flow_daily.json")) {
                $rows = json_decode((string) file_get_contents("{$backupDir}/foreign_flow_daily.json"), true) ?: [];
                $skip = $genCols('foreign_flow_daily');
                DB::table('foreign_flow_daily')->where('date', '>=', $sinceDate)->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    $clean = array_map(function ($r) use ($skip) {
                        unset($r['id']);
                        foreach ($skip as $s) {
                            unset($r[$s]);
                        }
                        return $r;
                    }, $chunk);
                    DB::table('foreign_flow_daily')->insert($clean);
                }
            }
        });

        foreach (MarketSyncToDemoCommand::WATCHLIST_FILES as $wf) {
            $bak = "{$backupDir}/{$wf}";
            if (is_file($bak)) {
                @copy($bak, "{$targetStorage}/{$wf}");
            }
        }

        $this->info("Rollback market_sync [{$ts}] selesai.");
        return self::SUCCESS;
    }
}
