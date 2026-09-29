<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class RebuildTerminalDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Waktu maksimal eksekusi job (detik) — build data bisa makan 5-10 menit */
    public int $timeout = 600;

    /** Jangan retry jika gagal, biar tidak tumpuk antrian */
    public int $tries = 1;

    public string $triggeredBy;

    public function __construct(string $triggeredBy = 'upload')
    {
        $this->triggeredBy = $triggeredBy;
        // Pakai queue 'default', tidak butuh queue khusus
        $this->onQueue('default');
    }

    public function handle(): void
    {
        Log::info("RebuildTerminalDataJob: mulai rebuild terminal data (trigger: {$this->triggeredBy})");

        try {
            // set_time_limit agar PHP CLI tidak kena timeout OS
            if (function_exists('set_time_limit')) {
                set_time_limit(0);
            }

            Artisan::call('watchlist:calculate');
            Artisan::call('terminal:build-data');

            Log::info('RebuildTerminalDataJob: selesai sukses.');
        } catch (\Throwable $e) {
            Log::error('RebuildTerminalDataJob: gagal — ' . $e->getMessage());
            // Tidak re-throw agar job tidak masuk failed_jobs berulang
        }
    }
}
