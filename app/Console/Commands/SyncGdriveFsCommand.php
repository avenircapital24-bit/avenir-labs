<?php

namespace App\Console\Commands;

use App\Services\DynamicFinancialStatementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncGdriveFsCommand extends Command
{
    protected $signature = 'fs:sync-gdrive
        {folder : URL atau ID folder Google Drive publik}
        {--limit=0 : Batas jumlah subfolder emiten yang ditarik (0 = semua)}
        {--ticker= : Filter kode emiten tertentu (opsional, misal BBKP)}
        {--publish : Langsung set status PUBLISHED}';

    protected $description = 'Stream & ingest FinancialStatement-*.xlsx langsung dari Google Drive (Google Drive as Storage, 0 MB pemakaian disk server)';

    public function handle(DynamicFinancialStatementService $service): int
    {
        $folder = (string) $this->argument('folder');
        $limit = (int) $this->option('limit');
        $ticker = strtoupper(trim((string) $this->option('ticker')));
        $publish = (bool) $this->option('publish');

        $script = base_path('scripts/sync_gdrive_fs_xlsx.py');

        $cmd = 'python3 -u ' . escapeshellarg($script)
            . ' ' . escapeshellarg($folder)
            . ' --stream-list'
            . ' --limit ' . $limit;

        if ($ticker !== '') {
            $cmd .= ' --ticker ' . escapeshellarg($ticker);
        }

        $this->info('Memulai streaming daftar & ingest dari Google Drive (Mode Storage Eksternal / 0 MB Disk)...');

        // Pre-load daftar storage_uri Google Drive yang sudah ada di database agar tidak perlu unduh ulang
        $existingUris = DB::table('fs_source_documents')
            ->where('storage_uri', 'LIKE', 'https://drive.google.com/%')
            ->pluck('storage_uri')
            ->flip()
            ->all();

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($process)) {
            $this->error('Gagal menjalankan skrip Python sync_gdrive_fs_xlsx.py.');
            return self::FAILURE;
        }

        fclose($pipes[0]);

        $ok = 0;
        $skip = 0;
        $err = 0;
        $totalSeen = 0;

        while (($line = fgets($pipes[1])) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $item = json_decode($line, true);
            if (!is_array($item)) {
                continue;
            }

            $type = $item['type'] ?? '';
            if ($type === 'meta') {
                $this->info('Subfolder ditemukan: ' . ($item['subfolders'] ?? 0));
                continue;
            }

            if ($type === 'error') {
                $err++;
                $this->warn('  [FOLDER ERR] ' . ($item['folder'] ?? '') . ' — ' . ($item['message'] ?? 'Unknown'));
                continue;
            }

            if ($type !== 'file') {
                continue;
            }

            $totalSeen++;
            $fid = $item['id'] ?? '';
            $fname = $item['name'] ?? '';
            $gdriveUrl = $item['url'] ?? "https://drive.google.com/uc?export=download&id={$fid}";

            if (isset($existingUris[$gdriveUrl])) {
                $skip++;
                continue;
            }

            $tmpPath = sys_get_temp_dir() . '/fs_gdrive_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $fid) . '.xlsx';

            try {
                usleep(250_000); // Jeda ringan agar tidak kena limit HTTP 503 dari Google Drive
                $resp = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36',
                ])->timeout(60)->retry(3, 1500)->get($gdriveUrl);

                if (!$resp->successful()) {
                    $err++;
                    $this->warn("  [DL ERR] {$fname} — HTTP " . $resp->status());
                    continue;
                }

                $body = $resp->body();
                if (strlen($body) < 1024 || substr($body, 0, 2) !== 'PK') {
                    $err++;
                    $this->warn("  [DL ERR] {$fname} — Bukan file XLSX valid / terhalang HTML");
                    continue;
                }

                file_put_contents($tmpPath, $body);
                unset($body);

                $ing = $service->ingestXlsx($tmpPath, $fname, null, $publish, $gdriveUrl);

                if (($ing['status'] ?? '') === 'ok') {
                    $ok++;
                    $existingUris[$gdriveUrl] = true;
                    $this->line("  [OK #{$ok}] {$ing['kode']} {$ing['period']} (filing #{$ing['filing_id']})");
                } elseif (($ing['status'] ?? '') === 'exists') {
                    $skip++;
                    $existingUris[$gdriveUrl] = true;
                } else {
                    $err++;
                    $this->warn("  [ERR] {$fname} — " . ($ing['message'] ?? 'Unknown'));
                }
            } catch (\Throwable $e) {
                $err++;
                $this->warn("  [ERR] {$fname} — " . $e->getMessage());
            } finally {
                if (file_exists($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }

        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 && trim((string) $stderr) !== '') {
            $this->warn('Python stderr: ' . trim($stderr));
        }

        $this->info("Selesai: {$ok} baru, {$skip} sudah ada (skip), {$err} error (Total terdeteksi: {$totalSeen}).");
        return self::SUCCESS;
    }
}
