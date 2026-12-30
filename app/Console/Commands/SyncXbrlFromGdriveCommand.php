<?php

namespace App\Console\Commands;

use App\Services\IdxFinancialParserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class SyncXbrlFromGdriveCommand extends Command
{
    protected $signature = 'terminal:sync-xbrl-gdrive
        {--folder-id=1TkEk-L7fojL1fObJ6SyT9JptbfLLJqvF : ID folder Google Drive arsip XBRL}
        {--api-key= : Google Drive API Key (opsional jika sudah di env GOOGLE_DRIVE_API_KEY)}
        {--local-dir= : Alternatif path folder lokal jika sudah di-download manual}
        {--years=2025,2026 : Tahun laporan yang diambil (dipisah koma)}
        {--ticker= : Hanya proses ticker tertentu (pisahkan koma untuk banyak)}
        {--only-empty : Hanya proses ticker yang rev_segments-nya masih kosong/[] di tahun target}
        {--build : Jalankan terminal:build-data setelah selesai}';

    protected $description = 'Sinkronisasi & reparse file Excel XBRL IDX dari Google Drive (atau folder lokal) untuk melengkapi rev_segments dan data fundamental';

    public function handle(): int
    {
        $folderId = trim((string) $this->option('folder-id'));
        $apiKey = trim((string) ($this->option('api-key') ?: \App\Services\KunciApi::nilai('gdrive')));
        $localDir = trim((string) $this->option('local-dir'));
        $yearsRaw = trim((string) $this->option('years'));
        $tickerOpt = strtoupper(trim((string) $this->option('ticker')));
        $onlyEmpty = (bool) $this->option('only-empty');

        if ($localDir === '' && $apiKey === '') {
            $this->error('Harap isi --api-key=... (atau set GOOGLE_DRIVE_API_KEY di .env), atau gunakan --local-dir=/path/ke/folder.');
            return self::FAILURE;
        }

        $years = array_values(array_filter(array_map('intval', explode(',', $yearsRaw))));
        if (empty($years)) {
            $years = [2025, 2026];
        }

        $targetTickers = [];
        if ($tickerOpt !== '') {
            $targetTickers = array_values(array_filter(array_map('trim', explode(',', $tickerOpt))));
        } elseif ($onlyEmpty) {
            $targetTickers = DB::table('emiten_financials')
                ->whereIn('year', $years)
                ->whereRaw("(rev_segments IS NULL OR CAST(rev_segments AS CHAR) = '' OR CAST(rev_segments AS CHAR) = '[]' OR CAST(rev_segments AS CHAR) = 'null')")
                ->distinct()
                ->orderBy('kode')
                ->pluck('kode')
                ->map(fn($t) => strtoupper(trim((string) $t)))
                ->filter()
                ->values()
                ->all();

            if (empty($targetTickers)) {
                $this->info('Semua emiten pada tahun ' . implode(',', $years) . ' sudah memiliki rev_segments.');
                return self::SUCCESS;
            }
            $this->info('Ditemukan ' . count($targetTickers) . ' emiten dengan rev_segments kosong pada tahun ' . implode(',', $years) . '.');
        }

        $tmpOutDir = sys_get_temp_dir() . '/xbrl_gdrive_' . getmypid();
        $scriptPath = base_path('scripts/sync_xbrl_from_gdrive.py');
        $pythonBin = str_starts_with(strtoupper(PHP_OS), 'WIN') ? 'python' : 'python3';

        $cmd = [
            $pythonBin,
            $scriptPath,
            '--folder-id=' . $folderId,
            '--out-dir=' . $tmpOutDir,
            '--years=' . implode(',', $years),
        ];
        if ($localDir !== '') {
            $cmd[] = '--local-dir=' . $localDir;
        }
        if (!empty($targetTickers)) {
            $cmd[] = '--tickers=' . implode(',', $targetTickers);
        }

        $this->info('Mengambil daftar & mengunduh file XBRL...');
        // Lewat lingkungan, bukan argumen: baris perintah tampil di daftar proses dan ikut di pesan galat batas waktu
        $process = new Process($cmd, null, $localDir === '' ? ['GOOGLE_DRIVE_API_KEY' => $apiKey] : null);
        $process->setTimeout(1800);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error('Gagal menjalankan sync_xbrl_from_gdrive.py: ' . \App\Services\KunciApi::untukLog($process->getErrorOutput() ?: $process->getOutput(), $apiKey));
            return self::FAILURE;
        }

        $payload = json_decode($process->getOutput(), true);
        if (!is_array($payload) || ($payload['status'] ?? '') !== 'ok') {
            $this->error('Respon tidak valid: ' . \App\Services\KunciApi::untukLog((string) ($payload['error'] ?? $process->getOutput()), $apiKey));
            return self::FAILURE;
        }

        $files = $payload['files'] ?? [];
        if (empty($files)) {
            $this->warn('Tidak ada file XBRL yang cocok ditemukan.');
            return self::SUCCESS;
        }

        $this->info('Ditemukan ' . count($files) . ' file. Memulai parsing ke database...');
        $parser = new IdxFinancialParserService();
        $bar = $this->output->createProgressBar(count($files));
        $bar->start();

        $ok = 0;
        $fail = 0;
        foreach ($files as $item) {
            $path = $item['path'] ?? '';
            $fn = $item['filename'] ?? basename($path);
            $isTemp = !empty($item['temp']);

            if ($path !== '' && is_file($path)) {
                try {
                    $res = $parser->parseAndStore($path, $fn);
                    if (($res['status'] ?? '') === 'success') {
                        $ok++;
                    } else {
                        $fail++;
                    }
                } catch (\Throwable $e) {
                    $fail++;
                }
                if ($isTemp) {
                    @unlink($path);
                }
            } else {
                $fail++;
            }
            $bar->advance();
        }
        $bar->finish();
        @rmdir($tmpOutDir);

        $this->newLine(2);
        $this->info("Selesai parsing! Berhasil: {$ok}, Gagal: {$fail}.");

        if ($this->option('build') && $ok > 0) {
            $this->info('Menjalankan terminal:build-data...');
            $this->call('terminal:build-data');
        }

        return self::SUCCESS;
    }
}
