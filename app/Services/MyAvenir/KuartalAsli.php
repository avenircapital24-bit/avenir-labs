<?php

namespace App\Services\MyAvenir;

use App\Services\LaporanKeuangan\MataUangLaporan;
use Illuminate\Support\Facades\DB;

/**
 * Meluruskan kuartal dari DeskBriefController::emitenFinancials, yang mengisi kuartal kosong dengan bagi rata sisa setahun, memakai angka kumulatif
 * kalau kuartal sebelumnya tidak ada, dan tidak mengurangkan sembilan bulan yang lebih kecil dari enam bulannya (kuartal rugi).
 * Di sini tiap kuartal dihitung lagi dari baris aslinya. Yang tidak bisa dihitung dikosongkan, bukan ditaksir. Kursnya tetap yang dipakai di sana.
 */
class KuartalAsli
{
    private const AKUN = ['revenue', 'gross_profit', 'operating_profit', 'net_profit'];

    /**
     * @param  list<object>  $tampil  baris kuartal dari emitenFinancials, dari yang terbaru
     * @return list<object>
     */
    public static function luruskan(string $kode, array $tampil, bool $dolar): array
    {
        $kuartal = DB::table('emiten_financials')->where('kode', $kode)->where('period_type', 'Quarterly')->orderByDesc('year')->orderByDesc('quarter')->get();
        $tahunan = DB::table('emiten_financials')->where('kode', $kode)->where('period_type', 'Annual')->orderByDesc('year')->get();
        [$kuartal, $tahunan] = $dolar ? (MataUangLaporan::dalamDolar($kode, $kuartal, $tahunan) ?? [$kuartal, $tahunan]) : [$kuartal, $tahunan];
        $baris = [];
        foreach ($kuartal as $r) {
            if ($q = DataAvenir::kuartal($r->quarter ?: $r->period)) {
                $baris[(int) $r->year][$q] = $r;
            }
        }
        $tahunan = $tahunan->keyBy('year');

        return array_map(function ($r) use ($baris, $tahunan, $dolar) {
            $r = (object) (array) $r; // cache situs mengembalikan objeknya rusak
            $q = DataAvenir::kuartal(($r->quarter ?? null) ?: ($r->period ?? null));
            foreach ($q && isset($baris[(int) $r->year][$q]) ? self::AKUN : [] as $akun) {
                $r->$akun = isset($r->$akun) ? self::angka((float) $r->$akun, $baris[(int) $r->year], $tahunan[(int) $r->year] ?? null, $akun, $q, $dolar) : null;
            }

            return $r;
        }, $tampil);
    }

    private static function angka(float $tampil, array $baris, ?object $setahun, string $akun, int $q, bool $dolar): ?float
    {
        $v = array_map(fn ($r) => self::nilai($r, $akun), $baris);
        $sendiri = array_map(fn ($r) => ($r->data_source ?? '') === 'yfinance_tv', $baris);
        $tahun = $setahun ? self::nilai($setahun, $akun) : null;
        $asli = self::asli($v, $sendiri, $tahun);
        // Tanpa baris tahunan, emitenFinancials memakai baris 4Q sebagai angka setahun
        $sana = self::sana($v, $sendiri, $setahun ? $tahun : $v[4] ?? null, $dolar);
        if (! isset($asli[$q], $sana[$q])) {
            return null;
        }
        if (abs($asli[$q] - $sana[$q]) <= abs($asli[$q]) * 1e-6) {
            return $tampil;
        }

        return $sana[$q] == 0 ? null : round($tampil * $asli[$q] / $sana[$q], 2);
    }

    /** Dalam satuan penuh, mata uang laporannya */
    private static function nilai(object $r, string $akun): ?float
    {
        $x = $r->$akun ?? null;
        if ($x === null && $akun === 'operating_profit' && isset($r->gross_profit) && (isset($r->selling_expenses) || isset($r->general_admin_expenses))) {
            $x = $r->gross_profit - abs((float) ($r->selling_expenses ?? 0)) - abs((float) ($r->general_admin_expenses ?? 0));
        }

        return $x === null ? null : (float) $x * (strtolower((string) ($r->unit ?? '')) === 'billion' || ($r->data_source ?? '') === 'yfinance_tv' ? 1e9 : 1);
    }

    /** @return array<int, float> kuartal yang memang bisa dihitung */
    private static function asli(array $v, array $sendiri, ?float $tahun): array
    {
        $s = [];
        $kum = [0 => 0.0]; // jumlah sejak awal tahun, null kalau tidak diketahui
        for ($q = 1; $q <= 4; $q++) {
            $x = $v[$q] ?? null;
            $lalu = $kum[$q - 1];
            if ($x === null) {
                $x = $q === 4 ? $tahun : null;
                [$s[$q], $kum[$q]] = [$x === null || $lalu === null ? null : $x - $lalu, $x];
            } elseif ($sendiri[$q] ?? false) {
                [$s[$q], $kum[$q]] = [$x, $lalu === null ? null : $lalu + $x];
            } else {
                [$s[$q], $kum[$q]] = [$lalu === null ? null : $x - $lalu, $x];
            }
        }
        // Satu kuartal yang kosong adalah sisa setahun dari tiga kuartal lainnya
        $kosong = array_keys(array_filter($s, fn ($x) => $x === null));
        $setahun = $tahun ?? $kum[4];
        if (count($kosong) === 1 && $setahun !== null) {
            $s[$kosong[0]] = $setahun - array_sum($s);
        }

        return array_filter($s, fn ($x) => $x !== null);
    }

    /** Hitungan di emitenFinancials, ditiru supaya angkanya bisa diluruskan tanpa mengubah halaman lain yang memakainya */
    private static function sana(array $v, array $sendiri, ?float $tahun, bool $dolar): array
    {
        $s = [];
        for ($q = 1; $q <= 4; $q++) {
            $x = $v[$q] ?? null;
            $ada = array_filter($s, fn ($y) => $y !== null);
            $jumlah = array_sum($ada);
            $tunggal = ! $dolar && ($sendiri[$q] ?? false) && $x !== null;
            $x = $q === 4 && ! $dolar ? $x ?? $tahun : $x;
            $s[$q] = match (true) {
                $x === null => null,
                $q === 1 || ! $ada || $tunggal => $x,
                $q === 3 => $x > $jumlah && $jumlah > 0 ? $x - $jumlah : $x,
                default => $x - $jumlah,
            };
        }
        $s = array_intersect_key($s, $v);
        $kosong = array_keys(array_filter($s, fn ($x) => $x === null));
        if ($kosong && $tahun) {
            $bagi = ($tahun - array_sum($s)) / count($kosong);
            $s = array_fill_keys($kosong, $bagi) + $s;
        }

        return $s;
    }
}
