<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Menarik seri makro langsung dari penerbitnya: Bank Indonesia, US Treasury, New York Fed, BLS, dan BPS.
 * Sumber yang gagal dilewati dan dicatat. Angka lama di tabel tetap tampil beserta tanggalnya.
 */
class SumberResmi
{
    private const BULAN = ['Januari' => 1, 'Februari' => 2, 'Maret' => 3, 'April' => 4, 'Mei' => 5, 'Juni' => 6, 'Juli' => 7, 'Agustus' => 8, 'September' => 9, 'Oktober' => 10, 'November' => 11, 'Desember' => 12];

    /** Deret BPS: kunci di tabel, nomor variabel WebAPI, dan pengali ke satuan situs. */
    private const BPS = [
        ['cpi_yoy', 2263, 1.0],
        ['trade_balance', 498, 0.001],
    ];

    /** Batas wajar supaya salah baca halaman tidak pernah masuk ke tabel. */
    private const WAJAR = ['usdidr' => [10000, 30000], 'indonia' => [0.5, 20], 'bi_rate' => [2, 15], 'effr' => [0, 15], 'us_cpi_yoy' => [-5, 20], 'us_unrate' => [1, 25], 'ust' => [-1, 20], 'cpi_yoy' => [-5, 30], 'trade_balance' => [-20, 20],
        'us_core_cpi_yoy' => [-5, 20], 'us_cpi_mom' => [-5, 5], 'us_cpi_3m' => [-20, 30], 'us_nfp' => [-25000, 10000], 'us_nfp_12b' => [-3000, 3000], 'us_jolts' => [1, 20], 'us_selisih_kerja' => [-20, 10],
        'us_klaim' => [50, 10000], 'fed_aset' => [2, 20], 'us_retail_yoy' => [-40, 80], 'us_core_pce_yoy' => [-5, 20], 'us_rpce_yoy' => [-30, 50], 'us_gdp_yoy' => [-20, 30], 'us_gdp_qoq' => [-50, 60],
        'us_m2' => [10, 60], 'us_kredit_ndfi' => [200, 10000], 'us_sloos' => [-100, 100], 'dxr_broad' => [70, 200], 'dxy_broad' => [70, 200], 'wti' => [-50, 300]];

    /** @return array<string, int|string> sumber => jumlah baris baru, atau pesan gagal */
    public static function tarik(): array
    {
        $hasil = [];
        foreach (['JISDOR' => 'jisdor', 'BI-Rate' => 'biRate', 'INDONIA' => 'indonia', 'US Treasury' => 'treasury', 'New York Fed' => 'effr', 'BLS' => 'bls', 'BPS' => 'bps'] as $nama => $f) {
            try {
                $hasil[$nama] = self::$f();
            } catch (\Throwable $e) {
                $hasil[$nama] = 'gagal: '.mb_substr(self::tanpaKunci($e->getMessage()), 0, 160);
                Log::warning("Sumber makro {$nama} {$hasil[$nama]}");
            }
        }

        return $hasil;
    }

    private static function tanpaKunci(string $pesan): string
    {
        $kunci = (string) config('services.bps.key');

        return $kunci === '' ? $pesan : str_replace($kunci, '***', $pesan);
    }

