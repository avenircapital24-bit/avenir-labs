<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Services\IdxFinancialParserService;

class ReparseFinancialsUnconvertedCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'financials:reparse-unconverted 
                            {--ticker= : Filter ticker spesifik (contoh: --ticker=AADI)}
                            {--limit= : Batasi jumlah file yang diproses}
                            {--dry-run : Simulasi parsing tanpa menyimpan ke database}
                            {--force : Paksa proses semua file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reparse uploaded financial statements from storage to emiten_financials as-is (unconverted, preserving original currency USD/IDR)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $ticker = strtoupper(trim((string)$this->option('ticker')));
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;
        $dryRun = (bool)$this->option('dry-run');

        $this->info("==========================================================");
        $this->info("   REPARSE FINANCIALS (AS-IS UNCONVERTED CURRENCY)       ");
        $this->info("==========================================================");
        $this->info("Ticker Filter : " . ($ticker ?: 'SEMUA EMITEN'));
        $this->info("Mode          : " . ($dryRun ? 'DRY RUN (Simulasi)' : 'LIVE DATABASE UPDATE'));
        if ($limit) {
            $this->info("Limit         : {$limit} files");
        }
        $this->info("Waktu Mulai   : " . now()->format('Y-m-d H:i:s'));
        $this->info("----------------------------------------------------------\n");

        $query = DB::table('financial_ratio_uploads')
            ->where('status', 'completed')
            ->whereIn('upload_type', ['laporan_keuangan', 'auto', 'idx_xbrl'])
            ->orderBy('id', 'asc');

        if ($ticker) {
            $query->where('filename', 'LIKE', "%-{$ticker}.xlsx");
        }

        if ($limit) {
            $query->limit($limit);
        }

        $totalFiles = $query->count();
        if ($totalFiles === 0) {
            $this->warn("Tidak ditemukan file laporan keuangan di tabel financial_ratio_uploads untuk filter ini.");
            return 0;
        }

        $this->info("Ditemukan {$totalFiles} file untuk diproses.\n");

        $parser = new IdxFinancialParserService();
        $processed = 0;
        $success = 0;
        $failed = 0;
        $missing = 0;

        $uploads = $query->get();

        foreach ($uploads as $upload) {
            $processed++;
            $filename = $upload->filename;
            $relPath = $upload->file_path;

            // Resolusi path fisik file di disk
            $fullPath = null;
            $candidates = [
                Storage::disk('local')->path($relPath),
                storage_path('app/private/' . $relPath),
                storage_path('app/' . $relPath),
                storage_path('app/public/' . $relPath),
            ];

            foreach ($candidates as $cand) {
                if (file_exists($cand)) {
                    $fullPath = $cand;
                    break;
                }
            }

            if (!$fullPath) {
                $missing++;
                $this->error("[{$processed}/{$totalFiles}] MISSING FILE: {$filename} (Path: {$relPath})");
                continue;
            }

            if ($dryRun) {
                $this->line("[{$processed}/{$totalFiles}] DRY-RUN: {$filename} ditemukan di {$fullPath}");
                $success++;
                continue;
            }

            try {
                $res = $parser->parseAndStore($fullPath, $filename);

                if (isset($res['status']) && $res['status'] === 'success') {
                    $success++;
                    $tkr = $res['ticker'] ?? $ticker;
                    $y = $res['year'] ?? '';
                    $q = $res['quarter'] ?? '';
                    $curr = $res['data']['currency'] ?? 'IDR';

                    $this->info("[{$processed}/{$totalFiles}] SUCCESS: {$filename} -> {$tkr} ({$y} {$q}) [Currency: {$curr}]");

                    // Invalidate cache
                    if ($tkr) {
                        Cache::forget("emiten_financials_{$tkr}");
                        Cache::forget("emiten_financials_{$tkr}_USD");
                        Cache::forget("emiten_financials_{$tkr}_IDR");
                    }
                } else {
                    $failed++;
                    $msg = $res['message'] ?? 'Unknown parsing error';
                    $this->warn("[{$processed}/{$totalFiles}] FAILED: {$filename} -> {$msg}");
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->error("[{$processed}/{$totalFiles}] ERROR: {$filename} -> " . $e->getMessage());
                Log::error("financials:reparse-unconverted error on {$filename}: " . $e->getMessage());
            }

            // Sleep sejenak setiap 50 file agar resource CPU/I-O server tetap stabil
            if ($processed % 50 === 0) {
                usleep(50000); // 50ms pause
            }
        }

        $this->info("\n==========================================================");
        $this->info("   SELESAI DIPROSES                                       ");
        $this->info("==========================================================");
        $this->info("Total File : {$processed}");
        $this->info("Sukses     : {$success}");
        $this->info("Gagal      : {$failed}");
        $this->info("File Hilang: {$missing}");
        $this->info("Waktu      : " . now()->format('Y-m-d H:i:s'));
        $this->info("==========================================================\n");

        return 0;
    }
}

