<?php

namespace App\Console\Commands;

use App\Services\LaporanKeuangan\PengisiCapex;
use Illuminate\Console\Command;

class IsiCapexCommand extends Command
{
    protected $signature = 'financials:isi-capex
        {--kode=* : Hanya emiten ini, boleh lebih dari satu}
        {--coba : Hitung saja, tidak menulis apa pun}
        {--batalkan : Kembalikan capex dan FCF ke nilai sebelum diisi}';

    protected $description = 'Isi capex dan free cash flow yang kosong dari laporan arus kas yang sudah masuk menu Finansial. Aman diulang.';

    public function handle(PengisiCapex $pengisi): int
    {
        if ($this->option('batalkan')) {
            $this->info("Dikembalikan: {$pengisi->batalkan()} periode. Jalankan php artisan terminal:build-data supaya grafiknya ikut berubah.");

            return self::SUCCESS;
        }
        $kode = array_values(array_filter(array_map(fn ($k) => strtoupper(trim((string) $k)), (array) $this->option('kode')))) ?: null;
        $hasil = $pengisi->isi($kode, !$this->option('coba'), fn (string $s) => $this->line($s));
        $this->info(($this->option('coba') ? 'Percobaan, tidak ada yang ditulis: ' : 'Hasil: ') . json_encode($hasil));
        if ($hasil['terisi'] && !$this->option('coba')) {
            $this->line('Jalankan php artisan terminal:build-data supaya grafiknya ikut berubah.');
        }

        return self::SUCCESS;
    }
}
