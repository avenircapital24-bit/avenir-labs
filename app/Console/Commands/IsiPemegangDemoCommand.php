<?php

namespace App\Console\Commands;

use App\Services\Pasar\IsiPemegangDemo;
use Illuminate\Console\Command;
use PDOException;
use Throwable;

class IsiPemegangDemoCommand extends Command
{
    protected $signature = 'pemegang:isi-demo
                            {--coba : Hitung yang beda saja, tidak menulis apa pun}
                            {--kembalikan= : Nama folder cadangan, misalnya pemegang_20261230_081500}';

    protected $description = 'Hanya untuk Demo: salin daftar pemegang saham dari Live, dengan cadangan isi lama';

    public function handle(IsiPemegangDemo $isi): int
    {
        // Kuncinya milik proses ini, jadi ikut lepas kalau prosesnya dihentikan
        $kunci = fopen(storage_path('framework/cache/isi-pemegang-demo.lock'), 'c');
        if (! $kunci || ! flock($kunci, LOCK_EX | LOCK_NB)) {
            $this->warn('Pengisian lain masih berjalan.');

            return self::FAILURE;
        }
        try {
            if ($nama = $this->option('kembalikan')) {
                $this->line("Snapshot yang dikembalikan dari $nama: ".$isi->kembalikan($nama));

                return self::SUCCESS;
            }
            $x = $isi->jalankan(! $this->option('coba'));
            $this->line('Pemegang saham: '.implode(', ', array_map(fn ($n, $v) => str_replace('_', ' ', $n)." $v", array_keys($x), $x)));
            $this->line($this->option('coba') ? 'Mode coba, tidak ada yang ditulis.' : ($isi->cadangan() ? 'Isi lama disimpan di '.$isi->cadangan().'.' : 'Tidak ada yang diganti.'));

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            // Hasilnya terbaca di catatan GitHub, jadi isi perintah SQL tidak ikut ditulis
            $this->error('Berhenti: '.($e instanceof PDOException ? "database menolak, kode {$e->getCode()}." : $e->getMessage()));

            return self::FAILURE;
        } finally {
            fclose($kunci);
        }
    }
}
