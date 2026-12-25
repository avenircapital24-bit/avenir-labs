<?php

namespace App\Console\Commands;

use App\Services\Honor\HonorMitra;
use Illuminate\Console\Command;

class HonorMitraHarian extends Command
{
    protected $signature = 'honor:harian';

    protected $description = 'Mengunci honor yang masa hitung pembacanya sudah lewat, lalu menutup batch honor bulan yang sudah selesai. Tidak mentransfer apa pun.';

    public function handle(HonorMitra $honor): int
    {
        if (! HonorMitra::aktif()) {
            $this->info('Honor menurut pedoman sedang dimatikan.');

            return self::SUCCESS;
        }
        $this->info($honor->tutup().' batch baru.');

        return self::SUCCESS;
    }
}
