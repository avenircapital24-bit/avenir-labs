<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Services\KunciApi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Seri pemerintah Amerika Serikat lewat FRED API. Seri milik pihak lain, seperti VIX dari Cboe, butuh izin pemiliknya,
 * jadi baru ditarik bila pemiliknya tercantum di MAKRO_IZIN.
 */
class SumberFred
{
    /** Seri FRED => [kunci di tabel, hitungan, pengali, desimal, pemilik, deret pembanding di global.json, selisih yang masih dianggap cocok] */
    private const SERI = [
        'DCOILWTICO' => ['wti', 'tetap', 1, 2, 'EIA', 'WTI', 0.5],
        'DTWEXBGS' => ['dxy_broad', 'tetap', 1, 4, 'Federal Reserve', null, 0],
        'ICSA' => ['us_klaim', 'tetap', 0.001, 1, 'Departemen Tenaga Kerja AS', 'ICSA', 5],
        'WALCL' => ['fed_aset', 'tetap', 0.000001, 4, 'Federal Reserve', 'WALCL', 0.01],
        'RSAFS' => ['us_retail_yoy', 'yoy', 1, 2, 'Biro Sensus AS', 'RET', 0.5],
        'PCEPILFE' => ['us_core_pce_yoy', 'yoy', 1, 2, 'US BEA', 'CPCE', 0.15],
        'PCEC96' => ['us_rpce_yoy', 'yoy', 1, 2, 'US BEA', 'RPCE', 0.3],
        'GDPC1' => ['us_gdp_yoy', 'yoy', 1, 2, 'US BEA', 'GDP', 0.3],
        'M2SL' => ['us_m2', 'tetap', 0.001, 4, 'Federal Reserve', 'M2', 0.1],
        'LNFACBM027SBOG' => ['us_kredit_ndfi', 'tetap', 1, 2, 'Federal Reserve', 'NDFI', 60],
        'DRTSCILM' => ['us_sloos', 'tetap', 1, 1, 'Federal Reserve', 'SLOOS', 0.5],
        'RTWEXBGS' => ['dxr_broad', 'tetap', 1, 4, 'Federal Reserve', 'DXR', 1],
    ];

    /** Seri FRED milik swasta => [kunci di tabel, pemilik, namanya di MAKRO_IZIN] */
    private const BERIZIN = [
        'SP500' => ['idx_spx', 'S&P Dow Jones Indices', 'spdji'], 'DJIA' => ['idx_dji', 'S&P Dow Jones Indices', 'spdji'], 'NASDAQCOM' => ['idx_ixic', 'Nasdaq', 'nasdaq'],
        'NIKKEI225' => ['idx_n225', 'Nikkei Inc.', 'nikkei'], 'VIXCLS' => ['vix', 'Cboe', 'cboe'],
    ];

    /** Cadangan bila US Treasury gagal ditarik. */
    private const UST = ['DGS3MO' => 'ust_3m', 'DGS2' => 'ust_2y', 'DGS5' => 'ust_5y', 'DGS10' => 'ust_10y', 'DGS30' => 'ust_30y'];

    public static function tarik(bool $denganUst, int $harian = 30): int|string
    {
        $kunci = KunciApi::nilai('fred');
        if ($kunci === '') {
            return 'dilewati, kunci FRED belum diisi';
        }
        $n = 0;
        $gagal = [];
        $berkas = json_decode(file_get_contents(resource_path('data-makro/global.json')), true, 512, JSON_THROW_ON_ERROR);
        $daftar = self::SERI + ($denganUst ? array_map(fn ($k) => [$k, 'tetap', 1, 2, 'US Treasury', null, 0], self::UST) : []);
        // Satu seri satu sumber. Bila penyedia indeks sudah nyala, FRED tidak ikut menulis seri yang sama.
        foreach (SumberIndeks::nyala() ? [] : self::BERIZIN as $id => [$k, $pemilik, $izin]) {
            if (Kesegaran::berizin($izin)) {
                $daftar[$id] = [$k, 'tetap', 1, 2, $pemilik, null, 0];
            }
        }
        foreach ($daftar as $id => [$k, $hitung, $kali, $desimal, $pemilik, $banding, $toleransi]) {
            try {
                [,,, $per] = Simpanan::keterangan($k);
                $punya = MacroSeries::where('series_key', $k)->whereDate('as_of_date', '>=', now()->subDays(380)->toDateString())->count();
                $batas = $per === 'daily' ? ($punya >= 230 ? $harian : 400) : ($per === 'weekly' ? 60 : 40);
                $isi = self::baca($id, $kunci, $batas);
                $m = self::ubah($isi, $hitung, $per, $kali, $desimal);
                if ($banding) {
                    self::cocokkan($k, $m, $berkas['seri'][$banding] ?? $berkas['silang']['s'][$banding], $per, $toleransi);
                }
                $n += SumberResmi::tulisBanyak($k, $m, "{$pemilik} lewat FRED ({$id})", str_starts_with($k, 'ust_') ? 'ust' : null);
                if ($id === 'GDPC1') {
                    $n += SumberResmi::tulisBanyak('us_gdp_qoq', self::ubah($isi, 'qoq', $per, 1, 1), "{$pemilik} lewat FRED ({$id})");
                }
            } catch (\Throwable $e) {
                $gagal[] = $k;
                Log::warning("Sumber makro FRED {$id} gagal: ".mb_substr(KunciApi::samarkan($e->getMessage(), $kunci), 0, 200));
            }
        }

        return $gagal ? 'gagal: '.implode(', ', $gagal) : $n;
    }

