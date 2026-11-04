<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BackupFinancialUploadsToR2Command extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'backup:financial-uploads-to-r2 
                            {--days=3 : Umur minimal file (hari) sebelum di-zip dan di-backup ke Cloudflare R2}
                            {--keep-local : Jangan hapus file fisik lokal setelah backup ke R2 berhasil}
                            {--dry-run : Simulasi tanpa membuat zip atau menghapus file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mengarsipkan file upload rasio keuangan yang sudah diproses ke dalam zip lalu membackupnya ke Cloudflare R2 (S3)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $keepLocal = (bool) $this->option('keep-local');
        $dryRun = (bool) $this->option('dry-run');

        $uploadDir = storage_path('app/private/financial-ratios-uploads');
        if (!file_exists($uploadDir)) {
            $this->info("Direktori {$uploadDir} tidak ditemukan. Tidak ada file yang diproses.");
            return self::SUCCESS;
        }

        $this->info("Memeriksa file upload di {$uploadDir} yang berumur > {$days} hari...");

        $thresholdTimestamp = time() - ($days * 86400);
        $filesToBackup = [];
        $totalBytes = 0;

        $iterator = new \DirectoryIterator($uploadDir);
        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot() || $fileInfo->isDir()) {
                continue;
            }

            if ($fileInfo->getMTime() < $thresholdTimestamp) {
                $filesToBackup[] = $fileInfo->getPathname();
                $totalBytes += $fileInfo->getSize();
            }
        }

        $count = count($filesToBackup);
        if ($count === 0) {
            $this->info("Tidak ada file yang memenuhi kriteria umur > {$days} hari.");
            return self::SUCCESS;
        }

        $formattedSize = round($totalBytes / (1024 * 1024), 2);
        $this->info("Ditemukan {$count} file ({$formattedSize} MB) siap diarsipkan dan dibackup ke R2.");

        if ($dryRun) {
            $this->warn("[DRY-RUN] Melewati proses pembuatan zip dan upload ke R2.");
            return self::SUCCESS;
        }

        // 1. Buat Arsip ZIP
        $timestamp = date('Y-m-d_His');
        $zipFilename = "financial_uploads_backup_{$timestamp}.zip";
        $tempZipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zipFilename;

        $zip = new ZipArchive();
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Gagal membuat arsip ZIP di {$tempZipPath}");
            Log::error("BackupFinancialUploadsToR2: Gagal membuat zip di {$tempZipPath}");
            return self::FAILURE;
        }

        $this->output->progressStart($count);
        foreach ($filesToBackup as $filePath) {
            $zip->addFile($filePath, basename($filePath));
            $this->output->progressAdvance();
        }
        $zip->close();
        $this->output->progressFinish();

        $zipSize = file_exists($tempZipPath) ? filesize($tempZipPath) : 0;
        $zipSizeMB = round($zipSize / (1024 * 1024), 2);
        $this->info("File zip berhasil dibuat: {$zipFilename} ({$zipSizeMB} MB).");

        // 2. Upload ke Cloudflare R2 (S3 Disk)
        $r2TargetDirectory = 'backups/financial-uploads';
        $r2TargetPath = "{$r2TargetDirectory}/{$zipFilename}";

        $this->info("Mengunggah arsip ke Cloudflare R2: {$r2TargetPath}...");

        try {
            $s3Disk = Storage::disk('s3');
            $stream = fopen($tempZipPath, 'r+');
            $uploaded = $s3Disk->put($r2TargetPath, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            if (!$uploaded || !$s3Disk->exists($r2TargetPath)) {
                throw new \Exception("Verifikasi keberadaan file di Cloudflare R2 gagal.");
            }

            $this->info("✅ Sukses mengunggah arsip ke Cloudflare R2 ({$r2TargetPath})!");
            Log::info("BackupFinancialUploadsToR2: Berhasil backup {$count} file ({$zipSizeMB} MB) ke R2: {$r2TargetPath}");

        } catch (\Exception $e) {
            $this->error("❌ Gagal upload ke Cloudflare R2: " . $e->getMessage());
            Log::error("BackupFinancialUploadsToR2: Upload error: " . $e->getMessage());
            if (file_exists($tempZipPath)) {
                @unlink($tempZipPath);
            }
            return self::FAILURE;
        }

        // Hapus file temporary zip
        if (file_exists($tempZipPath)) {
            @unlink($tempZipPath);
        }

        // 3. Bersihkan file lokal yang telah dibackup jika tidak di-keep
        if (!$keepLocal) {
            $this->info("Membersihkan {$count} file fisik lokal dari server untuk menghemat storage...");
            $deletedCount = 0;
            foreach ($filesToBackup as $filePath) {
                if (@unlink($filePath)) {
                    $deletedCount++;
                }
            }
            $this->info("✅ Berhasil membersihkan {$deletedCount} file lokal. Ruang disk server berhasil dihemat ~{$formattedSize} MB.");
            Log::info("BackupFinancialUploadsToR2: Berhasil menghapus {$deletedCount} file lokal setelah backup aman di R2.");
        } else {
            $this->info("Opsi --keep-local aktif. File fisik lokal tetap dipertahankan.");
        }

        return self::SUCCESS;
    }
}

