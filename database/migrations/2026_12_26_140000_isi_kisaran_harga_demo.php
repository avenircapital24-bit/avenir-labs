<?php

use App\Jobs\RebuildTerminalDataJob;
use App\Services\Harga\IsiKisaranDemo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Sekali jalan bersama deploy Demo. Di Live dan di komputer lain tidak melakukan apa-apa.
 * Kegagalan di sini dicatat saja, tidak menghentikan deploy.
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
            $hasil = app(IsiKisaranDemo::class)->jalankan();
            Log::info('Kisaran harga Demo diisi dari salinan bursa', $hasil);
            echo '  Kisaran harga Demo: '.json_encode($hasil).PHP_EOL;   // terlihat di catatan deploy
            // Berkas data Terminal disusun ulang di antrean, sesudah deploy selesai. Tanpa antrean, jadwal 19.00 yang menyusunnya.
            if ($hasil['diisi'] > 0 && config('queue.default') !== 'sync') {
                RebuildTerminalDataJob::dispatch('isi_kisaran_demo')->delay(now()->addMinutes(10));
            }
        } catch (Throwable $e) {
            Log::error('Kisaran harga Demo gagal diisi: '.$e->getMessage());
            echo '  Kisaran harga Demo gagal diisi, angka lama tetap: '.class_basename($e).PHP_EOL;
        }
    }

    public function down(): void
    {
        if (IsiKisaranDemo::diDemo()) {
            app(IsiKisaranDemo::class)->batalkan();
        }
    }
};
