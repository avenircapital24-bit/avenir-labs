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
                            {--ticker=    : Kode emiten spesifik (e.g. BBCA atau BBCA,BMSR,TLKM). Jika kosong, sync semua emiten.}
                            {--date=      : Tanggal spesifik (YYYY-MM-DD). Jika diset, --start/--end diabaikan.}
                            {--start=     : Start date range (YYYY-MM-DD).}
                            {--end=       : End date range (YYYY-MM-DD). Default: hari ini / kemarin.}
                            {--fresh      : Hapus data lama untuk range yang dipilih sebelum re-fetch.}';

    protected $description = 'Sync data Broker Summary dari Invezgo API ke tabel broker_summaries.';

    public function handle(InvezgoApiService $invezgoApi): int
    {
        $tickerInput = trim($this->option('ticker') ?? '');
        $date        = $this->option('date');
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

        // ── Filter hari bursa aktif (lewati libur pasar jika tidak ada transaksi) ───────
        $validDates = [];
        foreach ($rawDates as $dStr) {
            $hasTrading = DB::table('stock_prices')
                ->where('date', $dStr)
                ->where('volume', '>', 0)
                ->exists();

            // Tanggal yang sudah berlalu tapi tidak ada catatan transaksi di stock_prices adalah libur bursa
            if (!$hasTrading && Carbon::parse($dStr)->isPast() && $dStr !== Carbon::today()->toDateString()) {
                $this->warn("Hari bursa libur / tidak ada transaksi pada {$dStr} (Skip date).");
                continue;
            }
            $validDates[] = $dStr;
        }

        if (empty($validDates)) {
            $this->warn("Semua tanggal yang dipilih merupakan hari libur bursa. Tidak ada request API dikirim.");
            return self::SUCCESS;
        }
        $dates = $validDates;

        $this->info("=== Broker Summary Sync dari Invezgo API ===");
        $this->info("Dates  : " . implode(', ', $dates));

        // ── Ambil daftar emiten (Prioritas: Emiten Aktif Saham, Bukan Waran/Indeks) ──────
        if (!empty($tickerInput)) {
            $tickers = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
            $emitens = DB::table('master_stocks')
                ->select('code')
                ->whereIn('code', $tickers)
                ->pluck('code')
                ->toArray();
            if (empty($emitens)) {
                $emitens = $tickers;
            }
        } else {
            // Ambil emiten aktif saham dari stock_prices 90 hari terakhir (menghindari waran/indeks/delisted)
            $activeTickers = DB::table('stock_prices')
                ->where('date', '>=', Carbon::now()->subDays(90)->toDateString())
                ->where('volume', '>', 0)
                ->distinct()
                ->pluck('kode')
                ->toArray();

            if (!empty($activeTickers)) {
                $emitens = $activeTickers;
            } else {
                $emitens = DB::table('master_stocks')
                    ->whereNotNull('code')
                    ->where('code', '!=', '')
                    ->where('code', 'NOT LIKE', '%-W%')
                    ->where('code', 'NOT LIKE', '%.WS%')
                    ->whereNotIn('code', ['IHSG', 'COMPOSITE', 'NQ100'])
                    ->pluck('code')
                    ->toArray();
            }
        }

        if (empty($emitens)) {
            $this->error("Tidak ada emiten ditemukan.");
            return self::FAILURE;
        }

        $totalEmitens = count($emitens);
        $this->info("Emiten : " . (count($emitens) <= 10 ? implode(', ', $emitens) : "{$totalEmitens} emiten aktif"));

        $totalRequests = count($emitens) * count($dates);
        $success  = 0;
        $skipped  = 0;
        $skippedExisting = 0;
        $errors   = 0;
        $inserted = 0;

        $bar = $this->output->createProgressBar($totalRequests);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% • %message%');
        $bar->start();

        foreach ($emitens as $code) {
            if ($fresh) {
                DB::table('broker_summaries')
                    ->where('kode', $code)
                    ->whereBetween('date', [$startDate, $endDate])
                    ->delete();
            }

            foreach ($dates as $dStr) {
                $bar->setMessage("{$code} ({$dStr})");

                // Pre-check data lokal: Jika data lokal sudah ada dan tidak --fresh, skip request API hemat kuota
                if (!$fresh) {
                    $alreadyExists = DB::table('broker_summaries')
                        ->where('kode', $code)
                        ->where('date', $dStr)
                        ->exists();

                    if ($alreadyExists) {
                        $skippedExisting++;
                        $bar->advance();
                        continue;
                    }
                }

                $bar->advance();

                try {
                    $rows = $invezgoApi->fetchBrokerSummary($code, $dStr, $dStr);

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
                            ['kode', 'date', 'broker_code'],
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

                // Throttle 120ms per request (aman untuk batas Prime 500 req/menit = ~450 req/menit)
                if ($totalRequests > 5) {
                    usleep(120_000);
                }
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Permintaan',           $totalRequests],
                ['Sukses (Ada Data)',          $success],
                ['Sudah Ada Lokal (Skipped)',  $skippedExisting],
                ['Kosong / Libur (Skip)',      $skipped],
                ['Error',                      $errors],
                ['Total Baris Di-upsert',      number_format($inserted)],
            ]
        );

        $this->info("✅ Sync Broker Summary Invezgo Selesai.");

        // ── Rebuild terminal dataset jika single ticker / beberapa emiten ───────
        if (count($emitens) <= 5 && $inserted > 0) {
            foreach ($emitens as $code) {
                $this->info("Rebuilding terminal dataset untuk {$code}...");
                try {
                    \Illuminate\Support\Facades\Artisan::call('terminal:build-data', ['--ticker' => $code], $this->output);
                } catch (\Throwable $e) {
                    $this->warn("terminal:build-data gagal untuk {$code}: " . $e->getMessage());
                }
            }
        }

        return self::SUCCESS;
    }
}
