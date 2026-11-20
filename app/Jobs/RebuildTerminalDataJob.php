<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class RebuildTerminalDataJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Waktu maksimal eksekusi job (detik) — build data bisa makan 5-10 menit */
    public int $timeout = 600;

    /** Jangan retry jika gagal, biar tidak tumpuk antrian */
    public int $tries = 1;

    /** Durasi lock unik (detik) agar upload bertubi-tubi tidak menumpuk job duplikat */
    public int $uniqueFor = 180;

    public string $triggeredBy;
    public ?string $ticker;

    public function uniqueId(): string
    {
        return $this->ticker ? "rebuild_terminal_{$this->ticker}" : "rebuild_terminal_global";
    }

    public function __construct(string $triggeredBy = 'upload', ?string $ticker = null)
    {
        $this->triggeredBy = $triggeredBy;
        $this->ticker = $ticker ? strtoupper(trim($ticker)) : null;

        // Auto-extract ticker if triggeredBy like sectors_sync_BBCA
        if (!$this->ticker && str_starts_with($triggeredBy, 'sectors_sync_') && $triggeredBy !== 'sectors_sync_batch') {
            $candidate = str_replace('sectors_sync_', '', $triggeredBy);
            if (strlen($candidate) >= 4 && strlen($candidate) <= 6 && ctype_alpha($candidate)) {
                $this->ticker = strtoupper($candidate);
            }
        }

        // Pakai queue 'default', tidak butuh queue khusus
        $this->onQueue('default');
    }

    public function handle(): void
    {
        Log::info("RebuildTerminalDataJob: mulai rebuild terminal data (trigger: {$this->triggeredBy}" . ($this->ticker ? ", ticker: {$this->ticker}" : "") . ")");

        try {
            // set_time_limit agar PHP CLI tidak kena timeout OS
            if (function_exists('set_time_limit')) {
                set_time_limit(0);
            }

            // Jika trigger adalah upload laporan keuangan/sync ticker spesifik, JANGAN jalankan watchlist:calculate
            // dan HANYA rebuild terminal data untuk ticker bersangkutan agar cepat & hemat memori.
            if ($this->ticker) {
                Artisan::call('terminal:build-data', [
                    '--ticker' => $this->ticker,
                ]);
            } else {
                // Untuk trigger batch atau upload ringkasan saham massal:
                // Hanya jalankan watchlist jika dipicu upload harga pasar (ringkasan_saham_upload / eod)
                if (in_array($this->triggeredBy, ['ringkasan_saham_upload', 'eod_upload', 'foreign_flow_upload'])) {
                    Artisan::call('watchlist:calculate');
                }
                Artisan::call('terminal:build-data');
            }

            Log::info("RebuildTerminalDataJob: selesai sukses (trigger: {$this->triggeredBy}).");
        } catch (\Throwable $e) {
            Log::error('RebuildTerminalDataJob: gagal — ' . $e->getMessage());
            // Tidak re-throw agar job tidak masuk failed_jobs berulang
        }
    }
}
