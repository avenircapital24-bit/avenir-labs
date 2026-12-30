<?php

namespace App\Console\Commands;

use App\Services\LaporanKeuangan\PengisiLaporan;
use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Daftar sinyal semua emiten untuk menu Algo dan Pola di Terminal: strategi yang sinyalnya baru berubah, pola yang baru tembus, dan uji semua jenis pola.
 *
 * Dihitung sekali sesudah data Terminal selesai dibangun, bukan di perangkat pemakai. Bahannya berkas emiten yang sudah jadi, jadi database tidak dibaca.
 * Hitungannya sekitar sepuluh detik dengan memori sekitar 150 MB. Hasilnya diganti utuh, dan yang lama tetap tampil kalau hitungan baru gagal.
 * Catatannya: SELECT endpoint, status, error_message FROM api_sync_logs WHERE provider = 'sinyal-terminal'
 */
class SinyalTerminalCommand extends Command
{
    public const PROVIDER = 'sinyal-terminal';
    /** Ganti isinya kalau cara menghitung sinyal atau pola berubah dan hasilnya perlu tampil hari itu juga. */
    public const VERSI = '2026-12-30-algo-pola';
    private const TUNDA = 'terminal_sinyal_tunda';
    private const SISA_RAM_MB = 600;

    protected $signature = 'terminal:sinyal {--paksa : Hitung walau datanya belum berubah}';
    protected $description = 'Hitung daftar sinyal strategi dan pola harga semua emiten untuk Terminal';

    /** Data Terminal atau cara menghitungnya lebih baru daripada hasil terakhir. Sesudah gagal, dicoba lagi 30 menit kemudian. */
    public static function perlu(): bool
    {
        clearstatcache();

        return is_file(self::inti()) && self::catatan() !== [self::VERSI, filemtime(self::inti())] && !Cache::has(self::TUNDA)
            && !BangunFundamentalSekaliCommand::perlu() && !BangunFundamentalSekaliCommand::sedangJalan();
    }

    public function handle(): int
    {
        if (!$this->option('paksa') && !self::perlu()) {
            return 0;
        }
        config(['services.laporan_keuangan.sisa_ram_mb' => self::SISA_RAM_MB]);
        if ($sebab = app(PengisiLaporan::class)->serverSibuk('artisan (fs:isi|terminal:build-data|terminal:fundamental-sekali|watchlist:(calculate|build-v3|uji-dip)|eod:import-stored-files)')) {
            $this->info("Ditunda: {$sebab}");

            return 0;
        }
        $mulai = now();
        $umur = filemtime(self::inti());
        Cache::put(self::TUNDA, true, now()->addMinutes(30));
        $proses = WatchlistStore::node('scripts/terminal_sinyal.mjs', [storage_path('app/terminal/terminal-data'), self::hasil()]);
        if (!$proses->isSuccessful()) {
            $pesan = Str::limit(trim($proses->getErrorOutput()) ?: 'berhenti tanpa pesan', 500);
            app(WatchlistStore::class)->catat($mulai, 'error', ['gagal' => $pesan], self::PROVIDER);
            $this->error($pesan);

            return 1;
        }
        @chmod(self::hasil(), 0664);
        file_put_contents(self::tanda(), json_encode([self::VERSI, $umur]));
        Cache::forget(self::TUNDA);
        app(WatchlistStore::class)->catat($mulai, 'success', ['ringkasan' => trim($proses->getOutput())], self::PROVIDER);
        $this->info(trim($proses->getOutput()));

        return 0;
    }

    public static function hasil(): string
    {
        return storage_path('app/terminal/sinyal.json');
    }

    private static function catatan(): ?array
    {
        return is_file(self::hasil()) ? json_decode((string) @file_get_contents(self::tanda()), true) : null;
    }

    private static function tanda(): string
    {
        return storage_path('app/terminal/sinyal-tanda.json');
    }

    private static function inti(): string
    {
        return storage_path('app/terminal/avenir-terminal-data.js');
    }
}
