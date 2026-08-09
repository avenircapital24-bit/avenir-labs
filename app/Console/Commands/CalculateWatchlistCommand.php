<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class CalculateWatchlistCommand extends Command
{
    /**
     * Nama dan tanda tangan dari console command.
     *
     * @var string
     */
    protected $signature = 'watchlist:calculate';

    /**
     * Deskripsi console command.
     *
     * @var string
     */
    protected $description = 'Menjalankan Python Engine untuk mengkalkulasi 29 Screener Watchlist Harian';

    /**
     * Jalankan console command.
     */
    public function handle()
    {
        $this->info('Menjalankan Watchlist Screener Engine...');

        $scriptPath = base_path('python_scripts/watchlist_engine.py');
        $process = new Process(['python3', $scriptPath]);
        $process->setTimeout(300);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error('Gagal menjalankan Watchlist Engine: ' . $process->getErrorOutput());
            return 1;
        }

        $this->info($process->getOutput());
        $this->info('Kalkulasi Watchlist Screener selesai disinkronkan!');
        return 0;
    }
}