    /** @return array<string, float> tanggal pengamatan => nilai, terlama lebih dulu */
    private static function baca(string $id, string $kunci, int $batas): array
    {
        $r = Http::connectTimeout(5)->timeout(15)->get('https://api.stlouisfed.org/fred/series/observations', ['series_id' => $id, 'api_key' => $kunci, 'file_type' => 'json', 'sort_order' => 'desc', 'limit' => $batas]);
        if (! $r->successful()) {
            throw new \RuntimeException('HTTP '.$r->status());
        }
        $m = [];
        foreach ($r->json('observations') ?? [] as $o) {
            if (is_numeric($o['value'] ?? null)) {
                $m[$o['date']] = (float) $o['value'];
            }
        }
        if (! $m) {
            throw new \RuntimeException('tidak ada angka yang terbaca');
        }
        ksort($m);

        return $m;
    }

    /** Bulan dan kuartal disimpan dengan tanggal akhir periodenya. Bulan yang pembandingnya tidak ada dilewati. */
    private static function ubah(array $m, string $hitung, string $per, float $kali, int $desimal): array
    {
        $r = [];
        // SLOOS disurvei sekali per kuartal dan memakai bulan surveinya, bukan akhir kuartal.
        $akhir = fn (string $d) => $per === 'quarterly' && $hitung !== 'tetap' ? gmdate('Y-m-t', strtotime($d.' +2 month UTC')) : gmdate('Y-m-t', strtotime($d.' UTC'));
        foreach ($m as $d => $v) {
            if ($hitung !== 'tetap') {
                $lalu = $m[gmdate('Y-m-d', strtotime($d.($hitung === 'yoy' ? ' -12' : ' -3').' month UTC'))] ?? null;
                if (! $lalu) {
                    continue;
                }
                $v = $hitung === 'yoy' ? ($v / $lalu - 1) * 100 : (($v / $lalu) ** 4 - 1) * 100;
            }
            $r[in_array($per, ['daily', 'weekly'], true) ? $d : $akhir($d)] = round($v * $kali, $desimal);
        }

        return $r;
    }

    /** Pakai hanya bila periode yang sudah kita ketahui cocok, supaya seri yang keliru tidak pernah masuk. */
    private static function cocokkan(string $k, array $m, array $titik, string $per, float $toleransi): void
    {
        $kunci = fn (string $d) => match ($per) {
            'daily', 'weekly' => $d,
            'quarterly' => substr($d, 0, 4).'-'.intdiv((int) substr($d, 5, 2) + 2, 3),
            default => substr($d, 0, 7),
        };
        $dasar = [];
        foreach ($titik as [$h, $v]) {
            $dasar[$kunci(Domestik::iso($h))] = (float) $v;
        }
        $uji = $cocok = 0;
        foreach ($m as $d => $v) {
            if (isset($dasar[$kunci($d)])) {
                $uji++;
                $cocok += (int) (abs($dasar[$kunci($d)] - $v) <= $toleransi);
            }
        }
        // Harian yang sudah lengkap hanya menarik beberapa hari terakhir, jadi bisa tidak punya tanggal yang sama.
        if ($uji < 3 && $per !== 'daily' || $cocok < 0.7 * $uji) {
            throw new \RuntimeException("{$k}: {$cocok} dari {$uji} periode cocok dengan riwayat, tidak dipakai");
        }
    }
}
