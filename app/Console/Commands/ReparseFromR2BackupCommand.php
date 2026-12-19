<?php

namespace App\Console\Commands;

use App\Services\IdxFinancialParserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class ReparseFromR2BackupCommand extends Command
{
    protected $signature = 'financials:reparse-from-r2
                            {--ticker=* : Filter ticker spesifik (mis: --ticker=BANK --ticker=ASRM)}
                            {--anomalies : Otomatis pilih emiten dengan revenue NULL/<=0 pada tahun >= 2024}
                            {--dry-run : Simulasi tanpa menulis ke database}';

    protected $description = 'Tarik file laporan keuangan dari arsip Cloudflare R2 dan re-parse dengan parse_idx_xbrl.py terbaru';

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '1024M');

        $tickers = array_values(array_unique(array_filter(array_map(
            fn ($t) => strtoupper(trim((string) $t)),
            (array) $this->option('ticker')
        ))));

        if ($this->option('anomalies') && empty($tickers)) {
            $tickers = DB::table('emiten_financials')
                ->where('year', '>=', 2024)
                ->where(function ($q) {
                    $q->whereNull('revenue')->orWhere('revenue', '<=', 0);
                })
                ->distinct()
                ->orderBy('kode')
                ->pluck('kode')
                ->map(fn ($k) => strtoupper(trim((string) $k)))
                ->toArray();
        }

        if (empty($tickers)) {
            $this->error('Tentukan minimal satu --ticker=KODE atau gunakan --anomalies.');
            return self::FAILURE;
        }

        $this->info('Target tickers (' . count($tickers) . '): ' . implode(', ', $tickers));

        $uploads = DB::table('financial_ratio_uploads')
            ->where('status', 'completed')
            ->whereIn('upload_type', ['laporan_keuangan', 'auto', 'idx_xbrl'])
            ->where(function ($q) use ($tickers) {
                foreach ($tickers as $t) {
                    $q->orWhere('filename', 'LIKE', "%-{$t}.xlsx")
                      ->orWhere('filename', 'LIKE', "%-{$t}.zip");
                }
            })
            ->orderBy('id', 'asc')
            ->get(['id', 'filename', 'file_path']);

        if ($uploads->isEmpty()) {
            $this->warn('Tidak ada record di financial_ratio_uploads untuk ticker tersebut.');
            return self::SUCCESS;
        }

        $this->info("Ditemukan {$uploads->count()} record upload di database.");

        $localDir = storage_path('app/private/financial-ratios-uploads');
        $tempDir = storage_path('app/private/r2_reparse_tmp_' . time());
        @mkdir($tempDir, 0775, true);

        $neededBasenames = [];
        $readyFiles = [];

        foreach ($uploads as $u) {
            $base = basename((string) $u->file_path);
            $localPath = $localDir . '/' . $base;
            if (is_file($localPath)) {
                $readyFiles[$u->id] = ['path' => $localPath, 'filename' => $u->filename, 'cleanup' => false];
            } else {
                $neededBasenames[$base][] = $u;
            }
        }

        if (!empty($neededBasenames)) {
            $this->info('Mengunduh & mengekstrak ' . count($neededBasenames) . ' file dari arsip R2...');
            $r2Archives = Storage::disk('s3')->allFiles('backups/financial-uploads');

            foreach ($r2Archives as $archiveKey) {
                if (empty($neededBasenames)) {
                    break;
                }
                if (!str_ends_with(strtolower($archiveKey), '.zip')) {
                    continue;
                }

                $this->line("Memeriksa arsip R2: {$archiveKey}");
                $tmpZip = $tempDir . '/' . basename($archiveKey);

                $stream = Storage::disk('s3')->readStream($archiveKey);
                if (!$stream) {
                    $this->warn("Gagal membaca stream {$archiveKey}");
                    continue;
                }
                $out = fopen($tmpZip, 'wb');
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);

                $zip = new ZipArchive();
                if ($zip->open($tmpZip) === true) {
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = $zip->getNameIndex($i);
                        $entryBase = basename((string) $entryName);
                        if (isset($neededBasenames[$entryBase])) {
                            $destPath = $tempDir . '/' . $entryBase;
                            $entryStream = $zip->getStream($entryName);
                            if ($entryStream) {
                                $destOut = fopen($destPath, 'wb');
                                stream_copy_to_stream($entryStream, $destOut);
                                fclose($destOut);
                                fclose($entryStream);

                                foreach ($neededBasenames[$entryBase] as $u) {
                                    $readyFiles[$u->id] = [
                                        'path' => $destPath,
                                        'filename' => $u->filename,
                                        'cleanup' => true,
                                    ];
                                }
                                unset($neededBasenames[$entryBase]);
                            }
                        }
                    }
                    $zip->close();
                }

                @unlink($tmpZip);
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $parser = new IdxFinancialParserService();
        $ok = 0;
        $fail = 0;

        foreach ($readyFiles as $item) {
            if ($dryRun) {
                $this->line("[DRY-RUN] Siap re-parse: {$item['filename']} ({$item['path']})");
                $ok++;
                continue;
            }

            try {
                $res = $parser->parseAndStore($item['path'], $item['filename']);
                if (($res['status'] ?? '') === 'success') {
                    $ok++;
                    $this->line("[OK] {$item['filename']} -> {$res['ticker']} {$res['year']} {$res['quarter']}");
                } else {
                    $fail++;
                    $this->warn("[FAIL] {$item['filename']}: " . ($res['message'] ?? 'Unknown error'));
                }
            } catch (\Throwable $e) {
                $fail++;
                $this->warn("[FAIL] {$item['filename']}: " . $e->getMessage());
            }
        }

        // Bersihkan folder sementara
        foreach (glob($tempDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tempDir);

        $missingCount = count($neededBasenames);
        $this->info("Selesai! Berhasil: {$ok}, Gagal: {$fail}, Tidak ditemukan di R2: {$missingCount}");

        return self::SUCCESS;
    }
}
