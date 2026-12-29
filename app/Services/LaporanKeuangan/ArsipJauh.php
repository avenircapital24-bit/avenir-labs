<?php

namespace App\Services\LaporanKeuangan;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * Membaca arsip zip di R2 tanpa mengunduhnya: daftar isinya dibaca dari ujung file, lalu tiap file diambil sendiri-sendiri.
 * Dengan begitu arsip sebesar apa pun bisa dibuka walau sisa disk server lebih kecil dari arsipnya.
 */
class ArsipJauh
{
    /** Satu xlsx laporan IDX jauh di bawah ini. */
    private const MAKS_FILE = 50 * 1024 ** 2;

    public function __construct(private Filesystem $disk, private string $jalur) {}

    /** @return array<string, array{letak:int, padat:int, asli:int, cara:int, crc:int}> nama file di dalam arsip dan letaknya */
    public function isi(): array
    {
        $ukuran = $this->disk->size($this->jalur);
        $awal = max(0, $ukuran - 65557); // penutup zip 22 byte ditambah komentar paling panjang
        $ekor = $this->potong($awal, $ukuran - $awal);
        $p = strrpos($ekor, "PK\x05\x06");
        if ($p === false || strlen($ekor) < $p + 22) {
            throw new \RuntimeException('Arsip zip tidak terbaca.');
        }
        ['panjang' => $panjang, 'letak' => $letak, 'n' => $n] = unpack('vn/Vpanjang/Vletak', $ekor, $p + 10);
        if ($n === 0xFFFF || $panjang === 0xFFFFFFFF || $letak === 0xFFFFFFFF) {
            if ($p < 20 || substr($ekor, $p - 20, 4) !== "PK\x06\x07") {
                throw new \RuntimeException('Arsip zip tidak terbaca.');
            }
            $penutup = $this->potong(unpack('P', $ekor, $p - 12)[1], 56);
            if (!str_starts_with($penutup, "PK\x06\x06")) {
                throw new \RuntimeException('Arsip zip tidak terbaca.');
            }
            [1 => $n, 2 => $panjang, 3 => $letak] = unpack('P3', $penutup, 32);
        }

        $daftar = $n ? $this->potong($letak, $panjang) : '';
        $hasil = [];
        for ($i = $o = 0; $i < $n; $i++) {
            if (substr($daftar, $o, 4) !== "PK\x01\x02") {
                throw new \RuntimeException('Daftar isi arsip zip rusak.');
            }
            $h = unpack('vtanda/vcara/Vwaktu/Vcrc/Vpadat/Vasli/vnama/vextra/vkomentar/vdisk/vdalam/Vluar/Vletak', $daftar, $o + 8);
            $nama = substr($daftar, $o + 46, $h['nama']);
            $extra = substr($daftar, $o + 46 + $h['nama'], $h['extra']);
            for ($e = 0; $e + 4 <= strlen($extra); $e += 4 + $x['n']) {
                $x = unpack('vid/vn', $extra, $e);
                if ($x['id'] !== 1) {
                    continue;
                }
                $q = $e + 4; // zip64: hanya angka yang tidak muat di 32 bit, berurutan
                foreach (['asli', 'padat', 'letak'] as $k) {
                    if ($h[$k] === 0xFFFFFFFF) {
                        $h[$k] = unpack('P', $extra, $q)[1];
                        $q += 8;
                    }
                }
            }
            $hasil[$nama] = ['letak' => $h['letak'], 'padat' => $h['padat'], 'asli' => $h['asli'], 'cara' => $h['cara'], 'crc' => $h['crc']];
            $o += 46 + $h['nama'] + $h['extra'] + $h['komentar'];
        }

        return $hasil;
    }

    /** Isi satu file, diperiksa dengan CRC yang tercatat di arsipnya. */
    public function ambil(array $f): string
    {
        if ($f['asli'] > self::MAKS_FILE || $f['padat'] > self::MAKS_FILE) {
            throw new \RuntimeException('File di dalam arsip terlalu besar.');
        }
        $kepala = $this->potong($f['letak'], 30);
        if (!str_starts_with($kepala, "PK\x03\x04")) {
            throw new \RuntimeException('File di dalam arsip tidak terbaca.');
        }
        $h = unpack('vnama/vextra', $kepala, 26);
        $data = $f['padat'] ? $this->potong($f['letak'] + 30 + $h['nama'] + $h['extra'], $f['padat']) : '';
        $data = match ($f['cara']) {
            0 => $data,
            8 => @gzinflate($data, self::MAKS_FILE),
            default => throw new \RuntimeException("Cara kompresi {$f['cara']} tidak dikenal."),
        };
        if ($data === false || crc32($data) !== $f['crc']) {
            throw new \RuntimeException('File di dalam arsip rusak.');
        }

        return $data;
    }

    private function potong(int $dari, int $panjang): string
    {
        if (method_exists($this->disk, 'getClient')) {
            $isi = (string) $this->disk->getClient()->getObject([
                'Bucket' => $this->disk->getConfig()['bucket'],
                'Key' => $this->disk->path($this->jalur),
                'Range' => 'bytes=' . $dari . '-' . ($dari + $panjang - 1),
            ])['Body'];
        } else {
            $alur = $this->disk->readStream($this->jalur);
            fseek($alur, $dari);
            $isi = (string) stream_get_contents($alur, $panjang);
            fclose($alur);
        }
        if (strlen($isi) !== $panjang) {
            throw new \RuntimeException('Potongan arsip yang diterima tidak utuh.');
        }

        return $isi;
    }
}
