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

        // Generate list tanggal
        $period = CarbonPeriod::create($startDate, $endDate);
        $dates = [];
        foreach ($period as $dt) {
            // Lewati weekend
            if (!$dt->isWeekend()) {
                $dates[] = $dt->toDateString();
            }
        }

        if (empty($dates)) {
            // Jika rentang hanya weekend, masukkan startDate as fallback
            $dates = [$startDate];
        }

        $this->info("=== Broker Summary Sync dari Invezgo API ===");
        $this->info("Dates  : " . implode(', ', $dates));

        // ── Ambil daftar emiten ─────────────────────────────────────────────────
        $query = DB::table('master_stocks')->select('code')->whereNotNull('code')->where('code', '!=', '');
        if (!empty($tickerInput)) {
            $tickers = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
            $query->whereIn('code', $tickers);
        }
        $emitens = $query->pluck('code')->toArray();

        // Jika ticker tidak ada di master_stocks tetapi user eksplisit memberikan ticker
        if (empty($emitens) && !empty($tickerInput)) {
            $emitens = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
        }

        if (empty($emitens)) {
            $this->error("Tidak ada emiten ditemukan.");
            return self::FAILURE;
        }

        $totalEmitens = count($emitens);
        $this->info("Emiten : " . (count($emitens) <= 10 ? implode(', ', $emitens) : "{$totalEmitens} emiten"));

        $totalRequests = count($emitens) * count($dates);
        $success  = 0;
        $skipped  = 0;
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
                ['Total Permintaan',       $totalRequests],
                ['Sukses (Ada Data)',      $success],
                ['Kosong / Libur (Skip)',  $skipped],
                ['Error',                  $errors],
                ['Total Baris Di-upsert',  number_format($inserted)],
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
