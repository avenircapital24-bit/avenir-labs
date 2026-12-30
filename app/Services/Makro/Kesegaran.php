<?php

namespace App\Services\Makro;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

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

    /** Pilihan sumber yang dinyalakan dari Admin, disimpan sebagai daftar berkoma. */
    public const SETELAN = 'makro_izin';

    /** Sumber yang bisa dinyalakan dan dimatikan => nama, isinya, layanan yang kuncinya dibutuhkan */
    public const PILIHAN = [
        'fmp' => ['Financial Modeling Prep', '13 indeks saham dunia dan VIX', 'fmp'],
        'djppr' => ['DJPPR Kementerian Keuangan', 'SBN 5, 10, 15, dan 20 tahun, terbit mingguan', null],
        'phei' => ['PHEI', 'SBN 1, 2, 3, dan 30 tahun', null],
        'csi' => ['China Securities Index', 'CSI 300', null],
        'spdji' => ['S&P Dow Jones Indices', 'S&P 500 dan Dow Jones lewat FRED, dipakai kalau FMP mati', null],
        'nasdaq' => ['Nasdaq', 'Nasdaq Composite lewat FRED, dipakai kalau FMP mati', null],
        'nikkei' => ['Nikkei', 'Nikkei 225 lewat FRED, dipakai kalau FMP mati', null],
        'cboe' => ['Cboe', 'VIX lewat FRED, dipakai kalau FMP mati', null],
    ];

    /** Pemilik datanya minta izin tertulis sebelum angkanya tampil di situs berbayar. Dinyalakan di Admin, Data Makro, atau di server lewat MAKRO_IZIN, sesudah izinnya ada. */
    public static function berizin(string $nama): bool
    {
        return in_array($nama, self::izin(), true);
    }

    /** Pilihan di Admin, Data Makro dipakai lebih dulu, juga kalau semuanya dimatikan. Kalau belum pernah disimpan, memakai MAKRO_IZIN. @return array<int, string> */
    public static function izin(): array
    {
        try {
            $cms = DB::table('settings')->where('key', self::SETELAN)->value('value');
        } catch (QueryException) {
            $cms = null;
        }

        return array_values(array_filter(array_map('trim', explode(',', strtolower((string) ($cms ?? config('services.makro.izin')))))));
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

    /** Hari sesudah akhir periodenya sebelum rilis yang bukan harian dianggap terlewat. TPT cuma terbit dua kali setahun. */
    private const RILIS = ['weekly' => 21, 'monthly' => 75, 'quarterly' => 150];

    private const RILIS_KHUSUS = ['unemployment_rate' => 270];

    /** Lama atau tidaknya satu seri, dengan ukuran yang sesuai seringnya data itu terbit. */
    public static function lama(string $kunci, string $frekuensi, string $per, string $sumber, string $kini, array $sehat = []): bool
    {
        $batas = self::RILIS_KHUSUS[$kunci] ?? self::RILIS[$frekuensi] ?? null;

        return $batas === null ? self::basi($per, $sumber, $kini, $sehat) : (strtotime($kini) - strtotime($per)) / 86400 > $batas;
    }

    /** @return array<int, string> sumber yang percobaan terakhirnya berhasil dalam 36 jam */
    public static function sehat(): array
    {
        return array_column(array_filter(CatatanTarik::semua(), fn ($x) => $x['hasil'] === 'berhasil' && $x['waktu'] >= now()->timestamp - 36 * 3600), 'nama');
    }
}
