<?php

namespace App\Services\WatchlistV3;

use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Uji strategi MACD + RSI dip untuk Avenir Picks, sekali jalan per KODE. Tidak ada tampilannya, dan buku Avenir Picks hanya dibaca.
 * Hasilnya di api_sync_logs, satu baris per varian:
 * SELECT endpoint, status, error_message FROM api_sync_logs WHERE provider = 'uji-dip'
 */
class UjiDip
{
    /** Ganti isinya untuk menjalankan uji sekali lagi. */
    public const KODE = '2026-12-30-dip';
    /** Riwayat sebelum 2025 supaya MACD dan konsensus sudah matang di sesi pertama 2025. Tidak mengubah pengaturan Avenir Picks. */
    protected const RIWAYAT_SEJAK = '2024-07-01';
    protected const PROVIDER = 'uji-dip';
    protected const SKRIP = 'scripts/uji_dip.mjs';
    private const PERCOBAAN = 3;

    public function __construct(protected WatchlistStore $store) {}

    /** Berkas tambahan untuk skrip selain ekspor database. */
    protected function berkasTambahan(): array
    {
        return [];
    }

    private function catatan(): array
    {
        $isi = File::exists($this->berkas()) ? json_decode(File::get($this->berkas()), true) : null;

        return ($isi['kode'] ?? null) === static::KODE ? $isi : ['kode' => static::KODE, 'coba' => 0, 'selesai' => false, 'terakhir' => null];
    }

    private function berkas(): string
    {
        return storage_path('app/watchlist-v3/'.static::PROVIDER.'.json');
    }

    /** Menunggu halaman Technical Labs selesai dihitung dulu, karena pembandingnya buku Avenir Picks yang sedang tampil. */
    public function perlu(): bool
    {
        $c = $this->catatan();

        return ! $c['selesai'] && $c['coba'] < self::PERCOBAAN && (! $c['terakhir'] || Carbon::parse($c['terakhir'])->lte(now()->subMinutes(10)))
            && ! WatchlistStore::sekitarJadwal() && ! $this->store->perlu() && WatchlistStore::dipakai();
    }

    public function otomatis(DatasetExporter $exporter): string
    {
        if (! $this->perlu()) {
            return 'Tidak ada yang perlu diuji.';
        }
        if ($sebab = $this->store->mengalah(static::PROVIDER)) {
            return "Ditunda: $sebab";
        }
        $c = $this->catatan();
        File::replace($this->berkas(), json_encode($c = ['coba' => $c['coba'] + 1, 'terakhir' => now()->toIso8601String()] + $c));
        $hasil = $this->jalankan($exporter);
        File::replace($this->berkas(), json_encode(['selesai' => true] + $c));

        return $hasil;
    }

    public function jalankan(DatasetExporter $exporter): string
    {
        return $this->store->bergantian(function () use ($exporter) {
            $mulai = now();
            $bahan = storage_path('app/watchlist-v3/bahan-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4)));
            $semula = config('services.watchlist.picks.riwayat_sejak');
            config(['services.watchlist.picks.riwayat_sejak' => static::RIWAYAT_SEJAK ?? $semula]);
            try {
                $exporter->export($bahan);
                if ($picks = $this->store->baca('picks')) {
                    File::put("$bahan/picks-tampil.json.gz", $picks[0]);
                }
                $proses = WatchlistStore::node(static::SKRIP, [$bahan, "$bahan/hasil.json", ...$this->berkasTambahan(), ...($picks ? ["$bahan/picks-tampil.json.gz"] : [])]);
                if (! $proses->isSuccessful() || ! File::exists("$bahan/hasil.json")) {
                    throw new RuntimeException(static::PROVIDER.' gagal: '.Str::limit(trim($proses->getErrorOutput()), 500));
                }
                $this->store->catat($mulai, 'success', json_decode(File::get("$bahan/hasil.json"), true), static::PROVIDER);

                return trim($proses->getOutput());
            } catch (Throwable $e) {
                $this->store->catat($mulai, 'error', ['gagal' => $e->getMessage()], static::PROVIDER);
                throw $e;
            } finally {
                config(['services.watchlist.picks.riwayat_sejak' => $semula]);
                File::deleteDirectory($bahan);
            }
        });
    }
}
