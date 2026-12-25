<?php

namespace App\Services\WatchlistV3;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Hasil hitung halaman Watchlist: satu folder per versi, dan aktif.json yang menunjuk versi yang dipakai.
 * Versi baru baru dipakai setelah selesai ditulis, jadi pengunjung tidak pernah menerima isi yang setengah jadi.
 */
class WatchlistStore
{
    /** Kode galat susun() yang ditolak karena hitungan lain masih memegang kunci. Bukan kegagalan. */
    public const SEDANG_BERJALAN = 409;

    /** Halaman mana yang dipakai: WATCHLIST_VERSI, dan bila tidak diisi versi 3 hanya di Demo. */
    public static function dipakai(): bool
    {
        return (int) (config('services.watchlist.versi') ?: (self::diDemo() ? 3 : 2)) === 3;
    }

    /** Di konsol, host permintaan berasal dari APP_URL. */
    public static function diDemo(): bool
    {
        return request()->getHost() === 'demo.researchavenir.com';
    }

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

    /** @return array{siap: bool, berjalan: bool, gagal: array{kode: string, pesan: string, jam: string}|null} */
    public function keadaan(): array
    {
        $gagal = $this->dir('gagal.json');

        return [
            'siap' => $this->meta() !== null,
            'berjalan' => $this->terkunci(),
            'gagal' => File::exists($gagal) ? json_decode(File::get($gagal), true) : null,
        ];
    }

    private function terkunci(): bool
    {
        if (! File::exists($this->dir('kunci')) || ! ($kunci = @fopen($this->dir('kunci'), 'r'))) {
            return false;
        }
        $bebas = flock($kunci, LOCK_SH | LOCK_NB);
        fclose($kunci);

        return ! $bebas;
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

    /**
     * Ekspor database, hitung, lalu aktifkan. Versi sebelumnya disimpan satu untuk berjaga-jaga.
     * Buku Avenir Picks dari versi aktif diteruskan, jadi trade yang sudah tercatat tidak berubah bila data lama dibetulkan.
     */
    public function susun(DatasetExporter $exporter, bool $ulangPicks = false): string
    {
        File::ensureDirectoryExists($this->dir());
        $kunci = fopen($this->dir('kunci'), 'c');
        if (! flock($kunci, LOCK_EX | LOCK_NB)) {
            fclose($kunci);
            throw new RuntimeException('Perhitungan Watchlist lain masih berjalan.', self::SEDANG_BERJALAN);
        }

        try {
            $hasil = $this->hitung($exporter, $ulangPicks);
            File::delete($this->dir('gagal.json'));

            return $hasil;
        } catch (Throwable $e) {
            // Kode pendek untuk pengunjung. Pesannya hanya dikirim ke admin.
            File::put($this->dir('gagal.json'), json_encode([
                'kode' => 'WL-'.Str::upper(substr(hash('sha256', get_class($e).$e->getFile().$e->getLine()), 0, 5)),
                'pesan' => Str::limit($e->getMessage(), 500), 'jam' => now()->toIso8601String(),
            ], JSON_INVALID_UTF8_SUBSTITUTE));
            throw $e;
        } finally {
            flock($kunci, LOCK_UN);
            fclose($kunci);
        }
    }

    private function hitung(DatasetExporter $exporter, bool $ulangPicks): string
    {
        $lama = $this->aktif()['versi'] ?? null;
        $this->bersihkan([$lama]);

        $versi = now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $bahan = $this->dir("bahan-$versi");

        try {
            $exporter->export($bahan);
            $proses = new Process([(new ExecutableFinder)->find('node', 'node', ['/usr/local/bin', '/usr/bin']), '--max-old-space-size=2048', base_path('scripts/build_watchlist_v3.mjs'), $bahan, $this->dir($versi), ...($lama ? [$this->dir("$lama/buku-picks.json.gz")] : []), ...($ulangPicks ? ['--ulang-picks'] : [])]);
            $proses->setTimeout(600);
            $proses->run();

            if (! $proses->isSuccessful() || ! File::exists($this->dir("$versi/meta.json"))) {
                File::deleteDirectory($this->dir($versi));
                throw new RuntimeException('Perhitungan Watchlist gagal: '.Str::limit(trim($proses->getErrorOutput()), 500));
            }
        } finally {
            File::deleteDirectory($bahan);
        }

        File::replace($this->dir('aktif.json'), json_encode(['versi' => $versi, 'dibuat' => now()->toIso8601String()]));
        $this->bersihkan([$versi, $lama]);

        return trim($proses->getOutput());
    }

    /** Membuang versi yang tidak dipakai lagi dan sisa hitungan yang terhenti di tengah jalan. Dipanggil saat kunci dipegang. */
    private function bersihkan(array $simpan): void
    {
        foreach (File::directories($this->dir()) as $folder) {
            if (preg_match('/^(bahan-)?\d{14}-\w{4}$/', basename($folder)) && ! in_array(basename($folder), $simpan, true)) {
                File::deleteDirectory($folder);
            }
        }
    }
}
