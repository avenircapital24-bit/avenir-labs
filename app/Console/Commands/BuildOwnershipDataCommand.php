<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Jobs\ProcessOwnershipCsvJob;

class BuildOwnershipDataCommand extends Command
{
    protected $signature = 'ownership:build {--date= : Tanggal periode (YYYY-MM-DD)} {--snapshot-id= : Gunakan Snapshot ID spesifik} {--force : Paksa generate ulang snapshot baru}';
    protected $description = 'Membangun file JSON ownership_data dan ownership_history (Insider & Grup) dari file Excel KSEI yang ada';

    public function handle(): int
    {
        $this->info("Memulai proses build Ownership Intelligence Data...");

        // 1. Cek ketersediaan folder dan file Excel
        $excelDir = storage_path('app/private/ownership_excel');
        if (!is_dir($excelDir)) {
            @mkdir($excelDir, 0775, true);
        }

        $dailyFiles = glob($excelDir . '/*daily_5pct*') ?: glob($excelDir . '/*lima-persen*') ?: [];
        $typeFiles = glob($excelDir . '/*monthly_type*') ?: glob($excelDir . '/*tipe*') ?: [];
        $classFiles = glob($excelDir . '/*monthly_class*') ?: glob($excelDir . '/*klasifikasi*') ?: [];
        $satuFiles = glob($excelDir . '/*monthly_1pct*') ?: glob($excelDir . '/*satu-persen*') ?: [];

        $this->line("File ditemukan di storage/app/private/ownership_excel:");
        $this->line("- Harian 5%: " . count($dailyFiles) . " file");
        $this->line("- Bulanan Tipe: " . count($typeFiles) . " file");
        $this->line("- Bulanan Klasifikasi: " . count($classFiles) . " file");
        $this->line("- Bulanan 1%: " . count($satuFiles) . " file");

        if (empty($dailyFiles) && empty($typeFiles) && empty($classFiles) && empty($satuFiles)) {
            $this->warn("PERINGATAN: Tidak ada file Excel KSEI yang ditemukan di {$excelDir}.");
            $this->warn("Silakan unggah file Excel melalui menu Admin ( /admin/ownership ) atau letakkan file di folder tersebut.");
        }

        // 2. Ambil snapshot terakhir atau buat snapshot baru
        $periodDate = $this->option('date') ?: date('Y-m-d');
        $force = $this->option('force');
        $explicitId = $this->option('snapshot-id');

        $latestSnapshot = null;
        if ($explicitId) {
            $latestSnapshot = DB::table('ownership_snapshots')->find((int) $explicitId);
        } elseif (!$force) {
            $latestSnapshot = DB::table('ownership_snapshots')
                ->orderBy('period_date', 'desc')
                ->orderBy('id', 'desc')
                ->first();
        }

        if (!$latestSnapshot) {
            $snapshotId = DB::table('ownership_snapshots')->insertGetId([
                'period_date' => $periodDate,
                'snapshot_type' => 'Manual Build',
                'files_summary' => 'Auto-generated via artisan ownership:build',
                'file_path' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->info("Dibuat snapshot baru dengan ID: {$snapshotId}");
        } else {
            $snapshotId = $latestSnapshot->id;
            $this->info("Menggunakan snapshot yang sudah ada dengan ID: {$snapshotId}");
        }

        $dailyParam = !empty($dailyFiles) ? implode('|', array_map(fn($f) => 'ownership_excel/' . basename($f), $dailyFiles)) : null;
        $typeParam = !empty($typeFiles) ? 'ownership_excel/' . basename(end($typeFiles)) : null;
        $classParam = !empty($classFiles) ? 'ownership_excel/' . basename(end($classFiles)) : null;
        $satuParam = !empty($satuFiles) ? 'ownership_excel/' . basename(end($satuFiles)) : null;

        // 3. Eksekusi job pemrosesan secara sinkron
        $this->info("Menjalankan ProcessOwnershipCsvJob untuk Snapshot #{$snapshotId}...");
        
        $job = new ProcessOwnershipCsvJob(
            $snapshotId,
            $dailyParam,
            $typeParam,
            $classParam,
            $satuParam
        );

        $job->handle();

        // 4. Verifikasi hasil output
        $snapUpdated = DB::table('ownership_snapshots')->find($snapshotId);
        if ($snapUpdated && $snapUpdated->file_path && Storage::disk('public')->exists($snapUpdated->file_path)) {
            $histPath = str_replace('ownership_data_', 'ownership_history_', $snapUpdated->file_path);
            $hasHist = Storage::disk('public')->exists($histPath);

            $this->info("SUKSES!");
            $this->line("- Core Data: storage/app/public/" . $snapUpdated->file_path . " (" . number_format(Storage::disk('public')->size($snapUpdated->file_path) / 1024, 2) . " KB)");
            $this->line("- History & Insider Data: storage/app/public/" . $histPath . ($hasHist ? " (" . number_format(Storage::disk('public')->size($histPath) / 1024, 2) . " KB)" : " (TIDAK DITEMUKAN)"));
            return Command::SUCCESS;
        } else {
            $this->error("Gagal membuat data JSON. Periksa log Laravel (storage/logs/laravel.log) untuk detail error.");
            return Command::FAILURE;
        }
    }
}
