<?php

namespace App\Console\Commands;

use App\Services\LaporanKeuangan\PengisiCapex;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Console\Command;

class IsiLaporanKeuanganCommand extends Command
{
    protected $signature = 'fs:isi
        {--detik=240 : Lama kerja paling banyak, sisanya dilanjutkan putaran berikutnya}
        {--kode= : Hanya satu emiten}
        {--daftar : Kumpulkan lagi daftar file sekarang, tidak menunggu 20 jam}
        {--sumber= : Bersama --daftar, hanya dari satu sumber: dokumen, unggahan, r2, drive, atau catatan}
        {--status : Tampilkan jumlah laporan dan antreannya saja, tidak mengubah apa pun}';

    protected $description = 'Isi laporan keuangan menu Finansial Terminal dari file xlsx IDX yang sudah ada (unggahan admin, arsip R2, arsip Google Drive). Aman diulang.';

    public function handle(PengisiLaporan $pengisi, PengisiCapex $capex): int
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
        $sumber = $this->option('sumber') ?: null;
        if ($sumber && !in_array($sumber, ['dokumen', 'unggahan', 'r2', 'drive', 'catatan'], true)) {
            $this->error('Sumber yang ada: dokumen, unggahan, r2, drive, catatan.');

            return self::FAILURE;
        }
        // Mengumpulkan daftar file bisa makan waktu sepuluh menit, jadi tidak dimulai menjelang jam sibuk server.
        if ($this->option('daftar') || !$sumber && !now()->between('17:30', '20:00') && $pengisi->perluDaftarBaru()) {
            $this->info('File baru di antrean: ' . json_encode($pengisi->daftar($kabar, $sumber)));
        }
        $this->info('Hasil: ' . json_encode($pengisi->kerjakan(max(1, (int) $this->option('detik')), strtoupper((string) $this->option('kode')) ?: null, $kabar)));
        // Capex dan FCF di tab Fundamental mengubah angka ringkasan yang sudah tampil, jadi bawaannya tidak ikut. Jalankan `financials:isi-capex` sendiri.
        if (config('services.laporan_keuangan.isi_capex') && ($baru = $pengisi->kodeBaru())) {
            $this->info('Capex: ' . json_encode($capex->isi($baru)));
        }

        return self::SUCCESS;
    }
}
