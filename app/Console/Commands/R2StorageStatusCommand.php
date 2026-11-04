<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class R2StorageStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'r2:status 
                            {--raw : Format teks ringkas untuk script bash/cron report}
                            {--json : Format output JSON}
                            {--quota=10 : Batas kuota penyimpanan dalam GB (default 10 GB standard Cloudflare R2 tier)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menghitung total pemakaian objek, ukuran, dan sisa kapasitas penyimpanan Cloudflare R2';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $quotaGB = (float) $this->option('quota');
        $quotaBytes = $quotaGB * 1024 * 1024 * 1024;

        try {
            $s3Disk = Storage::disk('s3');
            $s3Client = $s3Disk->getClient();
            $bucket = config('filesystems.disks.s3.bucket');

            $totalBytes = 0;
            $objectCount = 0;
            $isTruncated = true;
            $continuationToken = null;

            while ($isTruncated) {
                $params = ['Bucket' => $bucket];
                if ($continuationToken) {
                    $params['ContinuationToken'] = $continuationToken;
                }

                $response = $s3Client->listObjectsV2($params);
                if (isset($response['Contents'])) {
                    foreach ($response['Contents'] as $object) {
                        $totalBytes += (int) $object['Size'];
                        $objectCount++;
                    }
                }

                $isTruncated = (bool) ($response['IsTruncated'] ?? false);
                $continuationToken = $response['NextContinuationToken'] ?? null;
            }

            $usedMB = round($totalBytes / (1024 * 1024), 2);
            $usedGB = round($totalBytes / (1024 * 1024 * 1024), 2);
            $freeBytes = max(0, $quotaBytes - $totalBytes);
            $freeGB = round($freeBytes / (1024 * 1024 * 1024), 2);
            $percentUsed = $quotaBytes > 0 ? round(($totalBytes / $quotaBytes) * 100, 1) : 0;

            if ($this->option('json')) {
                $this->line(json_encode([
                    'bucket'        => $bucket,
                    'total_objects' => $objectCount,
                    'used_bytes'    => $totalBytes,
                    'used_mb'       => $usedMB,
                    'used_gb'       => $usedGB,
                    'quota_gb'      => $quotaGB,
                    'free_gb'       => $freeGB,
                    'percent_used'  => $percentUsed,
                ], JSON_PRETTY_PRINT));
                return self::SUCCESS;
            }

            if ($this->option('raw')) {
                // Format compact untuk dibaca bash script Telegram: "383.26 MB|9.63 GB|10 GB|228"
                $this->line("{$usedMB} MB|{$freeGB} GB|{$quotaGB} GB|{$objectCount}|{$percentUsed}%");
                return self::SUCCESS;
            }

            $this->info("=== STATUS PENYIMPANAN CLOUDFLARE R2 ===");
            $this->table(
                ['Parameter', 'Nilai'],
                [
                    ['Bucket', $bucket],
                    ['Total File / Objek', number_format($objectCount, 0, ',', '.') . ' objek'],
                    ['Kapasitas Terpakai', "{$usedMB} MB ({$usedGB} GB)"],
                    ['Estimasi Kuota', "{$quotaGB} GB"],
                    ['Sisa Ruang Penyimpanan', "{$freeGB} GB ({$percentUsed}% terpakai)"],
                ]
            );

            return self::SUCCESS;

        } catch (\Exception $e) {
            $this->error("Gagal memeriksa status Cloudflare R2: " . $e->getMessage());
            return self::FAILURE;
        }
    }
}

