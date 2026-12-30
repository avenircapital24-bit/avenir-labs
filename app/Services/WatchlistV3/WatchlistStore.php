<?php

namespace App\Services\WatchlistV3;

use App\Console\Commands\SinyalTerminalCommand;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Hasil hitung halaman Technical Labs: satu folder per versi, dan aktif.json yang menunjuk versi yang dipakai.
 * Versi baru baru dipakai setelah selesai ditulis, jadi pengunjung tidak pernah menerima isi yang setengah jadi.
 *
 * Pengunjung tidak pernah memicu hitungan. watchlist:calculate (jadwal 19.15, impor EOD, tombol admin) hanya mengantrekan, lalu
 * `watchlist:build-v3 --otomatis` dari penjadwal mengerjakannya begitu server lengang.
 *
 * Folder storage/app/watchlist-v3 tidak ikut git dan tidak dihapus saat pasang. Di dalamnya ada buku-picks.json.gz, rekam jejak Avenir Picks.
 */
class WatchlistStore
{
    /** Ganti isinya kalau cara menghitung berubah dan hasilnya perlu tampil tanpa menunggu EOD berikutnya. */
    public const KODE = '2026-12-30-technical-labs';

    /** Kode galat susun() yang ditolak karena hitungan lain masih memegang kunci. Bukan kegagalan. */
    public const SEDANG_BERJALAN = 409;

    public const PROVIDER = 'technical-labs';
    private const PERCOBAAN = 5;
    private const JEDA_MENIT = 10;
    /** Memori yang harus tersisa di server untuk mulai, dan jatah paling besar untuk prosesnya. */
    private const SISA_RAM_MB = 800;
    private const JATAH_NODE_MB = 500;

    /** Halaman baru dipakai kalau versinya 3 dan isinya sudah pernah selesai disusun. Sebelum itu halaman lama tetap tampil. */
    public static function dipakai(): bool
    {
        return self::nyala() && app(self::class)->meta() !== null;
    }

    private static function nyala(): bool
    {
        return (int) config('services.watchlist.versi', 3) === 3;
    }

    private function dir(string $path = ''): string
    {
        return storage_path('app/watchlist-v3'.($path === '' ? '' : "/$path"));
    }

    private function json(string $path): ?array
    {
        return File::exists($this->dir($path)) ? json_decode(File::get($this->dir($path)), true) : null;
    }

    /** Ringkasan untuk halaman (tanggal, cakupan, rekam jejak, celah data). Null bila belum pernah disusun. */
    public function meta(): ?array
    {
        $versi = $this->json('aktif.json')['versi'] ?? null;
        $meta = $versi ? $this->json("$versi/meta.json") : null;

        return $meta ? ['versi' => $versi, ...$meta] : null;
    }

    /** @return array{0: string, 1: string}|null isi terkompresi gzip dan ETag */
    public function baca(string $nama): ?array
    {
        if ($nama === 'pola') { // hasil pengenal pola Terminal, tidak dihitung ulang di sini
            $pola = SinyalTerminalCommand::pola();

            return is_file($pola) ? [File::get($pola), 'pola/'.filemtime($pola)] : null;
        }
        $versi = $this->json('aktif.json')['versi'] ?? null;
        $path = $versi ? $this->dir("$versi/$nama.json.gz") : null;

        return $path && File::exists($path) ? [File::get($path), "$versi/$nama"] : null;
    }

    /** Harga harian satu saham pada jendela sesi halaman, dari stock_prices, sudah disetarakan dengan pembagi yang dipakai saat menghitung. */
    public function saham(string $kode, array $days): ?array
    {
        $rows = DatasetExporter::harga([$kode], $days)->keyBy('date');
        if ($rows->isEmpty()) {
            return null;
        }

        $daftar = $this->json(($this->json('aktif.json')['versi'] ?? '').'/faktor.json')[$kode] ?? [];
        $bagi = [];
        foreach ($days as $d) {
            $bagi[$d] = 1.0;
            foreach ($daftar as [$sampai, $f]) {
                if ($d <= $sampai) {
                    $bagi[$d] = $f;
                    break;
                }
            }
        }
        $deret = fn (string $kolom, int $pangkat = 0) => array_map(function ($d) use ($rows, $bagi, $kolom, $pangkat) {
            $nilai = $rows->get($d)?->{$kolom};

            return $nilai === null || $bagi[$d] === null || ($pangkat < 0 && $nilai <= 0) ? null : (float) $nilai * $bagi[$d] ** $pangkat;
        }, $days);

        return [
            'n' => DB::table('master_stocks')->where('code', $kode)->value('name') ?? $kode, 'days' => $days,
            'o' => $deret('open', -1), 'h' => $deret('high', -1), 'l' => $deret('low', -1), 'c' => $deret('close', -1),
            'v' => $deret('volume', 1), 'val' => $deret('value'), 'f' => $deret('frequency'), 'fn' => $deret('foreign_net', 1),
        ];
    }

