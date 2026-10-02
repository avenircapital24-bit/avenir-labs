<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\InvezgoApiService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class SyncBrokerSummaryFromInvezgoCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Usage examples:
     *   php artisan broker:sync-from-invezgo                                     # sync semua emiten untuk hari bursa kemarin
     *   php artisan broker:sync-from-invezgo --ticker=BBCA                      # sync 1 emiten
     *   php artisan broker:sync-from-invezgo --ticker=BBCA,BMSR,TLKM            # sync beberapa emiten sekaligus
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --date=2026-09-25     # sync 1 emiten tanggal tertentu
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --start=2026-09-20 --end=2026-09-25
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --fresh              # hapus data lokal lama dulu
     */
    protected $signature = 'broker:sync-from-invezgo
                            {--ticker=   : Kode emiten spesifik (e.g. BBCA atau BBCA,BMSR,TLKM). Jika kosong, sync semua emiten.}
                            {--date=     : Tanggal spesifik (YYYY-MM-DD). Jika diset, --start/--end diabaikan.}
                            {--start=    : Start date range (YYYY-MM-DD).}
                            {--end=      : End date range (YYYY-MM-DD). Default: hari ini / kemarin.}
                            {--market=RG : Jenis pasar (RG, NG, TN). Default: RG (Hemat Token).}
                            {--fresh     : Hapus data lama untuk range yang dipilih sebelum re-fetch.}';

    protected $description = 'Sync data Broker Summary dari Invezgo API ke tabel broker_summaries.';

    public function handle(InvezgoApiService $invezgoApi): int
    {
        $tickerInput = trim($this->option('ticker') ?? '');
        $date        = $this->option('date');
        $market      = strtoupper(trim($this->option('market') ?? 'RG'));
        if ($market === 'ALL' || empty($market)) {
            $market = 'RG';
        }
        $fresh       = $this->option('fresh');

        // ── Tentukan date range ─────────────────────────────────────────────────
        if ($date) {
            $startDate = $date;
            $endDate   = $date;
        } else {
            $startDate = $this->option('start') ?: Carbon::yesterday()->toDateString();
            $endDate   = $this->option('end')   ?: ($this->option('start') ? Carbon::today()->toDateString() : Carbon::yesterday()->toDateString());
        }

        // ── Tentukan list tanggal bursa ──────────────────────────────────────────
        $period = CarbonPeriod::create($startDate, $endDate);
        $rawDates = [];
        foreach ($period as $dt) {
            if (!$dt->isWeekend()) {
                $rawDates[] = $dt->toDateString();
            }
        }
        if (empty($rawDates)) {
            $rawDates = [$startDate];
        }

        // ── Filter hari bursa aktif ──────────────────────────────────────────────
        $validDates = [];
        foreach ($rawDates as $dStr) {
            $hasEodRecords = DB::table('stock_prices')->where('date', $dStr)->exists();
            $hasTrading    = DB::table('stock_prices')->where('date', $dStr)->where('volume', '>', 0)->exists();

            // Hanya skip jika stock_prices SUDAH ADA catatannya tetapi volume = 0 (libur bursa terkonfirmasi)
            if ($hasEodRecords && !$hasTrading && Carbon::parse($dStr)->isPast() && $dStr !== Carbon::today()->toDateString()) {
                $this->warn("Hari bursa libur / tidak ada transaksi pada {$dStr} (Skip date).");
                continue;
            }
            $validDates[] = $dStr;
        }

        if (empty($validDates)) {
            $validDates = $rawDates;
        }
        $dates = $validDates;

        $this->info("=== Broker Summary Sync dari Invezgo API ===");
        $this->info("Dates  : " . implode(', ', $dates));
        $this->info("Market : {$market}");

        $userTickers = [];
        if (!empty($tickerInput)) {
            $userTickers = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
        }

        $allMasterTickers = DB::table('master_stocks')->pluck('code')->toArray();

        $success         = 0;
        $skipped         = 0;
        $skippedExisting = 0;
        $skippedSuspended= 0;
        $errors          = 0;
        $inserted        = 0;
        $totalRequests   = 0;

        // Build list of tasks per (code, dStr)
        $tasks = [];
        foreach ($dates as $dStr) {
            $tradedQuery = DB::table('stock_prices')
                ->where('date', $dStr)
                ->where('volume', '>', 0);

            if (!empty($userTickers)) {
                $tradedQuery->whereIn('kode', $userTickers);
            }

            $tradedTickersOnDate = $tradedQuery->distinct()->pluck('kode')->toArray();

            // Fallback ke master_stocks jika stock_prices belum di-upload untuk tanggal tersebut
            if (empty($tradedTickersOnDate)) {
                $tradedTickersOnDate = !empty($userTickers) ? $userTickers : $allMasterTickers;
            }

            foreach ($tradedTickersOnDate as $code) {
                // Filter waran dan indeks
                if (str_contains($code, '-W') || str_contains($code, '.WS') || in_array($code, ['IHSG', 'COMPOSITE', 'NQ100'])) {
                    continue;
                }
                $tasks[] = ['code' => $code, 'date' => $dStr];
            }
        }

        $totalTasks = count($tasks);
        if ($totalTasks === 0) {
            $this->warn("Tidak ada transaksi saham aktif ditemukan pada rentang tanggal yang dipilih.");
            return self::SUCCESS;
        }

        $this->info("Total Target Item Transaksi Aktif (Bebas Suspensi): {$totalTasks}");

        $bar = $this->output->createProgressBar($totalTasks);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% • %message%');
        $bar->start();

        foreach ($tasks as $task) {
            $code = $task['code'];
            $dStr = $task['date'];
            $bar->setMessage("{$code} ({$dStr})");

            if ($fresh) {
                $delQ = DB::table('broker_summaries')
                    ->where('kode', $code)
                    ->where('date', $dStr);
                if ($market !== 'ALL') {
                    $delQ->where('market', $market);
                }
                $delQ->delete();
            } else {
                // Pre-check data lokal: Jika data broker summary tanggal & market tersebut sudah ada, skip request API
                $alreadyExistsQ = DB::table('broker_summaries')
                    ->where('kode', $code)
                    ->where('date', $dStr);
                if ($market !== 'ALL') {
                    $alreadyExistsQ->where('market', $market);
                } else {
                    $alreadyExistsQ->whereIn('market', ['RG', 'NG', 'TN', 'ALL']);
                }
                $alreadyExists = $alreadyExistsQ->exists();

                if ($alreadyExists) {
                    $skippedExisting++;
                    $bar->advance();
                    continue;
                }
            }

            $totalRequests++;
            $bar->advance();

            try {
                $rows = $invezgoApi->fetchBrokerSummary($code, $dStr, $dStr, 'all', $market);

                if (empty($rows)) {
                    $skipped++;
                    continue;
                }

                // Upsert ke database
                $now = now()->toDateTimeString();
                foreach (array_chunk($rows, 200) as $batch) {
                    DB::table('broker_summaries')->upsert(
                        array_map(fn($r) => array_merge($r, [
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]), $batch),
                        ['kode', 'date', 'broker_code', 'market'],
                        ['buy_value', 'buy_lot', 'buy_freq', 'buy_avg',
                         'sell_value', 'sell_lot', 'sell_freq', 'sell_avg',
                         'updated_at']
                    );
                }

                $inserted += count($rows);
                $success++;

            } catch (\Throwable $e) {
                $errors++;
                Log::error("broker:sync-from-invezgo [{$code} - {$dStr}] error: " . $e->getMessage());
            }

            // Throttle 120ms per request API (aman untuk batas Prime 500 req/menit)
            if ($totalTasks > 5) {
                usleep(120_000);
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Target Transaksi Aktif', $totalTasks],
                ['Total Request API Dikirim',    $totalRequests],
                ['Sukses (Ada Data)',            $success],
                ['Sudah Ada Lokal (Skipped)',    $skippedExisting],
                ['Emiten Suspensi/Kosong (Skip)',$skipped],
                ['Error',                        $errors],
                ['Total Baris Di-upsert',        number_format($inserted)],
            ]
        );

        // ── Catat ke api_sync_logs untuk pemantauan sisa kuota Invezgo ────────
        if ($totalRequests > 0) {
            try {
                // 1 token per request API (Pasar Reguler)
                $creditsUsed = $totalRequests;
                DB::table('api_sync_logs')->insert([
                    'provider'     => 'invezgo',
                    'endpoint'     => '/analysis/summary/stock',
                    'status'       => 'success',
                    'credits_used' => $creditsUsed,
                    'started_at'   => Carbon::parse($startDate)->startOfDay(),
                    'completed_at' => now(),
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning("Gagal menyimpan api_sync_logs Invezgo: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
