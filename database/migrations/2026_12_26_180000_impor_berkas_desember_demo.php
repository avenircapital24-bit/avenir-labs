<?php

use App\Jobs\RebuildTerminalDataJob;
use App\Services\Harga\IsiKisaranDemo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Sekali jalan bersama deploy Demo: membaca berkas bursa Desember yang masih tersimpan di server, kalau ada, supaya
 * candle Desember punya harga buka, tertinggi, dan terendah asli. Hasil per tanggal terlihat di catatan deploy.
 * Hari yang penutupannya beda dari berkas tidak diubah. Di Live dan di komputer lain tidak melakukan apa-apa.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! IsiKisaranDemo::diDemo()) {
            return;
        }
        try {
            Artisan::call('eod:import-stored-files', ['--since' => '2026-12-01', '--tanpa-terminal' => true]);
            $hasil = trim(Artisan::output());
            Log::info('Impor berkas bursa Desember di Demo', ['hasil' => $hasil]);
            echo '  Berkas bursa Desember: '.PHP_EOL.$hasil.PHP_EOL;
            if (str_contains($hasil, 'emiten ditulis') && config('queue.default') !== 'sync') {
                RebuildTerminalDataJob::dispatch('impor_desember_demo')->delay(now()->addMinutes(10));
            }
        } catch (Throwable $e) {
            Log::error('Berkas bursa Desember gagal dibaca: '.$e->getMessage());
            echo '  Berkas bursa Desember gagal dibaca, harga lama tetap: '.class_basename($e).PHP_EOL;
        }
    }

    public function down(): void {}
};
