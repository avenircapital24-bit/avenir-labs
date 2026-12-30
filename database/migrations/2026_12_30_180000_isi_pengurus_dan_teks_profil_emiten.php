<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mengisi profil emiten dari database/data/profil-emiten.json waktu pemasangan, supaya tidak perlu perintah tangan.
 * Mundur: php artisan migrate:rollback --path=database/migrations/2026_12_30_180000_isi_pengurus_dan_teks_profil_emiten.php
 * memasang lagi isi sebelumnya dari arsipnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->impor(database_path('data/profil-emiten.json'));
    }

    public function down(): void
    {
        $berkas = tempnam(sys_get_temp_dir(), 'profil');
        file_put_contents($berkas, gzdecode(file_get_contents(database_path('data/profil-emiten-2026-12-30-isian-baku.json.gz'))));
        $this->impor($berkas);
        unlink($berkas);
    }

    private function impor(string $berkas): void
    {
        // Basis data uji dan pemasangan baru belum punya daftar saham, jadi tidak ada yang bisa diisi.
        if (!DB::table('master_stocks')->exists()) {
            return;
        }
        Artisan::call('emiten:impor-profil', ['berkas' => $berkas, '--simpan' => true]);
        $baris = array_filter(array_map('trim', explode("\n", Artisan::output())));
        Log::info('Profil emiten: '.end($baris), array_values(array_filter($baris, fn ($b) => str_contains($b, 'dilewati:'))));
    }
};
