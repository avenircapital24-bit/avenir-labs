<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class MarketSyncToDemoCommand extends Command
{
    protected $signature = 'market:sync-to-demo
                            {--days=7 : Jumlah hari terakhir data EOD/foreign flow yang disinkronkan}
                            {--date= : Sinkronkan tanggal spesifik (YYYY-MM-DD)}
                            {--dry-run : Validasi sumber data tanpa menulis ke Demo}';

    protected $description = 'Sinkronisasi satu arah data pasar publik (OHLCV, foreign flow, dan konsensus watchlist) dari Live ke Demo dengan validasi, checksum, dan backup rollback';

    /** @var array<int, string> */
    public const WATCHLIST_FILES = [
        'watchlist_latest.json',
        'watchlist_ai_snapshot.json',
        'watchlist_benchmarks.json',
        'watchlist_uni_full.json',
        'watchlist_consensus_trades.json',
        'watchlist_history_universe.json',
    ];

    public function handle(): int
    {
        $sourceDb = (string) config('services.market_sync.source_db', 'db_avenir_live');
        $sourceStorage = rtrim((string) config('services.market_sync.source_storage', '/home/avenir/live_html/storage/app'), '/');
        $targetStorage = rtrim((string) (config('services.market_sync.target_storage') ?: storage_path('app')), '/');
        $backupBase = rtrim((string) config('services.market_sync.backup_dir', '/home/avenir/backups/market_sync'), '/');
        $minTickers = (int) config('services.market_sync.min_tickers', 800);

        $srcConnName = (string) config('services.market_sync.source_connection', 'mysql');
        $srcTable = fn (string $t): string => $sourceDb !== '' ? "{$sourceDb}.{$t}" : $t;

        // 1. Gate Validasi Pra-Sinkron di Sumber (Live)
        $specificDate = $this->option('date') ? trim((string) $this->option('date')) : null;
        $latestDate = $specificDate ?: DB::connection($srcConnName)->table($srcTable('stock_prices'))->max('date');

        if (!$latestDate) {
            $this->error('Sumber stock_prices kosong.');
            return self::FAILURE;
        }

        $srcTickerCount = (int) DB::connection($srcConnName)->table($srcTable('stock_prices'))
            ->where('date', $latestDate)
            ->count();

        if ($srcTickerCount < $minTickers) {
            $this->error("Validasi gagal: jumlah ticker {$latestDate} di sumber hanya {$srcTickerCount} (< {$minTickers}).");
            return self::FAILURE;
        }

        $badClose = (int) DB::connection($srcConnName)->table($srcTable('stock_prices'))
            ->where('date', $latestDate)
            ->where(function ($q) {
                $q->whereNull('close')->orWhere('close', '<=', 0);
            })
            ->count();

        if ($badClose > 0) {
            $this->error("Validasi gagal: ditemukan {$badClose} baris close <= 0 pada {$latestDate}.");
            return self::FAILURE;
        }

        $srcLatestJsonPath = "{$sourceStorage}/watchlist_latest.json";
        if (!is_file($srcLatestJsonPath)) {
            $this->error("File sumber tidak ditemukan: {$srcLatestJsonPath}");
            return self::FAILURE;
        }

        $srcLatestJson = json_decode((string) file_get_contents($srcLatestJsonPath), true);
        if (!is_array($srcLatestJson) || ($srcLatestJson['trade_date'] ?? null) !== $latestDate || empty($srcLatestJson['consensus'])) {
            $this->error("Validasi gagal: trade_date watchlist_latest.json (" . ($srcLatestJson['trade_date'] ?? 'null') . ") tidak cocok dengan {$latestDate} atau konsensus kosong.");
            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $sinceDate = $specificDate ?: date('Y-m-d', strtotime("{$latestDate} -{$days} days"));

        $fileChecksums = [];
        foreach (self::WATCHLIST_FILES as $wf) {
            $p = "{$sourceStorage}/{$wf}";
            if (is_file($p)) {
                $fileChecksums[$wf] = hash_file('sha256', $p);
            }
        }

        $this->info("Validasi sumber OK: trade_date={$latestDate}, tickers={$srcTickerCount}, consensus=" . count($srcLatestJson['consensus']) . ", files=" . count($fileChecksums));

        if ($this->option('dry-run')) {
            $this->info('Dry-run selesai tanpa menulis ke Demo.');
            return self::SUCCESS;
        }

        // 2. Backup Pra-Timpa untuk Rollback
        $now = microtime(true);
        $ts = sprintf('%s_%06d', date('Ymd_His', (int) $now), (int) (($now - floor($now)) * 1000000));
        $backupDir = "{$backupBase}/{$ts}";
        File::ensureDirectoryExists($backupDir);

        foreach (self::WATCHLIST_FILES as $wf) {
            $dst = "{$targetStorage}/{$wf}";
            if (is_file($dst)) {
                @copy($dst, "{$backupDir}/{$wf}");
            }
        }

        $oldPrices = DB::table('stock_prices')->where('date', '>=', $sinceDate)->get()->map(fn ($r) => (array) $r)->all();
        file_put_contents("{$backupDir}/stock_prices.json", json_encode($oldPrices));

        $oldFf = Schema::hasTable('foreign_flow_daily')
            ? DB::table('foreign_flow_daily')->where('date', '>=', $sinceDate)->get()->map(fn ($r) => (array) $r)->all()
            : [];
        file_put_contents("{$backupDir}/foreign_flow_daily.json", json_encode($oldFf));

        file_put_contents("{$backupDir}/manifest.json", json_encode([
            'timestamp' => $ts,
            'latest_date' => $latestDate,
            'since_date' => $sinceDate,
            'source_tickers' => $srcTickerCount,
            'checksums' => $fileChecksums,
        ], JSON_PRETTY_PRINT));

        try {
            // 3. Upsert OHLCV (stock_prices) & Foreign Flow (foreign_flow_daily) secara transaksional (anti-duplikasi)
            $writableCols = function (string $table): array {
                $cols = array_flip(Schema::getColumnListing($table));
                unset($cols['id']);
                if (DB::getDriverName() === 'mysql') {
                    $gen = DB::table('information_schema.COLUMNS')
                        ->whereRaw('TABLE_SCHEMA = DATABASE()')
                        ->where('TABLE_NAME', $table)
                        ->where('EXTRA', 'like', '%GENERATED%')
                        ->pluck('COLUMN_NAME');
                    foreach ($gen as $g) {
                        unset($cols[$g]);
                    }
                }
                return $cols;
            };

            $targetColsSp = $writableCols('stock_prices');

            $srcPrices = DB::connection($srcConnName)->table($srcTable('stock_prices'))
                ->where('date', '>=', $sinceDate)
                ->orderBy('date')
                ->orderBy('kode')
                ->get();

            $spRows = [];
            foreach ($srcPrices as $row) {
                $arr = array_intersect_key((array) $row, $targetColsSp);
                $spRows[] = $arr;
            }

            DB::transaction(function () use ($spRows, $targetColsSp, $srcConnName, $srcTable, $sinceDate, $writableCols) {
                $updateCols = array_values(array_diff(array_keys($targetColsSp), ['kode', 'date', 'created_at']));
                foreach (array_chunk($spRows, 500) as $chunk) {
                    DB::table('stock_prices')->upsert($chunk, ['kode', 'date'], $updateCols);
                }

                if (Schema::hasTable('foreign_flow_daily')) {
                    $targetColsFf = $writableCols('foreign_flow_daily');
                    $srcFf = DB::connection($srcConnName)->table($srcTable('foreign_flow_daily'))
                        ->where('date', '>=', $sinceDate)
                        ->get();
                    $ffRows = [];
                    foreach ($srcFf as $row) {
                        $ffRows[] = array_intersect_key((array) $row, $targetColsFf);
                    }
                    $ffUpdateCols = array_values(array_diff(array_keys($targetColsFf), ['kode', 'date', 'created_at']));
                    foreach (array_chunk($ffRows, 500) as $chunk) {
                        DB::table('foreign_flow_daily')->upsert($chunk, ['kode', 'date'], $ffUpdateCols);
                    }
                }
            });

            // 4. Atomic Copy Watchlist JSON + Verifikasi SHA-256
            File::ensureDirectoryExists($targetStorage);
            foreach ($fileChecksums as $wf => $expectedSha) {
                $srcFile = "{$sourceStorage}/{$wf}";
                $dstFile = "{$targetStorage}/{$wf}";
                $tmpFile = "{$dstFile}.tmp_{$ts}";
                if (!@copy($srcFile, $tmpFile)) {
                    throw new \RuntimeException("Gagal menyalin {$wf} ke temporary file.");
                }
                $actualSha = hash_file('sha256', $tmpFile);
                if (!hash_equals($expectedSha, (string) $actualSha)) {
                    @unlink($tmpFile);
                    throw new \RuntimeException("Checksum mismatch pada {$wf}: expected={$expectedSha}, actual={$actualSha}");
                }
                if (!@rename($tmpFile, $dstFile)) {
                    @unlink($tmpFile);
                    throw new \RuntimeException("Gagal rename atomik {$wf}.");
                }
            }

            // 5. Verifikasi Pasca-Sinkron (Tanggal, Jumlah Ticker, Duplikasi, Konsensus)
            $dstTickerCount = (int) DB::table('stock_prices')->where('date', $latestDate)->count();
            $dstDistinctCount = (int) DB::table('stock_prices')->where('date', $latestDate)->distinct('kode')->count('kode');

            if ($dstTickerCount !== $srcTickerCount || $dstTickerCount !== $dstDistinctCount) {
                throw new \RuntimeException("Verifikasi ticker gagal: src={$srcTickerCount}, dst={$dstTickerCount}, distinct={$dstDistinctCount}");
            }

            $dstJson = json_decode((string) file_get_contents("{$targetStorage}/watchlist_latest.json"), true);
            if (($dstJson['trade_date'] ?? null) !== $latestDate || count($dstJson['consensus'] ?? []) !== count($srcLatestJson['consensus'])) {
                throw new \RuntimeException('Verifikasi watchlist_latest.json pasca-sinkron gagal.');
            }

            $this->info("Sinkronisasi SUKSES [{$ts}]: trade_date={$latestDate}, stock_prices={$dstTickerCount} (0 duplikat), consensus=" . count($dstJson['consensus']) . ", backup={$backupDir}");
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("Sinkronisasi GAGAL ({$e->getMessage()}). Menjalankan rollback otomatis [{$ts}]...");
            $this->call('market:sync-rollback', ['timestamp' => $ts]);
            return self::FAILURE;
        }
    }
}
