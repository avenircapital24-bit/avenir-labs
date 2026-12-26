<?php

namespace App\Console\Commands;

use App\Services\Honor\HonorMitra;
use Illuminate\Console\Command;

class HonorMitraHarian extends Command
{
    protected $signature = 'honor:harian';

    protected $description = 'Mengunci honor tulisan yang sudah tayang, membagi dana pembaca bulan yang sudah selesai, lalu membuat batch pencairannya. Tidak mentransfer apa pun.';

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
