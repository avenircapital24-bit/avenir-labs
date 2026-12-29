<?php

namespace App\Console\Commands;

use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Console\Command;

class IsiLaporanKeuanganCommand extends Command
{
    protected $signature = 'fs:isi
        {--detik=240 : Lama kerja paling banyak, sisanya dilanjutkan putaran berikutnya}
        {--kode= : Hanya satu emiten}
        {--daftar : Kumpulkan lagi daftar file sekarang, tidak menunggu 20 jam}
        {--status : Tampilkan jumlah laporan dan antreannya saja, tidak mengubah apa pun}';

    protected $description = 'Isi laporan keuangan menu Finansial Terminal dari file xlsx IDX yang sudah ada (unggahan admin, arsip R2, arsip Google Drive). Aman diulang.';

    public function handle(PengisiLaporan $pengisi): int
    {
        if (!$pengisi->tersedia()) {
            $this->warn('Tabel laporan keuangan belum ada, jalankan php artisan migrate dulu.');

            return self::SUCCESS;
        }
        if ($this->option('status')) {
            $this->info('Keadaan: ' . json_encode($pengisi->ringkas(strtoupper((string) $this->option('kode')) ?: null)));

            return self::SUCCESS;
        }
        $kabar = fn (string $s) => $this->line($s);
        if ($pengisi->perluDaftarBaru() || $this->option('daftar')) {
            $this->info('File baru di antrean: ' . json_encode($pengisi->daftar($kabar)));
        }
        $this->info('Hasil: ' . json_encode($pengisi->kerjakan(max(1, (int) $this->option('detik')), strtoupper((string) $this->option('kode')) ?: null, $kabar)));

        return self::SUCCESS;
    }
}
