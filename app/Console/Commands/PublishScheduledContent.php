<?php

namespace App\Console\Commands;

use App\Services\Cms\JadwalTerbit;
use Illuminate\Console\Command;

class PublishScheduledContent extends Command
{
    protected $signature = 'cms:terbitkan-terjadwal';

    protected $description = 'Menerbitkan artikel, riset, dan berita yang jadwal tayangnya sudah lewat';

    public function handle(JadwalTerbit $jadwal): int
    {
        $this->info($jadwal->terbitkan().' tulisan diterbitkan.');

        return self::SUCCESS;
    }
}
