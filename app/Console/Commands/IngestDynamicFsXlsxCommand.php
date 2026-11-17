<?php

namespace App\Console\Commands;

use App\Services\DynamicFinancialStatementService;
use Illuminate\Console\Command;

class IngestDynamicFsXlsxCommand extends Command
{
    protected $signature = 'fs:ingest {path : Path absolut ke file XLSX atau direktori} {--publish : Langsung set status PUBLISHED}';

    protected $description = 'Ingest file XLSX laporan keuangan resmi IDX ke skema Dynamic Financial Statements (PRD v2.0)';

    public function handle(DynamicFinancialStatementService $service): int
    {
        $path = $this->argument('path');
        $publish = (bool)$this->option('publish');

        $files = is_dir($path) ? glob(rtrim($path, '/') . '/*.xlsx') : [$path];
        if (empty($files)) {
            $this->error("Tidak ada file XLSX ditemukan di: {$path}");
            return self::FAILURE;
        }

        foreach ($files as $file) {
            $res = $service->ingestXlsx($file, basename($file), null, $publish);
            if (($res['status'] ?? '') === 'ok') {
                $this->info("[OK] {$res['kode']} {$res['period']} (filing #{$res['filing_id']}, status={$res['filing_status']})");
            } elseif (($res['status'] ?? '') === 'exists') {
                $this->line("[SKIP] {$file} — {$res['message']}");
            } else {
                $this->error("[ERR] {$file} — " . ($res['message'] ?? 'Unknown error'));
            }
        }

        return self::SUCCESS;
    }
}

