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
    private const RIWAYAT_SEJAK = '2024-07-01';
    private const PERCOBAAN = 3;

    public function __construct(private WatchlistStore $store) {}

    private function catatan(): array
    {
        $isi = File::exists($this->berkas()) ? json_decode(File::get($this->berkas()), true) : null;

        return ($isi['kode'] ?? null) === self::KODE ? $isi : ['kode' => self::KODE, 'coba' => 0, 'selesai' => false, 'terakhir' => null];
    }

    private function berkas(): string
    {
        return storage_path('app/watchlist-v3/uji-dip.json');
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
        if ($sebab = $this->store->mengalah('uji-dip')) {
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
            config(['services.watchlist.picks.riwayat_sejak' => self::RIWAYAT_SEJAK]);
            try {
                $exporter->export($bahan);
                if ($picks = $this->store->baca('picks')) {
                    File::put("$bahan/picks-tampil.json.gz", $picks[0]);
                }
                $proses = WatchlistStore::node('scripts/uji_dip.mjs', [$bahan, "$bahan/hasil.json", ...($picks ? ["$bahan/picks-tampil.json.gz"] : [])]);
                if (! $proses->isSuccessful() || ! File::exists("$bahan/hasil.json")) {
                    throw new RuntimeException('Uji dip gagal: '.Str::limit(trim($proses->getErrorOutput()), 500));
                }
                $this->store->catat($mulai, 'success', json_decode(File::get("$bahan/hasil.json"), true), 'uji-dip');

                return trim($proses->getOutput());
            } catch (Throwable $e) {
                $this->store->catat($mulai, 'error', ['gagal' => $e->getMessage()], 'uji-dip');
                throw $e;
            } finally {
                config(['services.watchlist.picks.riwayat_sejak' => $semula]);
                File::deleteDirectory($bahan);
            }
        });
    }
}
