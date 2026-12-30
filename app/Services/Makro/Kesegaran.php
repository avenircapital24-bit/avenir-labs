<?php

namespace App\Services\Makro;

/** Izin tayang tiap sumber, dan penanda angka harian yang sudah lama tidak diperbarui. */
class Kesegaran
{
    /** Hari kerja yang boleh lewat sebelum angkanya ditandai lama. Penerbit di daftar ini memang terbit sepekan sekali. */
    private const BIASA = 3;

    private const MINGGUAN = ['DJPPR' => 7, 'EIA' => 10, '(DTWEXBGS)' => 8];

    /** Sumber yang baru saja berhasil ditarik tapi tidak punya angka baru berarti bursanya libur, misalnya Lebaran atau Imlek. */
    private const LIBUR_PANJANG = 10;

    /** Potongan nama sumber di tabel => nama di CatatanTarik */
    private const PENARIK = ['(JISDOR)' => 'JISDOR', 'US Treasury' => 'US Treasury', 'Bank of New York' => 'New York Fed', SumberIndeks::NAMA => SumberIndeks::NAMA, SumberKorea::NAMA => SumberKorea::NAMA, SumberCsi::NAMA => SumberCsi::NAMA, 'lewat FRED' => 'FRED', 'DJPPR' => 'DJPPR', SumberPhei::NAMA => SumberPhei::NAMA];

    /** Pemilik datanya minta izin tertulis sebelum angkanya tampil di situs berbayar. Diisi di server lewat MAKRO_IZIN sesudah izinnya ada. */
    public static function berizin(string $nama): bool
    {
        return in_array($nama, array_filter(array_map('trim', explode(',', strtolower((string) config('services.makro.izin'))))), true);
    }

    /** Hari kerja sesudah $per dan sebelum $kini. */
    public static function hariKerja(string $per, string $kini): int
    {
        $n = 0;
        $akhir = strtotime($kini.' UTC');
        for ($t = strtotime($per.' UTC') + 86400; $t < $akhir && $n < 99; $t += 86400) {
            $n += (int) (gmdate('N', $t) < 6);
        }

        return $n;
    }

    /** @param array<int, string> $sehat nama sumber yang penarikan terakhirnya berhasil */
    public static function basi(string $per, string $sumber, string $kini, array $sehat = []): bool
    {
        $batas = self::BIASA;
        foreach (self::MINGGUAN as $k => $n) {
            $batas = str_contains($sumber, $k) ? $n : $batas;
        }
        foreach (self::PENARIK as $k => $nama) {
            if (str_contains($sumber, $k) && in_array($nama, $sehat, true)) {
                $batas = max($batas, self::LIBUR_PANJANG);
            }
        }

        return self::hariKerja($per, $kini) >= $batas;
    }

    /** @return array<int, string> sumber yang percobaan terakhirnya berhasil dalam 36 jam */
    public static function sehat(): array
    {
        return array_column(array_filter(CatatanTarik::semua(), fn ($x) => $x['hasil'] === 'berhasil' && $x['waktu'] >= now()->timestamp - 36 * 3600), 'nama');
    }
}
