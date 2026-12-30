<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Models\MarketSnapshot;
use App\Services\Makro\Statistik as St;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Isi Dashboard Makro Global: riwayat di resources/data-makro/global.json disambung dan dihitung ulang dengan macro_series.
 * Seri yang belum punya sumber otomatis tetap memakai angka terakhirnya, dengan tanggalnya sendiri.
 */
class Internasional
{
    private const TENOR = ['3M' => 'ust_3m', '2Y' => 'ust_2y', '5Y' => 'ust_5y', '10Y' => 'ust_10y', '30Y' => 'ust_30y'];

    /** Deret di grafik yang diisi satu seri di tabel. */
    private const BULANAN = [
        'CPI' => 'us_cpi_yoy', 'CCPI' => 'us_core_cpi_yoy', 'CPCE' => 'us_core_pce_yoy', 'RPCE' => 'us_rpce_yoy', 'RET' => 'us_retail_yoy', 'UN' => 'us_unrate', 'NFP' => 'us_nfp_12b', 'JOL' => 'us_jolts', 'JWG' => 'us_selisih_kerja',
    ];

    /** Bila tabelnya tidak bisa dibaca atau hitungannya gagal, data riset terakhir tetap tampil apa adanya. */
    public static function isi(): array
    {
        $dasar = self::berkas('global');
        try {
            $tanda = [MacroSeries::max('updated_at'), MacroSeries::count(), DB::table('market_snapshots')->where('symbol_or_metric', 'IHSG')->max('updated_at'), now()->toDateString(), filemtime(__FILE__), md5_file(resource_path('data-makro/internasional.json'))];

            return Cache::remember('makro:global:'.md5(json_encode($tanda)), now()->addHours(12), fn () => (new self)->rakit($dasar, self::baris(), self::berkas('internasional'), self::ihsg(), now()->timezone('Asia/Jakarta')->toDateString(), self::sumberIndeks(), Kesegaran::sehat()));
        } catch (\Throwable $e) {
            Log::warning('Dashboard Makro Global memakai data riset terakhir: '.$e->getMessage());

            return (new self)->rakit($dasar, [], self::berkas('internasional'), [], now()->timezone('Asia/Jakarta')->toDateString());
        }
    }

