<?php

namespace App\Console\Commands;

use App\Services\Harga\IsiKisaranDemo;
use Illuminate\Console\Command;

class IsiKisaranDemoCommand extends Command
{
    protected $signature = 'demo:isi-kisaran-harga {--tulis : Simpan perubahannya; tanpa ini hanya menghitung} {--batalkan : Kembalikan angka lama}';

    protected $description = 'Khusus Demo: ganti harga buka/tertinggi/terendah buatan dengan salinan data bursa di repo';

    public function handle(IsiKisaranDemo $isi): int
    {
        if (! IsiKisaranDemo::diDemo()) {
            $this->warn('Dilewati: perintah ini hanya untuk Demo.');

            return self::SUCCESS;
        }
        if ($this->option('batalkan')) {
            $this->info($isi->batalkan().' baris dikembalikan ke angka lama.');

            return self::SUCCESS;
        }
        foreach ($isi->jalankan((bool) $this->option('tulis')) as $nama => $jumlah) {
            $this->line(str_replace('_', ' ', $nama).": $jumlah");
        }
        if (! $this->option('tulis')) {
            $this->warn('Belum ada yang disimpan. Tambahkan --tulis untuk menyimpan.');
        }

        return self::SUCCESS;
    }
}