    /* ---------- Antrean: siapa pun boleh meminta, yang mengerjakan hanya penjadwal ---------- */

    /** Data baru masuk: minta hitungan disusun ulang. Permintaan yang bertumpuk menjadi satu. */
    public function antre(): void
    {
        if (! self::nyala()) {
            return;
        }
        try {
            $this->siapkanFolder();
            File::replace($this->dir('antre.json'), json_encode(['diminta' => now()->toIso8601String(), 'coba' => 0]));
        } catch (Throwable $e) {
            report($e); // antrean yang gagal ditulis tidak boleh menggagalkan impor EOD
        }
    }

    /** Ada yang perlu dikerjakan sekarang? Dipanggil penjadwal tiap menit, jadi hanya membaca dua berkas kecil. */
    public function perlu(): bool
    {
        $antre = $this->json('antre.json');
        $aktif = $this->json('aktif.json');
        if (! self::nyala() || ! ($antre || ! $aktif || ($aktif['kode'] ?? null) !== self::KODE) || self::sekitarJadwal()) {
            return false;
        }
        $kode = ($antre['kode'] ?? self::KODE) === self::KODE; // kode baru dapat jatah percobaan baru

        return ! $kode || (($antre['coba'] ?? 0) < self::PERCOBAAN
            && (! isset($antre['terakhir']) || Carbon::parse($antre['terakhir'])->lte(now()->subMinutes(self::JEDA_MENIT))));
    }

    /** terminal:build-data mulai 19.00 dan memakai banyak memori. */
    public static function sekitarJadwal(): bool
    {
        return now()->timezone('Asia/Jakarta')->between(Carbon::parse('18:45', 'Asia/Jakarta'), Carbon::parse('19:05', 'Asia/Jakarta'));
    }

