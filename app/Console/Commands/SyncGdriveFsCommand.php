<?php

namespace App\Console\Commands;

use App\Services\DynamicFinancialStatementService;
use Illuminate\Console\Command;

class SyncGdriveFsCommand extends Command
{
    protected $signature = 'fs:sync-gdrive
        {folder : URL atau ID folder Google Drive publik}
        {--limit=0 : Batas jumlah subfolder emiten yang ditarik (0 = semua)}
        {--ticker= : Filter kode emiten tertentu (opsional, misal BBKP)}
        {--publish : Langsung set status PUBLISHED}';

    protected $description = 'Tarik file FinancialStatement-*.xlsx dari Google Drive publik dan ingest ke skema Dynamic FS (PRD v2.0)';

    public function handle(DynamicFinancialStatementService $service): int
    {
        $folder = (string) $this->argument('folder');
        $limit = (int) $this->option('limit');
        $ticker = strtoupper(trim((string) $this->option('ticker')));
        $publish = (bool) $this->option('publish');

        $outDir = storage_path('app/private/gdrive-xlsx');
        $script = base_path('scripts/sync_gdrive_fs_xlsx.py');

        $cmd = 'python3 ' . escapeshellarg($script)
            . ' ' . escapeshellarg($folder)
            . ' --out ' . escapeshellarg($outDir)
            . ' --limit ' . $limit;

        if ($ticker !== '') {
            $cmd .= ' --ticker ' . escapeshellarg($ticker);
        }

        $this->info('Mengambil daftar & mengunduh file XLSX dari Google Drive...');
        $raw = shell_exec($cmd);
        $res = json_decode((string) $raw, true);

        if (!$res || ($res['status'] ?? '') !== 'ok') {
            $this->error('Gagal sinkronisasi Google Drive.');
            return self::FAILURE;
        }

        $files = array_merge($res['downloaded'] ?? [], $res['skipped'] ?? []);
        $this->info('Subfolder ditemukan: ' . ($res['subfolders_found'] ?? 0) . ' | File siap ingest: ' . count($files) . ' | Gagal unduh: ' . count($res['failed'] ?? []));

        $ok = 0;
        $skip = 0;
        $err = 0;
        foreach ($files as $file) {
            $ing = $service->ingestXlsx($file, basename($file), null, $publish);
            if (($ing['status'] ?? '') === 'ok') {
                $ok++;
                $this->line("  [OK] {$ing['kode']} {$ing['period']} (filing #{$ing['filing_id']})");
            } elseif (($ing['status'] ?? '') === 'exists') {
                $skip++;
            } else {
                $err++;
                $this->warn("  [ERR] " . basename($file) . " — " . ($ing['message'] ?? 'Unknown'));
            }
        }

        $this->info("Selesai: {$ok} baru, {$skip} sudah ada (skip), {$err} error.");
        return self::SUCCESS;
    }
}