    private static function http(): PendingRequest
    {
        return Http::connectTimeout(5)->timeout(12)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AvenirResearch)'])->throw();
    }

    private static function tulis(string $kunci, string $per, float $nilai, string $sumber, ?string $periode = null, ?string $wajar = null, ?string $catatan = null): int
    {
        [$min, $maks] = self::WAJAR[$wajar ?? $kunci];
        if ($nilai < $min || $nilai > $maks || $per > now()->toDateString()) {
            throw new \RuntimeException("{$kunci} {$per} di luar batas wajar: {$nilai}");
        }

        return (int) Simpanan::simpan($kunci, $per, $nilai, $sumber, $periode, null, $catatan);
    }

    /** Layanan web kurs acuan Bank Indonesia. */
    private static function jisdor(): int
    {
        $isi = self::http()->get('https://www.bi.go.id/biwebservice/wskursbi.asmx/getSubKursJisdor3', ['mts' => 'USD', 'startdate' => now()->subDays(20)->toDateString(), 'enddate' => now()->toDateString()])->body();
        preg_match_all('#<jual_subkursasing>([\d.]+)</jual_subkursasing>\s*<tgl_subkursasing>(\d{4}-\d{2}-\d{2})#', $isi, $m, PREG_SET_ORDER);
        if (! $m) {
            throw new \RuntimeException('tidak ada baris kurs yang terbaca');
        }

        return array_sum(array_map(fn ($x) => self::tulis('usdidr', $x[2], (float) $x[1], 'Bank Indonesia (JISDOR)'), array_reverse($m)));
    }

    private static function biRate(): int
    {
        $baris = self::tanggalDanAngka('https://www.bi.go.id/id/statistik/indikator/bi-rate.aspx', '(\d{1,2}[.,]\d{2})\s*%');
        $n = 0;
        foreach ($baris as $d => $v) {
            $n += self::tulis('bi_rate', $d, $v, 'Bank Indonesia', Simpanan::namaBulan($d));
        }

        return $n;
    }

    private static function indonia(): int
    {
        $baris = self::tanggalDanAngka('https://www.bi.go.id/id/fungsi-utama/moneter/indonia-jibor/default.aspx', '(\d{1,2}[.,]\d{4,6})');
        $n = 0;
        foreach ($baris as $d => $v) {
            $n += self::tulis('indonia', $d, round($v, 4), 'Bank Indonesia');
        }

        return $n;
    }

    /** Baca pasangan "16 Desember 2026 ... 6,25%" dari teks halaman, terlama lebih dulu. @return array<string, float> */
    private static function tanggalDanAngka(string $alamat, string $pola): array
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#si', ' ', self::http()->get($alamat)->body());
        $teks = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html))));
        preg_match_all('/(\d{1,2}) ('.implode('|', array_keys(self::BULAN)).') (\d{4})(?:(?!\d{1,2} [A-Z][a-z]+ \d{4}).){0,60}?(?<![\d.,])'.$pola.'/u', $teks, $m, PREG_SET_ORDER);
        $isi = [];
        foreach ($m as $x) {
            $isi[sprintf('%04d-%02d-%02d', $x[3], self::BULAN[$x[2]], $x[1])] ??= (float) str_replace(',', '.', $x[4]);
        }
        if (! $isi) {
            throw new \RuntimeException('tidak ada baris yang terbaca');
        }
        ksort($isi);

        return $isi;
    }

    /** Kurva par dan imbal hasil riil harian US Treasury. Biasanya bulan ini dan bulan lalu, atau dua tahun bila riwayat hariannya belum ada. */
    private static function treasury(): int
    {
        $punya = MacroSeries::where('series_key', 'ust_10y')->whereDate('as_of_date', '>=', now()->subDays(380)->toDateString())->count();
        $rentang = $punya >= 230
            ? [['field_tdr_date_value_month' => now()->subMonthNoOverflow()->format('Ym')], ['field_tdr_date_value_month' => now()->format('Ym')]]
            : [['field_tdr_date_value' => (string) (now()->year - 1)], ['field_tdr_date_value' => (string) now()->year]];
        $isi = [];
        foreach (['daily_treasury_yield_curve' => ['BC_3MONTH' => 'ust_3m', 'BC_2YEAR' => 'ust_2y', 'BC_5YEAR' => 'ust_5y', 'BC_10YEAR' => 'ust_10y', 'BC_30YEAR' => 'ust_30y'], 'daily_treasury_real_yield_curve' => ['TC_10YEAR' => 'ust_10y_riil']] as $data => $ruas) {
            foreach ($rentang as $r) {
                foreach (preg_split('#</entry>#', self::http()->timeout(30)->get('https://home.treasury.gov/resource-center/data-chart-center/interest-rates/pages/xml', ['data' => $data] + $r)->body()) as $e) {
                    if (! preg_match('#<d:NEW_DATE[^>]*>(\d{4}-\d{2}-\d{2})#', $e, $t)) {
                        continue;
                    }
                    $v = [];
                    foreach ($ruas as $f => $k) {
                        if (preg_match("#<d:{$f}\b[^>]*>(-?[\d.]+)<#", $e, $x)) {
                            $isi[$k][$t[1]] = $v[$k] = (float) $x[1];
                        }
                    }
                    if (isset($v['ust_10y'], $v['ust_2y'])) {
                        $isi['t10y2y'][$t[1]] = round($v['ust_10y'] - $v['ust_2y'], 2);
                    }
                }
            }
        }

        return array_sum(array_map(fn ($k, $m) => self::tulisBanyak($k, $m, 'US Treasury', 'ust'), array_keys($isi), $isi));
    }

    /** @param array<string, float> $isi tanggal => nilai. Satu angka di luar batas wajar membatalkan seluruh serinya. */
    public static function tulisBanyak(string $kunci, array $isi, string $sumber, ?string $wajar = null): int
    {
        [$min, $maks] = self::WAJAR[$wajar ?? $kunci] ?? Simpanan::TANGAN[$kunci];
        foreach ($isi as $d => $v) {
            if ($v < $min || $v > $maks || substr($d, 0, 7) > now()->format('Y-m')) {
                throw new \RuntimeException("{$kunci} {$d} di luar batas wajar: {$v}");
            }
        }

        return Simpanan::banyak($kunci, $isi, $sumber);
    }

    private static function effr(): int
    {
        $isi = self::http()->get('https://markets.newyorkfed.org/api/rates/unsecured/effr/search.json', ['startDate' => now()->subDays(45)->toDateString(), 'endDate' => now()->toDateString()])->json();
        $baris = collect($isi['refRates'] ?? $isi)->filter(fn ($x) => is_array($x) && isset($x['effectiveDate'], $x['percentRate']))->sortBy('effectiveDate');
        if ($baris->isEmpty()) {
            throw new \RuntimeException('tidak ada baris suku bunga yang terbaca');
        }

        return $baris->sum(fn ($x) => self::tulis('effr', $x['effectiveDate'], (float) $x['percentRate'], 'Federal Reserve Bank of New York'));
    }

    /** CPI, tenaga kerja, dan lowongan kerja AS. Perubahan setahun memakai indeks tanpa penyesuaian musim, seperti di rilisnya. */
    private static function bls(): int
    {
        $isi = self::http()->timeout(30)->post('https://api.bls.gov/publicAPI/v1/timeseries/data/', [
            'seriesid' => ['CUUR0000SA0', 'CUUR0000SA0L1E', 'CUSR0000SA0', 'LNS14000000', 'LNS11000000', 'CES0000000001', 'JTS000000000000000JOL'], 'startyear' => (string) (now()->year - 3), 'endyear' => (string) now()->year,
        ])->json();
        if (($isi['status'] ?? '') !== 'REQUEST_SUCCEEDED') {
            throw new \RuntimeException(implode(' ', $isi['message'] ?? ['jawaban tidak dikenal']));
        }
        $D = [];
        foreach ($isi['Results']['series'] as $s) {
            foreach ($s['data'] as $x) {
                if (preg_match('/^M(0[1-9]|1[0-2])$/', $x['period'], $b) && is_numeric($x['value'])) {
                    $D[$s['seriesID']][$x['year'].'-'.$b[1]] = (float) $x['value'];
                }
            }
        }
        $D += array_fill_keys(['CUUR0000SA0', 'CUUR0000SA0L1E', 'CUSR0000SA0', 'LNS14000000', 'LNS11000000', 'CES0000000001', 'JTS000000000000000JOL'], []);
        if (! $D['CUUR0000SA0'] || ! $D['LNS14000000']) {
            throw new \RuntimeException('CPI atau pengangguran kosong');
        }
        $lalu = fn (string $b, int $n) => gmdate('Y-m', strtotime("{$b}-01 -{$n} month UTC"));
        // Bulan yang pembandingnya tidak terbit dilewati, tidak diisi perkiraan.
        $hitung = function (array $m, int $jarak, callable $f) use ($lalu) {
            $r = [];
            foreach ($m as $b => $v) {
                if (isset($m[$l = $lalu($b, $jarak)])) {
                    $r[$b] = $f($v, $m[$l]);
                }
            }

            return $r;
        };
        $yoy = fn ($v, $l) => round(($v / $l - 1) * 100, 2);
        $kerja = $D['CES0000000001'];
        $jolts = $D['JTS000000000000000JOL'];
        $selisih = [];
        foreach ($jolts as $b => $v) {
            if (isset($D['LNS11000000'][$b], $D['LNS14000000'][$b])) {
                $selisih[$b] = round($v / $D['LNS11000000'][$b] * 100 - $D['LNS14000000'][$b], 2);
            }
        }
        $n = 0;
        foreach ([
            'us_cpi_yoy' => $hitung($D['CUUR0000SA0'], 12, $yoy), 'us_core_cpi_yoy' => $hitung($D['CUUR0000SA0L1E'], 12, $yoy), 'us_cpi_mom' => $hitung($D['CUSR0000SA0'], 1, $yoy),
            'us_cpi_3m' => $hitung($D['CUSR0000SA0'], 3, fn ($v, $l) => round((($v / $l) ** 4 - 1) * 100, 2)), 'us_unrate' => $D['LNS14000000'], 'us_nfp' => $hitung($kerja, 1, fn ($v, $l) => $v - $l),
            'us_nfp_12b' => $hitung($kerja, 12, fn ($v, $l) => round(($v - $l) / 12, 2)), 'us_jolts' => array_map(fn ($v) => round($v / 1000, 3), $jolts), 'us_selisih_kerja' => $selisih,
        ] as $k => $m) {
            ksort($m);
            $m = array_slice($m, -15, null, true);
            $n += self::tulisBanyak($k, array_combine(array_map(fn ($b) => gmdate('Y-m-t', strtotime($b.'-01 UTC')), array_keys($m)), $m), 'US BLS');
        }

        return $n;
    }

    /** WebAPI BPS. Baru jalan bila BPS_API_KEY sudah diisi di server. */
    private static function bps(): int|string
    {
        $kunci = (string) config('services.bps.key');
        if ($kunci === '') {
            return 'dilewati, BPS_API_KEY belum diisi';
        }
        $dasar = Domestik::riwayat(['cpi_yoy' => 'infl', 'trade_balance' => 'nd']);
        $n = 0;
        $gagal = [];
        foreach (self::BPS as [$k, $var, $kali]) {
            try {
                $n += self::satuBps($k, $var, $kali, $kunci, $dasar[$k]);
            } catch (\Throwable $e) {
                $gagal[] = $e->getMessage();
            }
        }
        if ($gagal) {
            throw new \RuntimeException(implode('; ', $gagal).($n ? " ({$n} baris lain masuk)" : ''));
        }

        return $n;
    }

    /** @param array<string, float> $dasar bulan yang sudah kita ketahui */
    private static function satuBps(string $k, int $var, float $kali, string $kunci, array $dasar): int
    {
        $m = [];
        foreach ([now()->year - 1, now()->year] as $tahun) {
            $isi = self::http()->get("https://webapi.bps.go.id/v1/api/list/model/data/lang/ind/domain/0000/var/{$var}/th/".($tahun - 1900)."/key/{$kunci}")->json();
            $m += self::bulananBps($isi ?? [], $tahun, $var, $kali);
        }
        // Pakai hanya bila bulan yang sudah kita ketahui cocok, supaya variabel yang keliru tidak pernah masuk.
        $uji = array_intersect_key($m, $dasar);
        $cocok = array_filter($uji, fn ($v, $b) => abs($v - $dasar[$b]) <= 0.02, ARRAY_FILTER_USE_BOTH);
        if (count($uji) < 3 || count($cocok) < 0.8 * count($uji)) {
            throw new \RuntimeException("{$k}: ".count($cocok).' dari '.count($uji).' bulan cocok dengan riwayat, tidak dipakai');
        }
        $n = 0;
        ksort($m);
        foreach (array_slice($m, -3, null, true) as $b => $v) {
            $n += self::tulis($k, gmdate('Y-m-t', strtotime($b.'-01 UTC')), round($v, 2), 'BPS', Simpanan::namaBulan($b));
        }

        return $n;
    }

    /** Kunci datacontent BPS = wilayah + variabel + turunan + tahun + bulan. Yang diambil hanya angka nasional. @return array<string, float> */
    private static function bulananBps(array $isi, int $tahun, int $var, float $kali): array
    {
        $m = [];
        $nasional = collect($isi['vervar'] ?? [])->first(fn ($v) => preg_match('/^\W*indonesia\W*$|neraca|total/i', strip_tags((string) ($v['label'] ?? ''))));
        foreach ($isi['turvar'] ?? [['val' => 0]] as $tv) {
            foreach (range(1, 12) as $b) {
                $v = $isi['datacontent'][($nasional['val'] ?? '').$var.$tv['val'].($tahun - 1900).$b] ?? null;
                if (is_numeric($v)) {
                    $m[sprintf('%04d-%02d', $tahun, $b)] ??= (float) $v * $kali;
                }
            }
        }

        return $m;
    }
}