    /**
     * Alasan menunggu, atau null kalau server lengang. Tercatat di api_sync_logs (endpoint menunggu) selama masih menunggu.
     * Pembaca xlsx (fs:isi, fs:tarik-idx) tidak ditunggu: jalannya 200 detik dari tiap 5 menit, jadi nyaris tidak ada celah. Cukup dijaga sisa memorinya.
     */
    public function mengalah(string $provider = self::PROVIDER): ?string
    {
        $sebab = $this->sebabSibuk();
        try {
            if (Schema::hasTable('api_sync_logs')) {
                $catatan = DB::table('api_sync_logs')->where(['provider' => $provider, 'endpoint' => 'menunggu']);
                if ($sebab === null) {
                    $catatan->delete();
                } elseif (! $catatan->update(['error_message' => $sebab, 'completed_at' => now(), 'updated_at' => now()])) {
                    DB::table('api_sync_logs')->insert(['provider' => $provider, 'endpoint' => 'menunggu', 'status' => 'menunggu', 'error_message' => $sebab, 'credits_used' => 0, 'started_at' => now(), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        } catch (Throwable $e) {
            report($e); // catatan yang gagal ditulis tidak boleh menahan hitungan
        }

        return $sebab;
    }

    private function sebabSibuk(): ?string
    {
        $lama = config('services.laporan_keuangan.sisa_ram_mb');
        config(['services.laporan_keuangan.sisa_ram_mb' => self::SISA_RAM_MB]);
        try {
            return app(PengisiLaporan::class)->serverSibuk('artisan (terminal:build-data|terminal:fundamental-sekali|watchlist:calculate|eod:import-stored-files)');
        } finally {
            config(['services.laporan_keuangan.sisa_ram_mb' => $lama]);
        }
    }

    /** Satu putaran dari penjadwal. Permintaan yang masuk selagi menghitung tetap tersimpan untuk putaran berikutnya. */
    public function otomatis(DatasetExporter $exporter): string
    {
        if (! $this->perlu()) {
            return 'Tidak ada yang perlu dihitung.';
        }
        if ($sebab = $this->mengalah()) {
            return "Ditunda: $sebab";
        }
        $antre = $this->json('antre.json') ?? [];
        $coba = ($antre['kode'] ?? self::KODE) === self::KODE ? $antre['coba'] ?? 0 : 0;
        $this->siapkanFolder();
        File::replace($this->dir('antre.json'), json_encode($antre = ['diminta' => $antre['diminta'] ?? null, 'coba' => $coba + 1, 'terakhir' => now()->toIso8601String(), 'kode' => self::KODE]));

        $hasil = $this->susun($exporter);
        if ($this->json('antre.json') === $antre) {
            File::delete($this->dir('antre.json'));
        }

        return $hasil;
    }

    /**
     * Ekspor database, hitung, lalu aktifkan. Versi sebelumnya disimpan satu untuk berjaga-jaga.
     * Buku Avenir Picks dari versi aktif diteruskan, jadi trade yang sudah tercatat tidak berubah bila data lama dibetulkan.
     */
    public function susun(DatasetExporter $exporter, bool $ulangPicks = false): string
    {
        return $this->bergantian(function () use ($exporter, $ulangPicks) {
            $mulai = now();
            try {
                [$hasil, $periksa] = $this->hitung($exporter, $ulangPicks);
                $this->catat($mulai, 'success', $periksa);

                return $hasil;
            } catch (Throwable $e) {
                $this->catat($mulai, 'error', ['gagal' => $e->getMessage()]);
                throw $e;
            }
        });
    }

    /** Hitungan berat tidak pernah jalan berdua. */
    public function bergantian(callable $kerja): mixed
    {
        $this->siapkanFolder();
        $kunci = fopen($this->dir('kunci'), 'c');
        if (! flock($kunci, LOCK_EX | LOCK_NB)) {
            fclose($kunci);
            throw new RuntimeException('Hitungan Technical Labs lain masih berjalan.', self::SEDANG_BERJALAN);
        }
        try {
            return $kerja();
        } finally {
            flock($kunci, LOCK_UN);
            fclose($kunci);
        }
    }

    /** Menjalankan skrip hitung dengan jatah memori yang dibatasi. */
    public static function node(string $skrip, array $argumen): Process
    {
        $proses = new Process([(new ExecutableFinder)->find('node', 'node', ['/usr/local/bin', '/usr/bin']), '--max-old-space-size='.self::JATAH_NODE_MB, base_path($skrip), ...$argumen]);
        $proses->setTimeout(900);
        $proses->run();

        return $proses;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function hitung(DatasetExporter $exporter, bool $ulangPicks): array
    {
        $lama = $this->json('aktif.json')['versi'] ?? null;
        $this->bersihkan([$lama]);

        $versi = now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $bahan = $this->dir("bahan-$versi");
        $jam = microtime(true);

        try {
            $exporter->export($bahan);
            $ekspor = microtime(true) - $jam;
            $proses = self::node('scripts/build_watchlist_v3.mjs', [$bahan, $this->dir($versi), ...($lama ? [$this->dir("$lama/buku-picks.json.gz")] : []), ...($ulangPicks ? ['--ulang-picks'] : [])]);

            if (! $proses->isSuccessful() || ! File::exists($this->dir("$versi/meta.json"))) {
                File::deleteDirectory($this->dir($versi));
                throw new RuntimeException('Hitungan Technical Labs gagal: '.Str::limit(trim($proses->getErrorOutput()), 500));
            }
            File::move("$bahan/faktor.json", $this->dir("$versi/faktor.json"));
        } finally {
            File::deleteDirectory($bahan);
        }

        File::replace($this->dir('aktif.json'), json_encode(['versi' => $versi, 'kode' => self::KODE, 'dibuat' => now()->toIso8601String()]));
        $this->bersihkan([$versi, $lama]);
        $periksa = $this->json("$versi/periksa.json") ?? [];
        $periksa['ringkasan']['detikEkspor'] = round($ekspor, 1);
        $periksa['ringkasan']['detikTotal'] = round(microtime(true) - $jam, 1);
        $periksa['ringkasan']['memoriPhpMb'] = round(memory_get_peak_usage(true) / 1048576);

        return [trim($proses->getOutput()), $periksa];
    }

    /**
     * Hasil pemeriksaan semua emiten, satu baris per jenis, menggantikan catatan sebelumnya:
     * SELECT endpoint, status, error_message FROM api_sync_logs WHERE provider = 'technical-labs'
     */
    public function catat(Carbon $mulai, string $status, array $isi, string $provider = self::PROVIDER): void
    {
        try {
            if (! Schema::hasTable('api_sync_logs')) {
                return;
            }
            $dasar = ['provider' => $provider, 'status' => $status, 'credits_used' => 0, 'started_at' => $mulai, 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()];
            $baris = [];
            foreach ($isi as $jenis => $nilai) {
                $baris[] = $dasar + ['endpoint' => (string) $jenis, 'error_message' => Str::limit(is_string($nilai) ? $nilai : json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 60000)];
            }
            DB::transaction(function () use ($baris, $status, $provider) {
                // Saat gagal, catatan hitungan terakhir yang berhasil tetap ada
                DB::table('api_sync_logs')->where('provider', $provider)->when($status === 'error', fn ($q) => $q->where('status', 'error'))->delete();
                DB::table('api_sync_logs')->insert($baris);
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Penjadwal dan web bisa jalan sebagai pengguna server yang berbeda, dan keduanya perlu menulis di sini. */
    private function siapkanFolder(): void
    {
        File::ensureDirectoryExists($this->dir());
        @chmod($this->dir(), 0775);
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
