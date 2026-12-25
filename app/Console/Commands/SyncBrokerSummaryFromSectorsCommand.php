<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\SectorsApiService;
use Carbon\Carbon;

class SyncBrokerSummaryFromSectorsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Usage examples:
     *   php artisan broker:sync-from-sectors                         # sync semua emiten, kemarin
     *   php artisan broker:sync-from-sectors --date=2026-09-15       # sync semua emiten 1 hari spesifik
     *   php artisan broker:sync-from-sectors --ticker=ACES           # sync 1 emiten, kemarin
     *   php artisan broker:sync-from-sectors --ticker=ACES --start=2026-01-01 --end=2026-09-15
     *   php artisan broker:sync-from-sectors --start=2026-01-01 --end=2026-09-15  # backfill semua emiten
     *   php artisan broker:sync-from-sectors --ticker=ACES --fresh   # hapus data ACES lama dulu
     */
    protected $signature = 'broker:sync-from-sectors
                            {--ticker=    : Kode emiten spesifik (e.g. ACES). Jika kosong, sync semua emiten.}
                            {--date=      : Tanggal spesifik (YYYY-MM-DD). Jika diset, --start/--end diabaikan.}
                            {--start=     : Start date range (YYYY-MM-DD).}
                            {--end=       : End date range (YYYY-MM-DD). Default: hari ini.}
                            {--fresh      : Hapus data lama untuk range yang dipilih sebelum re-fetch.}
                            {--chunk=100  : Jumlah emiten per batch.}';

    protected $description = 'Sync data Broker Summary dari Sectors API ke tabel broker_summaries. Mendukung single-ticker, date range, dan backfill massal.';

    public function handle(SectorsApiService $sectorsApi): int
    {
        $ticker    = strtoupper(trim($this->option('ticker') ?? ''));
        $date      = $this->option('date');
        $fresh     = $this->option('fresh');

        // ── Tentukan date range ─────────────────────────────────────────────────
        if ($date) {
            $start = $date;
            $end   = $date;
        } else {
            $start = $this->option('start') ?: Carbon::yesterday()->toDateString();
            $end   = $this->option('end')   ?: ($this->option('start') ? Carbon::today()->toDateString() : Carbon::yesterday()->toDateString());
        }

        $this->info("=== Broker Summary Sync dari Sectors API ===");
        $this->info("Range  : {$start} → {$end}");
        $this->info("Ticker : " . ($ticker ?: 'SEMUA emiten di master_stocks'));

        // ── Ambil daftar emiten ─────────────────────────────────────────────────
        $query = DB::table('master_stocks')->select('code')->whereNotNull('code')->where('code', '!=', '');
        if ($ticker) {
            $query->where('code', $ticker);
        }
        $emitens = $query->pluck('code')->toArray();

        if (empty($emitens)) {
            $this->error("Tidak ada emiten ditemukan" . ($ticker ? " untuk ticker '{$ticker}'" : '') . ".");
            return self::FAILURE;
        }

        $total    = count($emitens);
        $success  = 0;
        $skipped  = 0;
        $errors   = 0;
        $inserted = 0;

        $this->info("Total emiten: {$total}");
        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% • %message%');
        $bar->start();

        // ── Loop per emiten ─────────────────────────────────────────────────────
        foreach ($emitens as $idx => $code) {
            $bar->setMessage($code);
            $bar->advance();

            try {
                // Hapus data lama jika --fresh
                if ($fresh) {
                    DB::table('broker_summaries')
                        ->where('kode', $code)
                        ->whereBetween('date', [$start, $end])
                        ->delete();
                }

                $rows = $sectorsApi->fetchBrokerSummaryBySymbol($code, $start, $end);

                if (empty($rows)) {
                    $skipped++;
                    continue;
                }

                // Upsert per batch kecil agar tidak OOM
                $now = now()->toDateTimeString();
                foreach (array_chunk($rows, 500) as $batch) {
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
                app(\App\Services\AvenirTerminalFlowService::class)->segarkan((string) $code);

            } catch (\Throwable $e) {
                $errors++;
                Log::error("broker:sync-from-sectors [{$code}] error: " . $e->getMessage());
                $this->newLine();
                $this->warn("  ⚠  {$code}: " . $e->getMessage());
            }

            // Throttle: 500ms setiap 10 emiten agar tidak hammering API
            if (!$ticker && $idx % 10 === 9) {
                usleep(500_000);
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total emiten',           $total],
                ['Sukses (ada data)',       $success],
                ['Skip (tidak ada data)',   $skipped],
                ['Error',                  $errors],
                ['Total rows di-upsert',   number_format($inserted)],
            ]
        );

        if ($errors > 0) {
            $this->warn("Ada {$errors} emiten error. Cek log Laravel untuk detail.");
        }

        $this->info("✅ Sync selesai.");

        // ── Rebuild terminal dataset jika single ticker ─────────────────────────
        if ($ticker && $success > 0) {
            $this->info("Rebuilding terminal dataset untuk {$ticker}...");
            try {
                \Illuminate\Support\Facades\Artisan::call('terminal:build-data', ['--ticker' => $ticker], $this->output);
            } catch (\Throwable $e) {
                $this->warn("terminal:build-data gagal: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