    private static function berkas(string $nama): array
    {
        return json_decode(file_get_contents(resource_path("data-makro/{$nama}.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array<string, float>> seri => tanggal => nilai */
    private static function baris(): array
    {
        return Simpanan::deret(MacroSeries::where(fn ($q) => $q->where('region', 'global')->orWhereIn('series_key', ['usdidr', 'cds_5y']))->whereNotNull('value')->whereNotNull('as_of_date')->where('status', '!=', 'unavailable')->orderBy('as_of_date')
            ->get(['series_key', 'frequency', 'period_label', 'as_of_date', 'value', 'status', 'updated_by']));
    }

    /** Sumber tiap penutupan indeks dan pasar yang bisa diisi tangan. @return array<string, array<string, string>> seri => tanggal => sumber */
    private static function sumberIndeks(): array
    {
        $r = [];
        foreach (MacroSeries::where(fn ($q) => $q->where('series_key', 'like', 'idx_%')->orWhereIn('series_key', [...array_values(Simpanan::PASAR), 'cds_5y']))->whereNotNull('value')->whereDate('as_of_date', '>=', now()->subDays(40)->toDateString())->get(['series_key', 'as_of_date', 'source']) as $x) {
            $r[$x->series_key][$x->as_of_date->format('Y-m-d')] = (string) $x->source;
        }

        return $r;
    }

    /** Dua penutupan IHSG terakhir. @return array<string, float> */
    private static function ihsg(): array
    {
        return MarketSnapshot::ihsgResmi()->toBase()->orderByDesc('date')->limit(2)->get(['date', 'value'])
            ->mapWithKeys(fn ($x) => [substr((string) $x->date, 0, 10) => (float) $x->value])->sortKeys()->all();
    }

    /**
     * @param  array  $X  isi global.json
     * @param  array<string, array<string, float>>  $B  baris macro_series
     * @param  array  $K  isi internasional.json
     * @param  array<string, float>  $ihsg
     * @param  array<string, array<string, string>>  $sumber  seri indeks => tanggal => sumber
     * @param  array<int, string>  $sehat  sumber yang penarikan terakhirnya berhasil
     */
    public function rakit(array $X, array $B, array $K, array $ihsg, string $kini, array $sumber = [], array $sehat = []): array
    {
        $S = &$X['seri'];
        $Y = [];
        foreach (self::TENOR as $t => $k) {
            $Y[$t] = self::sambung($S[$t], $B[$k] ?? []);
            $S[$t] = self::titik($Y[$t]);
        }
        $wti = self::sambung($S['WTI'], $B['wti'] ?? []);
        $S['WTI'] = self::titik($wti);
        foreach (self::BULANAN as $d => $k) {
            $S[$d] = self::titik(self::awal($B[$k] ?? []) + self::peta($S[$d]));
        }
        $S['GDP'] = self::titik(self::awal($B['us_gdp_yoy'] ?? [], 2) + self::peta($S['GDP']));
        $S['WALCL'] = self::titik(($B['fed_aset'] ?? []) + self::peta($S['WALCL']));
        $S['ICSA'] = self::titik(($B['us_klaim'] ?? []) + self::peta($S['ICSA']));
        $S['ICSA4'] = self::rataKlaim($S['ICSA'], $S['ICSA4']);
        // Rata-rata bulanan sampai November, sesudahnya angka harian New York Fed.
        $S['EFFR'] = self::titik(self::peta($S['EFFR']) + array_filter($B['effr'] ?? [], fn ($d) => $d > '2026-11-30', ARRAY_FILTER_USE_KEY));

        $this->sukuBunga($X, $Y, $wti);
        $this->ekonomi($X, $B);
        $this->hitungan($X, $Y, $wti);
        $this->resesi($X, $Y);
        $this->proyeksi($X, $Y);
        $this->pasar($X, self::indeks($K, $B, $sumber), $ihsg);
        self::tandaiLama($X, $K, $B, $ihsg, $sumber, $sehat, $kini);
        // Lisensi KOSPI (KOGL Tipe 1) mewajibkan sumbernya disebut di halaman yang menampilkannya.
        $X['atribusi'] = '';
        foreach (['idx_ks11' => [SumberKorea::NAMA, 'KOSPI: Financial Services Commission Korea, data.go.kr (KOGL Type 1).'], 'idx_csi' => [SumberCsi::NAMA, 'CSI 300: China Securities Index.']] as $k => [$nama, $teks]) {
            $s = $sumber[$k] ?? [];
            ksort($s);
            $X['atribusi'] = trim($X['atribusi'].' '.(str_contains((string) end($s), $nama) ? $teks : ''));
        }
        $this->jadwal($X, $K, $kini);
        $this->aset($X, $B, $Y, $wti, $kini);
        $this->lintasAset($X, $B, $Y, $wti, $sumber);

        return $X;
    }

    /* ---------- Alat ---------- */

    /** @return array<string, float> */
    private static function peta(array $titik): array
    {
        $m = [];
        foreach ($titik as [$h, $v]) {
            $m[Domestik::iso($h)] = (float) $v;
        }

        return $m;
    }

    private static function titik(array $m): array
    {
        ksort($m);

        return array_map(fn ($d, $v) => [Domestik::hari($d), $v], array_keys($m), $m);
    }

    /** Riwayat di berkas dan angka di tabel. Bila tanggalnya sama, yang dipakai angka di tabel. @return array<string, float> */
    private static function sambung(array $titik, array $baru): array
    {
        $m = $baru + self::peta($titik);
        ksort($m);

        return $m;
    }

    /** Tanggal akhir periode diubah ke awal bulan, atau awal kuartal bila $mundur = 2. */
    private static function awal(array $m, int $mundur = 0): array
    {
        $r = [];
        foreach ($m as $d => $v) {
            $r[gmdate('Y-m-01', strtotime(substr($d, 0, 7)."-01 -{$mundur} month UTC"))] = $v;
        }

        return $r;
    }

    private static function pada(array $m, string $sampai): ?float
    {
        $v = null;
        foreach ($m as $d => $x) {
            if ($d > $sampai) {
                break;
            }
            $v = $x;
        }

        return $v;
    }

    private static function tanggalPada(array $m, string $sampai): string
    {
        return max(array_filter(array_keys($m), fn ($d) => $d <= $sampai) ?: [array_key_first($m)]);
    }

    /** Akhir bulan yang sama n bulan sebelumnya, tanpa meloncat ke bulan berikutnya. */
    private static function mundur(string $d, int $bulan): string
    {
        $b = gmdate('Y-m', strtotime(substr($d, 0, 7)."-01 -{$bulan} month UTC"));

        return min($b.substr($d, 7), gmdate('Y-m-t', strtotime($b.'-01 UTC')));
    }

    /** 252 hari perdagangan terakhir. Selama riwayat harian belum lengkap dipakai satu angka per pekan, supaya jaraknya tetap sama. */
    private static function setahun(array $m): array
    {
        $akhir = array_key_last($m);
        $dari = self::mundur($akhir, 12);
        $isi = array_filter($m, fn ($d) => $d > $dari, ARRAY_FILTER_USE_KEY);

        return count($isi) >= 230 ? array_slice($m, -252, null, true) : self::pekanan($isi);
    }

    private static function pekanan(array $m): array
    {
        $p = [];
        foreach ($m as $d => $v) {
            $p[gmdate('o-W', strtotime($d.' UTC'))] = [$d, $v];
        }

        return array_column($p, 1, 0);
    }

    private static function harianLengkap(array $m, int $perlu): bool
    {
        $d = array_keys(array_slice($m, -$perlu, null, true));

        return count($d) === $perlu && (Domestik::hari(end($d)) - Domestik::hari($d[0])) <= $perlu * 1.62 + 4;
    }

    /** @return array{last: float, z: float, pct: int, min: float, max: float} */
    private static function posisi(array $m, float $kali = 1, int $desimal = 2): array
    {
        $a = array_values(array_map(fn ($v) => $v * $kali, self::setahun($m)));
        $x = end($a);
        $s = St::simpangan($a);

        return ['last' => round($x, $desimal), 'z' => $s > 0 ? round(($x - St::rata($a)) / $s, 2) : 0.0, 'pct' => (int) round(St::persentil($a, $x)), 'min' => round(min($a), $desimal), 'max' => round(max($a), $desimal)];
    }

    /** a × koefisien, hanya di tanggal yang dimiliki semua tenor. @param array<string, float> $w tenor => koefisien */
    private static function gabung(array $Y, array $w): array
    {
        $r = array_intersect_key(...array_map(fn ($t) => $Y[$t], array_keys($w)) + [99 => $Y[array_key_first($w)]]);
        foreach ($r as $d => $_) {
            $r[$d] = array_sum(array_map(fn ($t, $k) => $k * $Y[$t][$d], array_keys($w), $w));
        }

        return $r;
    }

    private static function rataKlaim(array $klaim, array $lama): array
    {
        $m = self::peta($lama);
        for ($i = 3, $n = count($klaim); $i < $n; $i++) {
            // Empat pekan berurutan saja, riwayat lama di berkas sudah punya rata-ratanya sendiri.
            if ($klaim[$i][0] - $klaim[$i - 3][0] === 21) {
                $m[Domestik::iso($klaim[$i][0])] = round(array_sum(array_column(array_slice($klaim, $i - 3, 4), 1)) / 4, 2);
            }
        }

        return self::titik($m);
    }

    /* ---------- Suku bunga ---------- */

    private function sukuBunga(array &$X, array $Y, array $wti): void
    {
        $D = &$X['D'];
        $per = array_key_last($Y['10Y']);
        $D['asof'] = $per;
        $acuan = ['now' => $per, '1M' => self::mundur($per, 1), '3M' => self::mundur($per, 3), '1Y' => self::mundur($per, 12)];
        foreach ($acuan as $k => $d) {
            $D['ref'][$k] = self::tanggalPada($Y['10Y'], $d);
            foreach (self::TENOR as $t => $_) {
                $D['curve'][$k][$t] = self::pada($Y[$t], $d);
            }
        }
        $tutup = ((int) substr($per, 0, 4) - 1).'-12-31';
        foreach (self::TENOR as $t => $_) {
            $m = $Y[$t];
            $x = end($m);
            $p = self::posisi($m);
            $beda = fn (string $d) => (int) round(($x - self::pada($m, $d)) * 100);
            $D['tbl'][$t] = ['last' => $x, 'd1w' => $beda(gmdate('Y-m-d', strtotime($per.' -7 day UTC'))), 'd1m' => $beda($acuan['1M']), 'd3m' => $beda($acuan['3M']), 'ytd' => $beda($tutup), 'z' => $p['z'], 'pct' => $p['pct'], 'hi' => $p['max'], 'lo' => $p['min'], 'spark' => self::garis($m)];
        }
        foreach (['2s10s' => ['10Y' => 1, '2Y' => -1], '10s3m' => ['10Y' => 1, '3M' => -1], '30s10s' => ['30Y' => 1, '10Y' => -1]] as $k => $w) {
            $m = self::gabung($Y, $w);
            $D['spreads'][$k] = self::posisi($m, 100, 0);
            $D['spreads'][$k]['last'] = (int) $D['spreads'][$k]['last'];
            $D['spreads'][$k]['spark'] = array_map(fn ($v) => (int) round($v * 100), self::garis($m, 4));
        }
        $w = array_key_last($wti);
        $x = end($wti);
        $p = self::posisi($wti);
        // Riwayat lamanya mingguan. Acuan yang jauh dari tanggalnya tidak dipakai, kolomnya kosong.
        $ubah = fn (string $d, int $jarak = 7) => ($a = self::pada($wti, $d)) && Domestik::hari($d) - Domestik::hari(self::tanggalPada($wti, $d)) <= $jarak ? round(($x / $a - 1) * 100, 1) : null;
        $D['wti'] = ['date' => $w, 'last' => $x, 'd1w' => $ubah(gmdate('Y-m-d', strtotime($w.' -7 day UTC')), 4), 'd1m' => $ubah(self::mundur($w, 1)), 'd3m' => $ubah(self::mundur($w, 3)), 'ytd' => $ubah(((int) substr($w, 0, 4) - 1).'-12-31'), 'z' => $p['z'], 'pct' => $p['pct'], 'lo' => $p['min'], 'hi' => $p['max'], 'spark' => self::garis($wti)];
    }

    /** 52 pekan terakhir untuk garis kecil di tabel. */
    private static function garis(array $m, int $desimal = 2): array
    {
        return array_map(fn ($v) => round($v, $desimal), array_values(array_slice(self::pekanan($m), -52)));
    }

    /* ---------- Ekonomi ---------- */

    private function ekonomi(array &$X, array $B): void
    {
        $S = $X['seri'];
        $D = &$X['D'];
        $akhir = fn (string $k) => isset($B[$k]) && $B[$k] ? ['nilai' => end($B[$k]), 'per' => array_key_last($B[$k])] : null;
        $un = self::peta($S['UN']);
        $rata = [];
        $v = array_values($un);
        foreach (array_keys($un) as $i => $d) {
            if ($i >= 2) {
                $rata[$d] = ($v[$i] + $v[$i - 1] + $v[$i - 2]) / 3;
            }
        }
        $sahm = round(end($rata) - min(array_slice($rata, -13, 12)), 2);
        $cpi = end($S['CPI']);
        $D['cpi_yoy_sep'] = $cpi[1];
        $D['un'] = end($un);
        $D['un_3m'] = round(end($rata), 2);
        $D['sahm'] = $sahm;
        $ff = end($S['EFFR']);
        $D['ff_kini'] = ['nilai' => $ff[1], 'per' => Domestik::iso($ff[0])];
        $dulu = self::mundur($D['ff_kini']['per'], 4);
        $m = self::peta($S['EFFR']);
        $D['ff_dulu'] = ['nilai' => self::pada($m, $dulu), 'per' => $dulu];
        $D['ind'] = [
            'cpi' => ['nilai' => $cpi[1], 'per' => Domestik::iso($cpi[0])], 'cpi3m' => $akhir('us_cpi_3m') ?? ['nilai' => $D['cpi_3m_ann'], 'per' => '2026-10-31'], 'cpimom' => $akhir('us_cpi_mom') ?? ['nilai' => $D['cpi_mom_oct'], 'per' => '2026-10-31'],
            'pdbqoq' => $akhir('us_gdp_qoq'), 'nfp' => $akhir('us_nfp'), 'un' => ['nilai' => end($un), 'per' => array_key_last($un)],
        ];
        // Kuartal yang PDB-nya sudah terbit, dipasangkan dengan CPI bulan terakhir kuartal itu.
        $inflasi = self::peta($S['CPI']);
        $q = [];
        foreach (array_slice(self::peta($S['GDP']), -8, null, true) as $d => $g) {
            $b = gmdate('Y-m-01', strtotime($d.' +2 month UTC'));
            $lama = array_column($X['D']['q'], 'cpi', 'q');
            $nama = 'Q'.(intdiv((int) substr($d, 5, 2) - 1, 3) + 1).' '.substr($d, 2, 2);
            if (($c = $inflasi[$b] ?? $lama[$nama] ?? null) !== null) {
                $q[] = ['q' => $nama, 'gdp_yoy' => $g, 'cpi' => $c];
            }
        }
        $D['q'] = array_slice($q, -5);
        $r = 0.5;
        $taylor = fn (float $r, float $u) => round($r + $cpi[1] + 0.5 * ($cpi[1] - 2) + ($u === 0.0 ? 0 : $u - $D['un']), 2);
        $X['Q']['taylor'] = ['ff' => $ff[1], 'base' => $taylor($r, 4.2), 'low' => $taylor($r, 4.5), 'high' => $taylor(1.0, 4.2), 'infl_only' => $taylor($r, 0.0)];
    }

    /* ---------- Quant Lab ---------- */

    private function hitungan(array &$X, array $Y, array $wti): void
    {
        $Q = &$X['Q'];
        $Z = &$X['hitung'];
        $per = array_key_last($Y['10Y']);
        $bentuk = [
            'fly_2s5s10s' => ['5Y' => 2, '2Y' => -1, '10Y' => -1], 's2s5s' => ['5Y' => 1, '2Y' => -1], 's5s30s' => ['30Y' => 1, '5Y' => -1], 's10s30s' => ['30Y' => 1, '10Y' => -1],
        ];
        foreach ($bentuk as $k => $w) {
            $Q[$k] = self::posisi(self::gabung($Y, $w), 100, 0);
        }
        $fwd = self::gabung($Y, ['10Y' => 2, '5Y' => -1]);
        $kini = array_map(fn ($m) => end($m), $Y);
        $Q['fwd'] = [
            'spot' => ['2Y' => $kini['2Y'], '5Y' => $kini['5Y'], '10Y' => $kini['10Y'], '30Y' => $kini['30Y']],
            '2y3y' => round((5 * $kini['5Y'] - 2 * $kini['2Y']) / 3, 2), '5y5y' => round(end($fwd), 2), '10y20y' => round((3 * $kini['30Y'] - $kini['10Y']) / 2, 2),
        ];
        $p = self::posisi($fwd);
        $Q['f5y5y'] = ['last' => $p['last'], 'z' => $p['z'], 'pct' => $p['pct'], 'chg3m' => (int) round((end($fwd) - self::pada($fwd, self::mundur($per, 3))) * 100)];
        $Z['F5Y5Y'] = self::tambah($Z['F5Y5Y'], array_map(fn ($v) => round($v, 3), $fwd));
        $Z['FLY'] = self::tambah($Z['FLY'], array_map(fn ($v) => round($v * 100, 1), self::gabung($Y, $bentuk['fly_2s5s10s'])));

        // Volatilitas, rata-rata bergerak, dan korelasi butuh data harian tanpa bolong. Sebelum itu hasil riset terakhir tetap tampil dengan tanggalnya.
        $X['Q']['per'] = $X['Q']['per'] ?? ['tren' => '2026-11-30', 'vol' => '2026-12-01', 'pca' => '2026-12-02'];
        if (! self::harianLengkap($Y['10Y'], 253) || ! self::harianLengkap($Y['2Y'], 253)) {
            return;
        }
        $beda = function (array $m) {
            $r = [];
            $lalu = null;
            foreach ($m as $d => $v) {
                if ($lalu !== null) {
                    $r[$d] = ($v - $lalu) * 100;
                }
                $lalu = $v;
            }

            return $r;
        };
        $d10 = $beda(array_slice($Y['10Y'], -500, null, true));
        $d2 = $beda(array_slice($Y['2Y'], -500, null, true));
        $s = fn (array $a, int $n) => round(St::simpangan(array_slice(array_values($a), -$n)), 1);
        $kor = function (array $a, array $b, int $n) {
            $a = array_slice(array_intersect_key($a, $b), -$n, null, true);

            return count($a) < $n ? null : round(St::korelasi($a, array_intersect_key($b, $a)), 2);
        };
        $Q['vol'] = ['y10_20' => $s($d10, 20), 'y10_60' => $s($d10, 60), 'y10_1y' => $s($d10, 252), 'y2_20' => $s($d2, 20), 'y2_1y' => $s($d2, 252)] + $Q['vol'];
        $Q['corr']['y10_y2_60'] = $kor($d10, $d2, 60);
        $Q['per']['tren'] = $Q['per']['vol'] = $per;
        foreach (['2Y', '10Y', '30Y'] as $t) {
            $a = array_values($Y[$t]);
            [$m50, $m200] = [St::rata(array_slice($a, -50)), St::rata(array_slice($a, -200))];
            $x = end($a);
            $Q['trend'][$t] = ['last' => $x, 'ma50' => round($m50, 2), 'ma200' => round($m200, 2), 'd50' => (int) round(($x - $m50) * 100), 'd200' => (int) round(($x - $m200) * 100), 'mom12' => (int) round(($x - self::pada($Y[$t], self::mundur($per, 12))) * 100)];
        }
        $hari = array_keys($d10);
        $vol = [];
        foreach ($hari as $i => $d) {
            if ($i >= 59 && $d > '2026-12-01') {
                $vol[$d] = round(St::simpangan(array_slice(array_values($d10), $i - 59, 60)), 2);
            }
        }
        $Z['VOL'] = self::tambah($Z['VOL'], $vol);

        if (self::harianLengkap($wti, 253)) {
            $w = [];
            $lalu = null;
            foreach ($wti as $d => $v) {
                if ($lalu > 0 && $v > 0) {
                    $w[$d] = log($v / $lalu);
                }
                $lalu = $v;
            }
            $w = array_slice($w, -300, null, true);
            $Q['vol']['wti_20'] = (int) round(St::volatilitas(array_values($w), 20));
            $Q['vol']['wti_1y'] = (int) round(St::volatilitas(array_values($w), 252));
            $Q['corr']['y10_wti_60'] = $kor($d10, $w, 60) ?? $Q['corr']['y10_wti_60'];
            $Q['corr']['y10_wti_252'] = $kor($d10, $w, 240) ?? $Q['corr']['y10_wti_252'];
            $Q['per']['wti'] = array_key_last($w);
            $sama = array_intersect_key($d10, $w);
            $baru = [];
            foreach (array_keys($sama) as $i => $d) {
                if ($i >= 59 && $d > '2026-12-01') {
                    $a = array_slice($sama, $i - 59, 60, true);
                    $baru[$d] = round(St::korelasi($a, array_intersect_key($w, $a)), 2);
                }
            }
            $Z['CORR'] = self::tambah($Z['CORR'], $baru);
        }
    }

    /** Tambahkan hanya tanggal sesudah titik terakhir. */
    private static function tambah(array $titik, array $m): array
    {
        $akhir = Domestik::iso(end($titik)[0]);

        return array_merge($titik, self::titik(array_filter($m, fn ($d) => $d > $akhir, ARRAY_FILTER_USE_KEY)));
    }

    /** Probit New York Fed: peluang = Φ(−0,5333 − 0,6330 × selisih 10Y dan 3M rata-rata sebulan). */
    private function resesi(array &$X, array $Y): void
    {
        $bulan = [];
        foreach (self::gabung($Y, ['10Y' => 1, '3M' => -1]) as $d => $v) {
            $bulan[substr($d, 0, 7)][] = $v;
        }
        $ada = self::peta(array_map(fn ($p) => [$p[0], $p[1]], $X['resesi']));
        foreach ($bulan as $b => $v) {
            if (! isset($ada[$b.'-01']) && $b > '2026-11' && count($v) >= 5) {
                $s = St::rata($v);
                $X['resesi'][] = [Domestik::hari($b.'-01'), round(100 * self::phi(-0.5333 - 0.6330 * $s), 1), round($s, 2)];
            }
        }
    }

    /** Sebaran normal kumulatif (Abramowitz dan Stegun 26.2.17). */
    public static function phi(float $x): float
    {
        $t = 1 / (1 + 0.2316419 * abs($x));
        $p = 0.3989422804 * exp(-$x * $x / 2) * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));

        return $x >= 0 ? 1 - $p : $p;
    }

    /* ---------- Proyeksi ---------- */

    /** Koefisien modelnya tetap dari riset. Yang bergeser titik awalnya, ke rilis atau penutupan terakhir. */
    private function proyeksi(array &$X, array $Y): void
    {
        $jejak = fn (float $k, float $s) => array_map(fn ($v) => round($v, 3), [$k, $k - $s, $k + $s, $k - 1.96 * $s, $k + 1.96 * $s]);
        foreach (['cpi' => 'CPI', 'un' => 'UN'] as $k => $d) {
            $P = &$X['P'][$k];
            [$h, $x] = end($X['seri'][$d]);
            $var = 0;
            $kini = $x;
            $fc = [];
            for ($i = 1; $i <= 12; $i++) {
                $kini = (1 - $P['phi']) * $P['mu'] + $P['phi'] * $kini;
                $var = $P['phi'] ** 2 * $var + $P['sig'] ** 2;
                $fc[] = [Domestik::hari(gmdate('Y-m-01', strtotime(Domestik::iso($h)." +{$i} month UTC"))), ...$jejak($kini, sqrt($var))];
            }
            $P = ['hist' => self::titik(array_filter(self::peta($X['seri'][$d]), fn ($t) => $t >= Domestik::iso($P['hist'][0][0]), ARRAY_FILTER_USE_KEY)), 'fc' => $fc, 'lastd' => $h, 'last' => $x] + $P;
            unset($P);
        }
        $P = &$X['P']['u10'];
        $per = array_key_last($Y['10Y']);
        $x = end($Y['10Y']);
        $c = array_map(fn ($m) => end($m), $Y);
        // Forward 10Y setahun ke depan dari kurva hari itu, imbal hasil 1Y dan 11Y disisipkan lurus.
        $y1 = $c['3M'] + ($c['2Y'] - $c['3M']) * 0.75 / 1.75;
        $fwd = round((11 * ($c['10Y'] + ($c['30Y'] - $c['10Y']) / 20) - $y1) / 10, 2);
        $fc = [];
        for ($i = 1; $i <= 12; $i++) {
            $fc[] = [Domestik::hari(gmdate('Y-m-01', strtotime(substr($per, 0, 7)."-01 +{$i} month UTC"))), ...$jejak($x + ($fwd - $x) * $i / 24, $P['sig'] * sqrt($i))];
        }
        $P = ['hist' => self::titik(array_filter($Y['10Y'], fn ($t) => $t >= Domestik::iso($P['hist'][0][0]), ARRAY_FILTER_USE_KEY)), 'fc' => $fc, 'fwd' => $fwd, 'lastd' => Domestik::hari($per), 'last' => $x] + $P;
    }

    /* ---------- Pasar dan jadwal ---------- */

    /** Penutupan yang diisi tim menggantikan angka di berkas bila tanggalnya lebih baru. */
    private static function indeks(array $K, array $B, array $sumber = []): array
    {
        foreach (['spx', 'ixic', 'dji', 'n225', 'hsi', 'ks11', 'sx5e', 'hstech', 'csi', 'sti', 'asx', 'sxxp', 'ftse', 'dax', 'cac'] as $k) {
            $m = $B['idx_'.$k] ?? [];
            ksort($m);
            $per = array_key_last($m);
            $i = $K['indeks'][$k] ?? null;
            if (! $per || $per <= ($i['per'] ?? '2026-12-03')) {
                continue;
            }
            $nilai = $m[$per];
            if ($i) {
                $m[$i['per']] ??= $i['nilai'];
            }
            unset($m[$per]);
            ksort($m);
            $lalu = array_key_last($m);
            // Lebih dari lima hari berarti ada hari bursa yang tidak diisi, jadi perubahan hariannya dikosongkan. Kecuali keduanya
            // dari penarik otomatis yang sama, yang selalu menarik rentang utuh: jaraknya memang libur bursa, misalnya Imlek.
            $s = $sumber['idx_'.$k] ?? [];
            $utuh = $lalu && isset($s[$per], $s[$lalu]) && $s[$per] === $s[$lalu] && preg_match('/lewat FRED|'.SumberIndeks::NAMA.'/', $s[$per]);
            $dekat = $lalu && ($utuh || Domestik::hari($per) - Domestik::hari($lalu) <= 5);
            $K['indeks'][$k] = ['nilai' => $nilai, 'harian' => $dekat ? round(($nilai / $m[$lalu] - 1) * 100, 2) : null, 'per' => $per] + (isset($i['ytd']) ? ['ytd' => round(($nilai / $i['nilai'] * (1 + $i['ytd'] / 100) - 1) * 100, 2)] : []);
        }

        return $K;
    }

    /** Kolom ke-14 tiap indeks: true bila penutupannya sudah lama tidak diperbarui. Angkanya tetap tampil. */
    private static function tandaiLama(array &$X, array $K, array $B, array $ihsg, array $sumber, array $sehat, string $kini): void
    {
        foreach ($X['indeks'] as &$r) {
            $per = max(array_filter([$K['indeks'][$r[0]]['per'] ?? null, $r[0] === 'jkse' ? array_key_last($ihsg) : null, ...array_keys($B['idx_'.$r[0]] ?? [])]) ?: ['2026-12-02']);
            $r[13] = Kesegaran::basi($per, $sumber['idx_'.$r[0]][$per] ?? '', $kini, $sehat);
        }
    }

    private function pasar(array &$X, array $K, array $ihsg): void
    {
        $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $tgl = fn (string $d) => (int) substr($d, 8, 2).' '.$bulan[(int) substr($d, 5, 2) - 1];
        $isi = $K['indeks'];
        if (count($ihsg) === 2 && array_key_last($ihsg) > '2026-12-02') {
            [$a, $b] = array_values($ihsg);
            $isi['jkse'] = ['nilai' => $b, 'harian' => round(($b / $a - 1) * 100, 2), 'per' => array_key_last($ihsg)];
        }
        foreach ($X['indeks'] as &$r) {
            if ($i = $isi[$r[0]] ?? null) {
                [$r[3], $r[4], $r[5]] = [$i['nilai'], $i['harian'], $tgl($i['per'])];
            }
        }
        unset($r);
        foreach (['spx' => 'S&P 500', 'ixic' => 'Nasdaq Composite', 'dji' => 'Dow Jones'] as $k => $nama) {
            foreach ($X['D']['eq'] as &$e) {
                if ($e['n'] === $nama) {
                    // Puncaknya dihitung balik dari jarak ke puncak di berkas riset.
                    $puncak = $e['dd'] === null ? null : max($e['l'] / (1 + $e['dd'] / 100), $isi[$k]['nilai']);
                    $e = ['l' => $isi[$k]['nilai'], 'ytd' => $isi[$k]['ytd'], 'dd' => $puncak ? round(($isi[$k]['nilai'] / $puncak - 1) * 100, 2) : null, 'per' => $isi[$k]['per']] + $e;
                }
            }
            unset($e);
        }
        $X['kejutan'] = array_map(fn ($b) => [[$b[0], '', ''], [$b[1], '', ''], [$b[2], '', ''], [$b[3], '', $b[4]]], $K['kejutan']);
    }

    /** Rilis yang belum lewat, dengan angka sebelumnya dari seri yang sama. */
    private function jadwal(array &$X, array $K, string $kini): void
    {
        $D = $X['D'];
        $S = $X['seri'];
        $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $id = fn (float $v, int $n = 2) => ($v < 0 ? '−' : '').number_format(abs($v), $n, ',', '.');
        $bln = fn (array $t) => Simpanan::namaBulan(Domestik::iso(end($t)[0]));
        $nilai = fn (string $d, int $n = 2) => [$id(end($S[$d])[1], $n).'%', $bln($S[$d])];
        $lalu = [
            'jol' => [$id(end($S['JOL'])[1]).' juta', $bln($S['JOL'])], 'un' => $nilai('UN', 1), 'cpi' => $nilai('CPI'), 'ret' => $nilai('RET', 1), 'pce' => $nilai('CPCE', 1),
            'nfp' => $D['ind']['nfp'] ? [($D['ind']['nfp']['nilai'] > 0 ? '+' : '').$id($D['ind']['nfp']['nilai'], 0).'K', Simpanan::namaBulan($D['ind']['nfp']['per'])] : ['–', ''],
            'gdp' => $D['ind']['pdbqoq'] ? [($D['ind']['pdbqoq']['nilai'] > 0 ? '+' : '').$id($D['ind']['pdbqoq']['nilai'], 1).'% QoQ', intdiv((int) substr($D['ind']['pdbqoq']['per'], 5, 2) + 2, 3).'Q'.substr($D['ind']['pdbqoq']['per'], 2, 2)] : ['–', ''],
            'ff' => [$id($D['ff_kini']['nilai']).'%', 'fed funds efektif'],
        ];
        $X['rilis'] = [];
        foreach ($K['jadwal'] as [$d, $jam, $nama, $periode, $k]) {
            if ($d >= $kini && count($X['rilis']) < 8) {
                $w = strtotime($d.' UTC');
                $X['rilis'][] = [[$nama, $periode, ''], [$hari[(int) gmdate('w', $w)].' '.(int) substr($d, 8, 2).' '.Simpanan::namaBulan($d).', '.$jam, '', ''], [$lalu[$k][0], $lalu[$k][1], '']];
            }
        }
    }

    /* ---------- Lintas aset ---------- */

    /**
     * Tabel Aset memakai penutupan akhir bulan. Barisnya maju begitu satu bulan selesai dan angkanya ada di pekan terakhir bulan itu,
     * jadi harga tengah bulan tidak pernah dibandingkan dengan akhir bulan. Baris tanpa bulan baru dibiarkan seperti di berkas riset, lengkap dengan bulannya.
     */
    private function aset(array &$X, array $B, array $Y, array $wti, string $kini): void
    {
        $A = &$X['aset'];
        $geser = fn (string $b, int $n) => gmdate('Y-m', strtotime($b.'-01 '.$n.' month UTC'));
        $riil = $B['ust_10y_riil'] ?? [];
        $baru = array_map(fn ($k) => $B[$k] ?? [], Simpanan::PASAR)
            + ['WTI' => $wti, 'IDR' => $B['usdidr'] ?? [], 'DXR' => $B['dxr_broad'] ?? [], 'TIPS' => $riil, 'BE' => self::selisih($Y['10Y'], $riil), 'Y3M' => $Y['3M'], 'Y2' => $Y['2Y'], 'Y10' => $Y['10Y'], 'Y30' => $Y['30Y']];
        foreach ($A['rows'] as &$r) {
            $k = $r['k'];
            $isi = $baru[$k] ?? [];
            ksort($isi);
            $m = [];
            if (isset($X['silang']['s'][$k])) {
                foreach ($X['silang']['s'][$k] as [$h, $v]) {
                    $m[substr(Domestik::iso($h), 0, 7)] = $v;
                }
            } elseif (isset($A['reb'][$k])) {
                $akhir = end($A['reb'][$k])[1];
                foreach ($A['reb'][$k] as [$h, $v]) {
                    $m[substr(Domestik::iso($h), 0, 7)] = $v / $akhir * $r['v'];
                }
            } else {
                foreach ($isi as $d => $v) {
                    $m[substr($d, 0, 7)] = $v;
                }
            }
            $lama = $r['m'];
            $m = array_filter($m, fn ($b) => $b <= $lama, ARRAY_FILTER_USE_KEY);
            foreach ($isi as $d => $v) {
                $b = substr($d, 0, 7);
                $tutup = gmdate('Y-m-t', strtotime($b.'-01 UTC'));
                if ($b > $lama && $tutup < $kini && Domestik::hari($tutup) - Domestik::hari($d) <= 7) {
                    $m[$b] = $v;
                }
            }
            ksort($m);
            $b = array_key_last($m);
            if ($b === null || $b <= $lama) {
                continue;
            }
            $x = $m[$b];
            $persen = $r['t'] === 'p';
            $beda = fn (?float $a, float $c) => $a === null || $persen && ! $a ? null : ($persen ? round(($c / $a - 1) * 100, 2) : (int) round(($c - $a) * 100));
            // Volatilitas dan jarak dari puncak butuh 36 bulan tanpa bolong. Kalau kurang, kolomnya kosong.
            $tiga = array_map(fn ($n) => $m[$geser($b, -$n)] ?? null, range(36, 0));
            $lengkap = ! in_array(null, $tiga, true);
            $gerak = $lengkap ? array_map(fn ($a, $c) => $persen ? ($c / $a - 1) * 100 : ($c - $a) * 100, array_slice($tiga, 0, -1), array_slice($tiga, 1)) : [];
            $r = ['m' => $b, 'v' => round($x, 4), 'm1' => $beda($m[$geser($b, -1)] ?? null, $x), 'm3' => $beda($m[$geser($b, -3)] ?? null, $x), 'ytd' => $beda($m[((int) substr($b, 0, 4) - 1).'-12'] ?? null, $x), 'y1' => $beda($m[$geser($b, -12)] ?? null, $x),
                'vol' => $lengkap ? round(St::simpangan($gerak) * sqrt(12), $persen ? 1 : 0) : null, 'dd' => $persen && $lengkap ? round(($x / max(array_slice($tiga, 1)) - 1) * 100, 2) : null] + $r;
            if (isset($A['reb'][$k])) {
                $setahun = array_filter($m, fn ($c) => $c >= $geser($b, -12), ARRAY_FILTER_USE_KEY);
                $awal = reset($setahun);
                $A['reb'][$k] = array_map(fn ($c, $v) => [Domestik::hari(gmdate('Y-m-t', strtotime($c.'-01 UTC'))), round($v / $awal * 100, 2)], array_keys($setahun), $setahun);
            }
        }
    }

    /** a dikurangi b di tanggal yang dimiliki dua-duanya. */
    private static function selisih(array $a, array $b): array
    {
        $r = [];
        foreach (array_intersect_key($a, $b) as $d => $v) {
            $r[$d] = round($v - $b[$d], 2);
        }

        return $r;
    }

    private function lintasAset(array &$X, array $B, array $Y, array $wti, array $sumber = []): void
    {
        $L = &$X['silang'];
        $S = $X['seri'];
        $m2 = $B['us_m2'] ?? [];
        $m2lama = array_column(array_map(fn ($p) => [substr(Domestik::iso($p[0]), 0, 7), $p[1]], $L['s']['M2']), 1, 0);
        $m2y = [];
        foreach ($m2 as $d => $v) {
            $l = $m2lama[gmdate('Y-m', strtotime(substr($d, 0, 7).'-01 -12 month UTC'))] ?? null;
            if ($l) {
                $m2y[$d] = round(($v / $l - 1) * 100, 2);
            }
        }
        $riil = $B['ust_10y_riil'] ?? [];
        $be = self::selisih($Y['10Y'], $riil);
        $un = self::peta($S['UN']);
        $v = array_values($un);
        $rata = $sahm = [];
        foreach (array_keys($un) as $i => $d) {
            if ($i >= 2) {
                $rata[$d] = ($v[$i] + $v[$i - 1] + $v[$i - 2]) / 3;
            }
            if (count($rata) >= 13) {
                $sahm[$d] = round($rata[$d] - min(array_slice($rata, -13, 12)), 2);
            }
        }
        $isi = [
            'Y2' => $Y['2Y'], 'Y10' => $Y['10Y'], 'S102' => self::gabung($Y, ['10Y' => 1, '2Y' => -1]), 'S103' => self::gabung($Y, ['10Y' => 1, '3M' => -1]), 'WTI' => $wti, 'TIPS' => $riil, 'BE' => $be, 'IDR' => ($B['usdidr'] ?? []),
            'EFFR' => $B['effr'] ?? [], 'CPI' => self::peta($S['CPI']), 'UN' => $un, 'SAHM' => $sahm, 'M2' => $m2, 'M2Y' => $m2y, 'NDFI' => $B['us_kredit_ndfi'] ?? [], 'SLOOS' => $B['us_sloos'] ?? [], 'DXR' => $B['dxr_broad'] ?? [], 'CDS' => $B['cds_5y'] ?? [],
        ];
        $pasar = array_intersect_key(Simpanan::PASAR, $L['s']);
        foreach ($pasar as $k => $s) {
            $isi[$k] = $B[$s] ?? [];
        }
        // Tembaga dibagi emas di hari yang sama, atau penutupan emas paling lama sepekan sebelumnya.
        $emas = $B['gold'] ?? [];
        ksort($emas);
        $isi['CUAU'] = [];
        foreach ($emas ? $B['copper'] ?? [] : [] as $d => $v) {
            if (($g = self::pada($emas, $d)) && Domestik::hari($d) - Domestik::hari(self::tanggalPada($emas, $d)) <= 7) {
                $isi['CUAU'][$d] = round($v / $g, 3);
            }
        }
        $harian = [...['Y2', 'Y10', 'S102', 'S103', 'WTI', 'TIPS', 'BE', 'IDR', 'EFFR'], ...array_keys($pasar), 'CDS'];
        // Pasar yang belum ditarik otomatis mulai dari 2 Desember di berkas riset, jadi tanggalnya ditulis lengkap.
        $L['tgl'] = [];
        foreach (['BTC', 'BKLN', 'KRE', 'GOLD', 'JPY', 'BIZD'] as $k) {
            $L['tgl'][$k] = '2026-12-02';
        }
        foreach ($isi as $k => $m) {
            ksort($m);
            $bulan = [];
            foreach ($L['s'][$k] as [$h, $v]) {
                $bulan[substr(Domestik::iso($h), 0, 7)] = $v;
            }
            $batas = array_key_last($bulan);
            foreach ($m as $d => $v) {
                $b = substr($d, 0, 7);
                if ($b > $batas || $b === $batas && $b >= '2026-10') {
                    $bulan[$b] = round($v, 4);
                    if (in_array($k, $harian, true)) {
                        $L['tgl'][$k] = $d;
                    }
                }
            }
            $L['s'][$k] = array_map(fn ($b, $v) => [Domestik::hari(gmdate('Y-m-t', strtotime($b.'-01 UTC'))), $v], array_keys($bulan), $bulan);
            $L['last'][$k] = array_key_last($bulan);
        }
        // Sumber angka terakhirnya, supaya yang diisi tangan tidak tertulis memakai sumber berkas riset.
        $L['sumber'] = array_filter(array_map(fn ($s) => $sumber[$s] ?? [] ? $sumber[$s][max(array_keys($sumber[$s]))] : null, $pasar + ['CDS' => 'cds_5y']));
        Domestik::korelasiPasangan($L);
    }
}
