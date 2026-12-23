<?php

namespace App\Services\WatchlistV3;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Hasil hitung halaman Watchlist: satu folder per versi, dan aktif.json yang menunjuk versi yang dipakai.
 * Versi baru baru dipakai setelah selesai ditulis, jadi pengunjung tidak pernah menerima isi yang setengah jadi.
 */
class WatchlistStore
{
    private function dir(string $path = ''): string
    {
        return storage_path('app/watchlist-v3'.($path === '' ? '' : "/$path"));
    }

    private function aktif(): ?array
    {
        $path = $this->dir('aktif.json');

        return File::exists($path) ? json_decode(File::get($path), true) : null;
    }

    /** Ringkasan untuk halaman (tanggal, cakupan, rekam jejak, celah data). Null bila belum pernah disusun. */
    public function meta(): ?array
    {
        $versi = $this->aktif()['versi'] ?? null;
        $path = $versi ? $this->dir("$versi/meta.json") : null;

        return $path && File::exists($path) ? ['versi' => $versi, ...json_decode(File::get($path), true)] : null;
    }

    /** @return array{0: string, 1: string}|null isi terkompresi gzip dan ETag */
    public function baca(string $nama): ?array
    {
        $versi = $this->aktif()['versi'] ?? null;
        $path = $versi ? $this->dir("$versi/$nama.json.gz") : null;

        return $path && File::exists($path) ? [File::get($path), "$versi/$nama"] : null;
    }

    /** Harga harian satu saham pada jendela sesi halaman, dibaca langsung dari stock_prices. */
    public function saham(string $kode, array $days): ?array
    {
        $rows = DB::table('stock_prices')->where('kode', $kode)->whereIn('date', $days)
            ->get(['date', ...DatasetExporter::kolomHarga()])->keyBy(fn ($r) => substr((string) $r->date, 0, 10));
        if ($rows->isEmpty()) {
            return null;
        }

        $deret = fn (string $kolom, bool $harga = false) => array_map(function ($d) use ($rows, $kolom, $harga) {
            $nilai = $rows->get($d)?->{$kolom};

            return $nilai === null || ($harga && $nilai <= 0) ? null : (float) $nilai;
        }, $days);

        return [
            'n' => DB::table('master_stocks')->where('code', $kode)->value('name') ?? $kode, 'days' => $days,
            'o' => $deret('open', true), 'h' => $deret('high', true), 'l' => $deret('low', true), 'c' => $deret('close', true),
            'v' => $deret('volume'), 'val' => $deret('value'), 'f' => $deret('frequency'), 'fn' => $deret('foreign_net'),
        ];
    }

    /** Ekspor database, hitung, lalu aktifkan. Versi sebelumnya disimpan satu untuk berjaga-jaga. */
    public function susun(DatasetExporter $exporter): string
    {
        $versi = now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $bahan = $this->dir("bahan-$versi");

        try {
            $exporter->export($bahan);
            $proses = new Process(['node', '--max-old-space-size=2048', base_path('scripts/build_watchlist_v3.mjs'), $bahan, $this->dir($versi)]);
            $proses->setTimeout(600);
            $proses->run();

            if (! $proses->isSuccessful() || ! File::exists($this->dir("$versi/meta.json"))) {
                File::deleteDirectory($this->dir($versi));
                throw new RuntimeException('Perhitungan Watchlist gagal: '.Str::limit(trim($proses->getErrorOutput()), 500));
            }
        } finally {
            File::deleteDirectory($bahan);
        }

        $lama = $this->aktif()['versi'] ?? null;
        File::replace($this->dir('aktif.json'), json_encode(['versi' => $versi, 'dibuat' => now()->toIso8601String()]));
        foreach (File::directories($this->dir()) as $folder) {
            if (preg_match('/^\d{14}-\w{4}$/', basename($folder)) && ! in_array(basename($folder), [$versi, $lama], true)) {
                File::deleteDirectory($folder);
            }
        }

        return trim($proses->getOutput());
    }
}
