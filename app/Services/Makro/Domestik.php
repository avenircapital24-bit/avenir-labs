<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Models\MarketSnapshot;
use App\Services\Makro\Statistik as St;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Isi Dashboard Makro Indonesia: riwayat di resources/data-makro/domestik.json disambung dengan macro_series,
 * JISDOR, dan data bursa di market_snapshots, lalu semua angka turunannya dihitung ulang dari data yang sama.
 *
 * Tanggal disimpan sebagai jumlah hari sejak 1970. Deret bulanan memakai tanggal 1 bulannya.
 */
class Domestik
{
    private const TARGET = 2.5;

    private const POTENSI = 5.0;

    /** Jadwal RDG bulanan 2027 (siaran pers BI 23 Des 2026): hari pertama dan hari pengumuman. */
    public const RDG = [
        ['2027-01-19', '2027-01-20'], ['2027-02-16', '2027-02-17'], ['2027-03-23', '2027-03-24'], ['2027-04-20', '2027-04-21'], ['2027-05-25', '2027-05-26'], ['2027-06-22', '2027-06-23'],
        ['2027-07-20', '2027-07-21'], ['2027-08-18', '2027-08-19'], ['2027-09-21', '2027-09-22'], ['2027-10-19', '2027-10-20'], ['2027-11-16', '2027-11-17'], ['2027-12-14', '2027-12-15'],
    ];

    /** Bila tabelnya tidak bisa dibaca atau hitungannya gagal, data riset terakhir tetap tampil apa adanya. */
    public static function isi(): array
    {
        $dasar = json_decode(file_get_contents(resource_path('data-makro/domestik.json')), true, 512, JSON_THROW_ON_ERROR);
        try {
            $tanda = [MacroSeries::max('updated_at'), MacroSeries::count(), DB::table('market_snapshots')->whereIn('symbol_or_metric', ['IHSG', 'FOREIGN_NET_TODAY'])->max('updated_at'), filemtime(__FILE__), md5_file(resource_path('data-makro/bursa.csv')), md5_file(resource_path('data-makro/sbn.csv'))];

            return Cache::remember('makro:domestik:'.md5(json_encode($tanda)), now()->addHours(12), fn () => (new self)->rakit(self::denganSbn(self::denganBursa($dasar, Simpanan::bursa()), Simpanan::sbn()), self::gabungSbn(self::baris(), Simpanan::sbn()), Simpanan::jisdor(), self::bursa()));
        } catch (\Throwable $e) {
            Log::warning('Dashboard Makro memakai data riset terakhir: '.$e->getMessage());

            return $dasar;
        }
    }

    /** Semua angka di macro_series. @return array<string, array<string, float>> seri => tanggal => nilai */
    private static function baris(): array
    {
        return Simpanan::deret(MacroSeries::whereNotNull('value')->whereNotNull('as_of_date')->where('status', '!=', 'unavailable')->orderBy('as_of_date')->get(['series_key', 'frequency', 'period_label', 'as_of_date', 'value', 'status', 'updated_by']));
    }

    /**
     * Ganti IHSG dan arus asing di berkas riset dengan data bursa harian yang sudah dicocokkan. Drawdown, volatilitas,
     * dan korelasinya dikosongkan supaya dihitung ulang dari angka yang baru.
     *
     * @param  array{ihsg: array<string, float>, asing: array<string, float>}  $P
     */
    public static function denganBursa(array $X, array $P): array
    {
        $awal = array_key_first($P['ihsg']);
        $X['S']['ihsg'] = self::titik(array_filter(self::peta($X['S']['ihsg']), fn ($d) => $d < $awal, ARRAY_FILTER_USE_KEY) + $P['ihsg'], 2);
        $jumlah = 0;
        $X['S']['flow'] = self::titik(array_map(function ($v) use (&$jumlah) {
            return $jumlah += $v / 1000;
        }, $P['asing']), 2);
        $X['S']['dd'] = $X['S']['vol'] = $X['S']['corr'] = [];

        return $X;
    }

    /** Riwayat SBN tahun berjalan memakai kuotasi harian DJPPR. Tenor yang tidak ada di sana dibiarkan. */
    public static function denganSbn(array $X, array $sbn): array
    {
        foreach (['sbn_5y' => 'sbn5', 'sbn_10y' => 'sbn', 'sbn_15y' => 'sbn15', 'sbn_20y' => 'sbn20'] as $k => $s) {
            $awal = array_key_first($sbn[$k]);
            $X['S'][$s] = self::titik(array_filter(self::peta($X['S'][$s] ?? []), fn ($d) => $d < $awal, ARRAY_FILTER_USE_KEY) + $sbn[$k]);
        }

        return $X;
    }

    /** Kuotasi DJPPR ikut mengisi kurva untuk tanggal yang belum ada di tabel. */
    public static function gabungSbn(array $B, array $sbn): array
    {
        foreach ($sbn as $k => $isi) {
            $B[$k] = ($B[$k] ?? []) + $isi;
            ksort($B[$k]);
        }

        return $B;
    }

    /**
     * Arus asing harian dalam Rp miliar. Berkas unggahan kadang mencatat hari besar dalam triliun, dan beberapa harinya
     * tertukar bulan, jadi tiap hari dicocokkan dengan jumlah per saham.
     *
     * @param  array<string, float>  $resmi  FOREIGN_NET_TODAY dari berkas unggahan
     * @param  array<string, float>  $saham  jumlah beli bersih asing semua saham, Rp miliar
     * @return array<string, float>
     */
    public static function arusAsing(array $resmi, array $saham): array
    {
        $isi = [];
        foreach ($resmi + $saham as $d => $_) {
            $v = $resmi[$d] ?? null;
            $s = $saham[$d] ?? null;
            if (gmdate('N', strtotime($d.' UTC')) > 5) {
                continue;
            }
            if ($v === null || $s === null) {
                // Angka kecil tanpa pembanding bisa berarti triliun, jadi hari itu dilewati.
                if ($s !== null || abs($v) >= 10) {
                    $isi[$d] = $s ?? $v;
                }

                continue;
            }
            if (abs($v) < 100 && abs($v * 1000 - $s) < abs($v - $s)) {
                $v *= 1000;
            }
            $isi[$d] = abs($v - $s) > max(250, 0.35 * abs($s)) ? $s : $v;
        }
        ksort($isi);

        return $isi;
    }

    /** Penutupan IHSG dan beli bersih asing (Rp miliar) sesudah riwayat di berkas. */
    private static function bursa(string $sejak = '2026-12-03'): array
    {
        $ambil = fn (string $k, ?string $sumber = null) => ($k === 'IHSG' ? MarketSnapshot::ihsgResmi()->toBase() : DB::table('market_snapshots')->where('symbol_or_metric', $k))->where('date', '>=', $sejak)->when($sumber, fn ($q) => $q->where('source', $sumber))
            ->orderBy('date')->get(['date', 'value'])->mapWithKeys(fn ($x) => [substr((string) $x->date, 0, 10) => (float) $x->value])->all();
        // Hari yang belum punya angka resmi arus asing diisi dari jumlah per saham.
        $saham = DB::table('stock_prices')->where('date', '>=', $sejak)->where('close', '>', 0)->whereNotNull('foreign_net')->groupBy('date')->orderBy('date')
            ->selectRaw('date, SUM(foreign_net * close) / 1000000000 as v')->get()->mapWithKeys(fn ($x) => [substr((string) $x->date, 0, 10) => (float) $x->v])->all();

        return ['ihsg' => $ambil('IHSG'), 'asing' => self::arusAsing($ambil('FOREIGN_NET_TODAY', 'foreign_flow_excel'), $saham)];
    }

    /** Riwayat bulanan di berkas, untuk mencocokkan sumber baru. @return array<string, array<string, float>> seri => 'YYYY-MM' => nilai */
    public static function riwayat(array $seri): array
    {
        $S = json_decode(file_get_contents(resource_path('data-makro/domestik.json')), true, 512, JSON_THROW_ON_ERROR)['S'];

        return array_map(fn ($s) => collect($S[$s])->mapWithKeys(fn ($p) => [substr(self::iso($p[0]), 0, 7) => (float) $p[1]])->all(), $seri);
    }

    /* ---------- Tanggal ---------- */

    public static function hari(string $iso): int
    {
        return intdiv(strtotime(substr($iso, 0, 10).' UTC'), 86400);
    }

    public static function iso(int $hari): string
    {
        return gmdate('Y-m-d', $hari * 86400);
    }

    private static function awalBulan(string $iso, int $geser = 0): string
    {
        return gmdate('Y-m-01', strtotime(substr($iso, 0, 7).'-01 '.$geser.' month UTC'));
    }

    private static function akhirBulan(string $iso): string
    {
        return gmdate('Y-m-t', strtotime(substr($iso, 0, 7).'-01 UTC'));
    }

    /** @return array<string, float> tanggal => nilai */
    private static function peta(array $titik): array
    {
        $m = [];
        foreach ($titik as [$h, $v]) {
            $m[self::iso($h)] = (float) $v;
        }

        return $m;
    }

    private static function titik(array $peta, ?int $desimal = null): array
    {
        ksort($peta);
        $t = [];
        foreach ($peta as $d => $v) {
            $t[] = [self::hari($d), $desimal === null ? $v : round($v, $desimal)];
        }

        return $t;
    }

    /** Nilai terakhir pada atau sebelum tanggal itu. */
    private static function pada(array $peta, string $sampai): ?float
    {
        $v = null;
        foreach ($peta as $d => $x) {
            if ($d > $sampai) {
                break;
            }
            $v = $x;
        }

        return $v;
    }

    /* ---------- Perakitan ---------- */

    /**
     * @param  array  $X  isi domestik.json
     * @param  array<string, array<string, float>>  $B  baris macro_series
     * @param  array<string, float>  $kurs  JISDOR harian
     * @param  array{ihsg: array<string, float>, asing: array<string, float>}  $P
     */
    public function rakit(array $X, array $B, array $kurs, array $P): array
    {
        $S = &$X['S'];

        // Deret bulanan dan kuartalan. Angka di tabel menang untuk bulan yang sama, karena di sanalah revisi diisi.
        foreach (['cpi_yoy' => 'infl', 'gdp_yoy' => 'gdp', 'cadangan_devisa' => 'cadev', 'm2_yoy' => 'm2', 'pmi_manufaktur' => 'pmi', 'ikk' => 'ikk', 'trade_balance' => 'nd', 'current_account' => 'ca'] as $k => $s) {
            $m = self::peta($S[$s]);
            foreach ($B[$k] ?? [] as $d => $v) {
                $m[self::awalBulan($d, $s === 'ca' ? -1 : 0)] = $v;
            }
            $S[$s] = self::titik($m);
        }
        $infl = self::peta($S['infl']);
        $pdb = self::peta($S['gdp']);
        $cadev = self::peta($S['cadev']);

        // Kurs: JISDOR sejak Agustus 2025, sebelumnya riwayat di berkas.
        foreach ($B['usdidr'] ?? [] as $d => $v) {
            if ($d > array_key_last($kurs)) {
                $kurs[$d] = $v;
            }
        }
        ksort($kurs);
        $S['idr'] = self::titik(array_filter(self::peta($S['idr']), fn ($d) => $d < array_key_first($kurs), ARRAY_FILTER_USE_KEY) + $kurs);
        $dIdr = array_key_last($kurs);
        $idr = $kurs[$dIdr];

        // BI Rate sebagai tangga: nilai lama ditulis sehari sebelum keputusan baru.
        $bi = self::peta(array_slice($S['bi'], 0, -1));
        foreach ($B['bi_rate'] ?? [] as $d => $v) {
            $lama = end($bi);
            if ($d > array_key_last($bi) && $v !== $lama) {
                $bi[self::iso(self::hari($d) - 1)] = $lama;
                $bi[$d] = $v;
            }
        }
        $rdgAkhir = max(array_key_last($bi), array_key_last($B['bi_rate'] ?? []) ?? '');
        $rate = end($bi);
        $dBi = max($dIdr, $rdgAkhir);
        $S['bi'] = self::titik($bi + [$dBi => $rate]);

        // Suku bunga riil memakai BI Rate di akhir bulan yang sama dengan inflasinya.
        $riil = [];
        foreach ($infl as $d => $v) {
            if (($r = self::pada($bi, self::akhirBulan($d))) !== null) {
                $riil[$d] = $r - $v;
            }
        }
        $S['real'] = self::titik($riil, 2);

        // Obligasi dan CDS
        foreach (['sbn_10y' => 'sbn', 'sbn_5y' => 'sbn5', 'sbn_1y' => 'sbn1', 'sbn_3y' => 'sbn3', 'sbn_15y' => 'sbn15', 'sbn_20y' => 'sbn20', 'sbn_30y' => 'sbn30', 'cds_5y' => 'cds'] as $k => $s) {
            if (! isset($S[$s])) {
                continue;
            }
            $m = self::peta($S[$s]);
            $akhir = array_key_last($m);
            $S[$s] = self::titik($m + array_filter($B[$k] ?? [], fn ($d) => $d > $akhir, ARRAY_FILTER_USE_KEY));
        }

        $slope = self::peta($S['sbnsl']);
        $akhir = array_key_last($slope);
        foreach (array_intersect_key(self::peta($S['sbn']), $pendek = self::peta($S['sbn1'])) as $d => $v) {
            if ($d > $akhir) {
                $slope[$d] = ($v - $pendek[$d]) * 100;
            }
        }
        $S['sbnsl'] = self::titik($slope, 1);

        $this->bursaDanArus($S, $P);
        $emp = $this->tekananValas($X, $infl, $cadev, $bi);
        $kurva = $this->kurva($X['E'], $B);
        self::kurvaTampil($X['E']['curve'], $B);
        $this->kuantitatif($X, $kurs, $bi, $infl, $pdb, $kurva);
        $this->rdg($X, $emp, $infl, $bi, $rdgAkhir);
        $this->kuadran($X, $pdb, $infl);
        $this->proyeksi($X, $dIdr, $idr);
        $X['per'] = ['idr' => self::hari($dIdr), 'bi' => self::hari($dBi), 'infl' => end($S['infl'])[0], 'gdp' => end($S['gdp'])[0], 'sbn' => self::hari($kurva['per']), 'cds' => end($S['cds'])[0], 'ihsg' => end($S['ihsg'])[0], 'stress' => end($S['stress'])[0], 'emp' => self::hari($X['E']['emp']['lastk'].'-15')];
        $this->lintasAset($X, $B, $kurs, $rate, $dIdr);

        return $X;
    }

    /** IHSG, arus asing kumulatif, drawdown, dan volatilitas 60 hari. */
    private function bursaDanArus(array &$S, array $P): void
    {
        $ihsg = self::peta($S['ihsg']);
        $lalu = end($ihsg);
        $akhir = array_key_last($ihsg);
        foreach ($P['ihsg'] as $d => $v) {
            // Akhir pekan dan angka yang persis sama dengan hari sebelumnya bukan penutupan baru.
            if ($d > $akhir && $v > 0 && gmdate('N', strtotime($d.' UTC')) < 6 && abs($v - $lalu) >= 0.02) {
                $ihsg[$d] = $lalu = $v;
            }
        }
        $S['ihsg'] = self::titik($ihsg, 2);

        $flow = self::peta($S['flow']);
        $jumlah = end($flow);
        $akhir = array_key_last($flow);
        foreach ($P['asing'] as $d => $v) {
            if ($d > $akhir) {
                $flow[$d] = $jumlah += $v / 1000;
            }
        }
        $S['flow'] = self::titik($flow, 2);

        $dd = self::peta($S['dd']);
        $vol = self::peta($S['vol']);
        $harian = array_filter($ihsg, fn ($d) => $d >= '2025-09-01', ARRAY_FILTER_USE_KEY);
        $hari = array_keys($harian);
        $r = St::imbal($harian);
        $puncak = 0;
        foreach ($ihsg as $d => $v) {
            $puncak = max($puncak, $v);
            if ($d >= '2025-09-01' && $d > array_key_last($dd)) {
                $dd[$d] = ($v / $puncak - 1) * 100;
            }
        }
        $volAkhir = array_key_last($vol);
        foreach ($hari as $i => $d) {
            if ($d > $volAkhir && $i >= 60) {
                $vol[$d] = St::simpangan(array_slice($r, $i - 60, 60)) * sqrt(252) * 100;
            }
        }
        $S['dd'] = self::titik($dd, 2);
        $S['vol'] = self::titik($vol, 1);
    }

    /** EMP = perubahan kurs + penurunan cadangan devisa + perubahan BI Rate, masing-masing dibagi simpangan bakunya. */
    private function tekananValas(array &$X, array $infl, array $cadev, array $bi): array
    {
        $kurs = [];
        foreach ($X['silang']['s']['IDR'] as [$h, $v]) {
            $kurs[substr(self::iso($h), 0, 7)] = (float) $v;
        }
        foreach ($X['S']['idr'] as [$h, $v]) {
            if (($b = substr(self::iso($h), 0, 7)) > '2026-11') {
                $kurs[$b] = $v;
            }
        }
        $bulan = array_values(array_filter(array_keys($cadev), fn ($d) => isset($kurs[substr($d, 0, 7)])));
        $baris = [];
        for ($i = 1, $n = count($bulan); $i < $n; $i++) {
            [$a, $b] = [$bulan[$i - 1], $bulan[$i]];
            if ($b < '2016-09-01') {
                continue;
            }
            $ra = self::pada($bi, self::akhirBulan($a));
            $baris[$b] = [100 * ($kurs[substr($b, 0, 7)] / $kurs[substr($a, 0, 7)] - 1), -100 * ($cadev[$b] / $cadev[$a] - 1), $ra === null ? 0 : (self::pada($bi, self::akhirBulan($b)) - $ra) * 100];
        }
        $w = array_map(fn ($j) => 1 / St::simpangan(array_column($baris, $j)), [0, 1, 2]);
        $emp = array_map(fn ($q) => $q[0] * $w[0] + $q[1] * $w[1] + $q[2] * $w[2], $baris);
        $v = array_values($emp);
        $ambang = St::rata($v) + 1.5 * St::simpangan($v);
        $X['S']['emp'] = self::titik($emp, 2);
        $X['E']['emp'] = ['last' => round(end($v), 2), 'avg3' => round(St::rata(array_slice($v, -3)), 2), 'thr' => round($ambang, 2), 'pct' => (int) round(St::persentil($v, end($v))), 'n_ep' => count(array_filter($v, fn ($x) => $x > $ambang)), 'lastk' => substr(array_key_last($emp), 0, 7), 'w' => array_map(fn ($x) => round($x, 3), $w)];

        return $emp;
    }

    /** Kurva SBN pada tanggal terakhir yang punya tenor 2, 5, dan 10 tahun, beserta skenario, carry, dan roll-down. */
    private function kurva(array &$E, array $B): array
    {
        $c = &$E['curve'];
        $per = '2026-12-02';
        $sama = array_keys(array_intersect_key($B['sbn_2y'] ?? [], $B['sbn_5y'] ?? [], $B['sbn_10y'] ?? []));
        $baru = $sama ? max($sama) : null;
        if ($baru > $per) {
            $lalu = self::iso(self::hari($baru) - 7);
            $pekan = array_values(array_filter($sama, fn ($d) => $d <= $lalu && $d > self::iso(self::hari($baru) - 15)));
            $isi = fn (?string $d) => array_map(fn ($t) => $d && in_array($t, [2, 5, 10], true) ? $B["sbn_{$t}y"][$d] : null, $c['ten']);
            $c['w1'] = $isi(end($pekan) ?: null);
            $c['now'] = $isi($baru);
            $per = $baru;
        }
        $Y = [];
        foreach ([2, 5, 10] as $t) {
            $Y[$t] = $c['now'][array_search($t, $c['ten'], true)];
        }
        $dur = array_map(fn ($t) => self::durasi($Y[$t], $t), [2 => 2, 5 => 5, 10 => 10]);
        // Roll-down 2Y nol karena tidak ada titik 1Y yang dipakai; tenor lain memakai sisipan lurus di 2Y, 5Y, 10Y.
        $roll = [2 => 0, 5 => ($Y[5] - $Y[2]) / 3 * $dur[5], 10 => ($Y[10] - $Y[5]) / 5 * $dur[10]];
        $geser = [['Paralel +50 bp', 50, 50, 50], ['Paralel −50 bp', -50, -50, -50], ['Bear flattener (BI naik 50 bp)', 50, 30, 15], ['Bull steepener (BI berbalik turun)', -50, -30, -15], ['Bear steepener (premi fiskal, CDS naik)', 10, 35, 60]];
        $E['scen'] = [
            'dur' => array_map(fn ($t) => round($dur[$t], 2), [2, 5, 10]),
            'rows' => array_map(fn ($g) => [$g[0], array_map(fn ($t, $dy) => round(-$dur[$t] * $dy / 100, 2), [2, 5, 10], array_slice($g, 1))], $geser),
            'carry' => array_map(fn ($t) => round($Y[$t] + $roll[$t], 2), [2, 5, 10]),
            'be' => array_map(fn ($t) => (int) floor(($Y[$t] + $roll[$t]) / $dur[$t] * 100 + 0.5), [2, 5, 10]),
            'roll' => array_map(fn ($t) => round($roll[$t], 2), [2, 5, 10]),
        ];

        $ust = $B['ust_10y'] ?? [];
        ksort($ust);
        $c['ust'][array_search(10, $c['ten'], true)] = self::pada($ust, max($per, array_key_last($ust) ?? '')) ?? $c['ust'][array_search(10, $c['ten'], true)];

        return ['per' => $per, 'y10' => $Y[10], 'ust10' => $c['ust'][array_search(10, $c['ten'], true)]];
    }

    /**
     * Kurva yang digambar. Tiap tenor memakai angka terakhirnya sendiri beserta tanggalnya, paling lama 14 hari sebelum
     * tenor yang paling baru. Tenor tanpa angka dikosongkan, tidak disisipkan dari tenor sebelahnya.
     */
    private static function kurvaTampil(array &$c, array $B): void
    {
        $tenor = [1, 2, 3, 5, 10, 15, 20, 30];
        $isi = array_filter(array_combine($tenor, array_map(fn ($t) => $B["sbn_{$t}y"] ?? [], $tenor)));
        $akhir = $isi ? max(array_map(fn ($m) => max(array_keys($m)), $isi)) : '';
        if ($akhir <= '2026-12-02') {
            return;
        }
        $ambil = function (int $t, string $sampai, int $jarak) use ($isi) {
            $dari = self::iso(self::hari($sampai) - $jarak);
            $d = array_filter(array_keys($isi[$t] ?? []), fn ($d) => $d <= $sampai && $d >= $dari);

            return $d ? max($d) : null;
        };
        $lama = fn (string $k) => array_combine($c['ten'], $c[$k]);
        [$ytd, $ust] = [$lama('ytd'), $lama('ust')];
        $pekan = self::iso(self::hari($akhir) - 7);
        $kini = array_map(fn ($t) => $ambil($t, $akhir, 14), $tenor);
        $lalu = array_map(fn ($t) => $ambil($t, $pekan, 7), $tenor);
        // Selisih 10Y dan 2Y hanya dari hari yang dimiliki dua-duanya, karena 10Y ditarik harian sedangkan 2Y tidak.
        $sama = array_filter(array_keys(array_intersect_key($isi[10] ?? [], $isi[2] ?? [])), fn ($d) => $d <= $akhir && $d >= self::iso(self::hari($akhir) - 14));
        $s = $sama ? max($sama) : null;
        $nilai = fn (array $tgl) => array_map(fn ($t, $d) => $d ? $isi[$t][$d] : null, $tenor, $tgl);
        $c = ['ten' => $tenor, 'now' => $nilai($kini), 'tgl' => $kini, 'w1' => $nilai($lalu), 'tglw1' => $lalu, 'selisih' => $s ? ['tgl' => $s, 'nilai' => round($isi[10][$s] - $isi[2][$s], 4)] : null,
            'ytd' => array_map(fn ($t) => $ytd[$t] ?? $isi[$t]['2025-12-31'] ?? null, $tenor), 'ust' => array_map(fn ($t) => $ust[$t] ?? null, $tenor)] + $c;
    }

    /** Durasi modifikasian obligasi par dengan kupon tahunan. */
    private static function durasi(float $y, int $n): float
    {
        $y /= 100;
        $atas = $bawah = 0;
        for ($t = 1; $t <= $n; $t++) {
            $pv = ($t < $n ? $y : 1 + $y) / (1 + $y) ** $t;
            $atas += $t * $pv;
            $bawah += $pv;
        }

        return $atas / $bawah / (1 + $y);
    }

    private function kuantitatif(array &$X, array $kurs, array $bi, array $infl, array $pdb, array $kurva): void
    {
        $S = &$X['S'];
        $Q = &$X['Q'];
        $ihsg = array_filter(self::peta($S['ihsg']), fn ($d) => $d >= '2025-09-01', ARRAY_FILTER_USE_KEY);
        $semua = self::peta($S['ihsg']);
        $flow = self::peta($S['flow']);
        $hIhsg = array_keys($ihsg);
        $vIhsg = array_values($ihsg);
        $hKurs = array_keys($kurs);
        $vKurs = array_values($kurs);
        $dI = end($hIhsg);
        $dK = end($hKurs);
        $mundur = fn (string $d, string $jarak) => gmdate('Y-m-d', strtotime($d.' '.$jarak.' UTC'));
        $akhirTahunLalu = fn (string $d) => ((int) substr($d, 0, 4) - 1).'-12-31';
        $ubah = fn (float $kini, ?float $dulu) => $dulu ? round(($kini / $dulu - 1) * 100, 2) : null;

        // Sesi bursa yang juga punya kurs: dasar korelasi, beta, dan volatilitas kurs.
        $sama = array_values(array_filter($hIhsg, fn ($d) => isset($kurs[$d])));
        $rI = St::imbal(array_map(fn ($d) => $ihsg[$d], $sama));
        $rK = St::imbal(array_map(fn ($d) => $kurs[$d], $sama));
        $kor = self::peta($S['corr']);
        $akhirKor = array_key_last($kor);
        foreach ($sama as $i => $d) {
            if ($d > $akhirKor && $i >= 60) {
                $kor[$d] = St::korelasi(array_slice($rI, $i - 60, 60), array_slice($rK, $i - 60, 60));
            }
        }
        $S['corr'] = self::titik($kor, 2);

        $r = St::imbal($vIhsg);
        $z = fn (array $v) => round((end($v) - St::rata(array_slice($v, -252))) / St::simpangan(array_slice($v, -252)), 2);
        $psn = fn (array $v) => (int) round(St::persentil(array_slice($v, -252), end($v)));
        $puncak = max($semua);
        $geserArus = [];
        for ($i = 1, $n = count($hIhsg); $i < $n; $i++) {
            if (isset($flow[$hIhsg[$i]], $flow[$hIhsg[$i - 1]])) {
                $geserArus[$i - 1] = $flow[$hIhsg[$i]] - $flow[$hIhsg[$i - 1]];
            }
        }
        $kini = end($vIhsg);
        $k = end($vKurs);
        $f = end($flow);
        $dF = array_key_last($flow);
        $volKurs = St::volatilitas($rK, 252);
        $Q = [
            'ihsg_vol20' => round(St::volatilitas($r, 20), 1), 'ihsg_vol60' => round(St::volatilitas($r, 60), 1), 'ihsg_vol1y' => round(St::volatilitas($r, 250), 1),
            'dd' => round(($kini / $puncak - 1) * 100, 1), 'peak' => $puncak, 'peak_d' => array_search($puncak, $semua),
            'corr_idr60' => round(end($kor), 2), 'corr_idr_all' => round(St::korelasi($rI, $rK), 2), 'beta_idr' => round(St::kovarian($rI, $rK) / St::simpangan($rK) ** 2, 2),
            'idr_vol20' => round(St::volatilitas($rK, 20), 1), 'idr_vol1y' => round($volKurs, 1), 'corr_flow' => round(St::korelasi(array_intersect_key($r, $geserArus), $geserArus), 2),
            'flow_ytd' => round($f - (self::pada($flow, $akhirTahunLalu($dF)) ?? 0), 1), 'flow_3m' => round($f - (self::pada($flow, $mundur($dF, '-3 months')) ?? 0), 1),
            'idr' => $k, 'idr_d' => $dK, 'idr_1m' => $ubah($k, $vKurs[count($vKurs) - 23] ?? null), 'idr_ytd' => $ubah($k, self::pada($kurs, $akhirTahunLalu($dK))), 'idr_1y' => $ubah($k, self::pada($kurs, $mundur($dK, '-1 year'))),
            'idr_max' => max($kurs), 'idr_max_d' => array_search(max($kurs), $kurs), 'idr_z' => $z($vKurs), 'idr_pct' => $psn($vKurs),
            'ihsg' => $kini, 'ihsg_1m' => $ubah($kini, $vIhsg[count($vIhsg) - 23] ?? null), 'ihsg_ytd' => $ubah($kini, self::pada($semua, $akhirTahunLalu($dI))), 'ihsg_1y' => $ubah($kini, self::pada($semua, $mundur($dI, '-1 year'))),
            'ihsg_z' => $z($vIhsg), 'ihsg_pct' => $psn($vIhsg),
        ];

        // Aturan Taylor, imbal hasil riil, dan carry
        $pi = end($infl);
        $rate = end($bi);
        $taylor = fn (float $netral, bool $celah = true) => round($netral + $pi + 0.5 * ($pi - self::TARGET) + ($celah ? 0.5 * (end($pdb) - self::POTENSI) : 0), 2);
        $selisih = $kurva['y10'] - $kurva['ust10'];
        $Q += [
            'taylor' => ['bi' => $rate, 'base' => $taylor(1.5), 'r1' => $taylor(1.0), 'r2' => $taylor(2.0), 'nogap' => $taylor(1.5, false)],
            'real_bi' => round($rate - $pi, 2), 'sbn' => $kurva['y10'], 'ust' => $kurva['ust10'], 'spread' => (int) round($selisih * 100), 'real_sbn' => round($kurva['y10'] - $pi, 2),
            'm2' => end($S['m2'])[1], 'cadev' => end($S['cadev'])[1],
        ];
        $X['E']['fxcarry'] = ['spread' => round($selisih, 2), 'idrvol' => $Q['idr_vol1y'], 'ratio' => round($selisih / $volKurs, 2), 'be_idr' => (int) round($k * (1 + $selisih / 100))];

        $this->stres($X, $kurs, $flow);
    }

    /** Rata-rata skor-z volatilitas IHSG, pelemahan rupiah 28 hari, drawdown, dan jual bersih asing 20 sesi. */
    private function stres(array &$X, array $kurs, array $flow): void
    {
        $vol = self::peta($X['S']['vol']);
        $dd = self::peta($X['S']['dd']);
        $fh = array_keys($flow);
        $fv = array_values($flow);
        $fi = array_flip($fh);
        $baris = [];
        foreach ($vol as $d => $v) {
            if (isset($kurs[$d], $fi[$d], $dd[$d]) && $fi[$d] >= 20) {
                $baris[$d] = [$v, 100 * ($kurs[$d] / self::pada($kurs, self::iso(self::hari($d) - 28)) - 1), -$dd[$d], $fv[$fi[$d] - 20] - $fv[$fi[$d]]];
            }
        }
        $skor = [];
        foreach ([0, 1, 2, 3] as $j) {
            $kol = array_column($baris, $j);
            [$m, $s] = [St::rata($kol), St::simpangan($kol)];
            $skor[$j] = array_map(fn ($x) => ($x - $m) / $s, $kol);
        }
        $total = [];
        foreach (array_keys($baris) as $i => $d) {
            $total[$d] = ($skor[0][$i] + $skor[1][$i] + $skor[2][$i] + $skor[3][$i]) / 4;
        }
        $akhir = end($total);
        $X['S']['stress'] = self::titik($total, 2);
        $raw = end($baris);
        $X['E']['stress'] = [
            'last' => round($akhir, 2), 'pct' => (int) round(St::persentil($total, $akhir)), 'comp' => array_map(fn ($z) => round(end($z), 2), $skor),
            'raw' => [round($raw[0], 1), round($raw[1], 2), round($raw[2], 2), round($raw[3], 2)], 'max' => round(max($total), 2), 'maxd' => array_search(max($total), $total),
        ];
    }

    /** Peluang naik, tahan, dan turun pada RDG berikutnya. Dilatih ulang tiap ada data baru, sejak Februari 2019. */
    private function rdg(array &$X, array $emp, array $infl, array $bi, string $rdgAkhir): void
    {
        $fitur = function (string $sampai) use ($emp, $infl) {
            $e = array_filter($emp, fn ($d) => $d <= $sampai, ARRAY_FILTER_USE_KEY);
            $p = array_filter($infl, fn ($d) => $d <= $sampai, ARRAY_FILTER_USE_KEY);

            return [St::rata(array_slice($e, -3)), end($p) - self::TARGET];
        };
        $x = $naik = $turun = [];
        $kini = array_key_last($emp);
        for ($b = '2019-02-01'; $b <= $kini; $b = self::awalBulan($b, 1)) {
            $lalu = self::awalBulan($b, -1);
            $beda = self::pada($bi, self::akhirBulan($b)) - self::pada($bi, self::akhirBulan($lalu));
            $x[$b] = $fitur($lalu);
            $naik[$b] = (int) ($beda > 0);
            $turun[$b] = (int) ($beda < 0);
        }
        $wn = St::logit(array_values($x), array_values($naik));
        $wt = St::logit(array_values($x), array_values($turun));
        [$a, $p] = $fitur('9999');
        $n = (int) round(St::peluang($wn, $a, $p));
        $t = (int) round(St::peluang($wt, $a, $p));
        $X['E']['bi_prob'] = ['hike' => $n, 'cut' => $t, 'hold' => 100 - $n - $t, 'wh' => array_map(fn ($v) => round($v, 3), $wn), 'wc' => array_map(fn ($v) => round($v, 3), $wt), 'n' => count($x), 'nh' => array_sum($naik), 'nc' => array_sum($turun)];
        foreach (self::RDG as $r) {
            if ($r[1] > $rdgAkhir) {
                $X['E']['bi_prob'] += ['rdg' => $r];
                break;
            }
        }

        $deret = ['2019-01-01' => $X['S']['phike'][0][1]];
        foreach ($x as $b => [$a, $p]) {
            $deret[$b] = St::peluang($wn, $a, $p);
        }
        $X['S']['phike'] = self::titik($deret, 1);
    }

    /** PDB per kuartal dan rata-rata inflasi tiga bulannya. */
    private function kuadran(array &$X, array $pdb, array $infl): void
    {
        $isi = [];
        foreach (array_slice($pdb, -9, null, true) as $d => $v) {
            $t = array_filter([$infl[$d] ?? null, $infl[self::awalBulan($d, -1)] ?? null, $infl[self::awalBulan($d, -2)] ?? null], fn ($q) => $q !== null);
            if (count($t) === 3) {
                $isi[] = [self::hari($d), $v, round(St::rata($t), 2)];
            }
        }
        $X['E']['quad'] = $isi;
    }

    /** AR(1) berjangkar untuk inflasi dan PDB, random walk untuk kurs. */
    private function proyeksi(array &$X, string $dIdr, float $idr): void
    {
        $S = &$X['S'];
        $ar = function (array $titik, array $latih, float $jangkar, int $langkah, int $jumlah, array $tab) {
            [$phi, $sig] = St::ar1($latih);
            [$h, $x] = end($titik);
            $var = 0;
            $fc = [];
            $kini = $x;
            for ($k = 1; $k <= $jumlah; $k++) {
                $kini = (1 - $phi) * $jangkar + $phi * $kini;
                $var = $phi ** 2 * $var + $sig ** 2;
                $s = sqrt($var);
                $fc[] = [self::hari(self::awalBulan(self::iso($h), $k * $langkah)), ...array_map(fn ($v) => round($v, 3), [$kini, $kini - $s, $kini + $s, $kini - 1.96 * $s, $kini + 1.96 * $s])];
            }

            return ['hist' => array_values(array_filter($titik, fn ($p) => $p[0] >= 18993)), 'fc' => $fc, 'phi' => round($phi, 3), 'lastd' => $h, 'last' => $x, 'tab' => array_combine($tab, array_map(fn ($k) => $fc[$k - 1], $tab))];
        };
        $X['P']['infl'] = $ar($S['infl'], array_column($S['infl'], 1), self::TARGET, 1, 12, [3, 6, 12]);
        // Q1 2020 sampai Q4 2021 dikeluarkan dari latihan karena pandemi.
        $normal = array_column(array_filter($S['gdp'], fn ($p) => $p[0] < 18262 || $p[0] >= 18993), 1);
        $X['P']['gdp'] = $ar($S['gdp'], $normal, self::POTENSI, 3, 4, [1, 2, 4]);

        $bulan = [];
        foreach ($X['silang']['s']['IDR'] as [$h, $v]) {
            $bulan[substr(self::iso($h), 0, 7)] = (float) $v;
        }
        foreach ($S['idr'] as [$h, $v]) {
            if (($b = substr(self::iso($h), 0, 7)) > '2026-11') {
                $bulan[$b] = $v;
            }
        }
        $sig = St::simpangan(array_slice(St::imbal($bulan), -36));
        $fc = [];
        for ($k = 1; $k <= 12; $k++) {
            $s = $sig * sqrt($k);
            $fc[] = [self::hari(self::awalBulan($dIdr, $k)), ...array_map(fn ($v) => (int) round($v), [$idr, $idr * exp(-$s), $idr * exp($s), $idr * exp(-1.96 * $s), $idr * exp(1.96 * $s)])];
        }
        $X['P']['idr'] = ['hist' => array_values(array_filter($S['idr'], fn ($p) => $p[0] >= 18993)), 'fc' => $fc, 'sig' => round($sig * 100, 2), 'lastd' => self::hari($dIdr), 'last' => $idr, 'tab' => [3 => $fc[2], 6 => $fc[5], 12 => $fc[11]]];
    }

    /** Deret bulanan Quant Lab: bulan baru ditambahkan, lalu korelasinya dihitung ulang. */
    private function lintasAset(array &$X, array $B, array $kurs, float $rate, string $per): void
    {
        $L = &$X['silang'];
        $S = $X['S'];
        $isi = [
            'INF' => $S['infl'], 'CADEV' => $S['cadev'], 'M2ID' => $S['m2'], 'EMP' => $S['emp'], 'PHK' => $S['phike'], 'IHSG' => $S['ihsg'], 'SBN10' => $S['sbn'], 'CDS' => $S['cds'],
            'IDR' => self::titik($kurs), 'BI' => [[self::hari($per), $rate]], 'Y10' => self::titik($B['ust_10y'] ?? []), 'WTI' => self::titik($B['wti'] ?? []),
            'EFFR' => self::titik($B['effr'] ?? []), 'DXR' => self::titik($B['dxr_broad'] ?? []), 'CU' => self::titik($B['copper'] ?? []),
        ];
        $bi = self::peta($S['bi']);
        $isi['BIFF'] = array_map(fn ($p) => [$p[0], round(self::pada($bi, self::iso($p[0])) - $p[1], 2)], $isi['EFFR']);
        foreach ($isi as $k => $titik) {
            $m = [];
            foreach ($L['s'][$k] as [$h, $v]) {
                $m[substr(self::iso($h), 0, 7)] = $v;
            }
            // Deret ini ikut angka di grafiknya sendiri, supaya koreksi dan revisi terbaca juga di Quant Lab.
            $ulang = in_array($k, ['EMP', 'PHK', 'INF', 'CADEV', 'M2ID', 'IHSG'], true);
            foreach ($titik as [$h, $v]) {
                $b = substr(self::iso($h), 0, 7);
                if ($ulang || $b > '2026-11' || ! isset($m[$b]) && $b > '2016-06') {
                    $m[$b] = $v;
                }
            }
            ksort($m);
            $L['s'][$k] = array_map(fn ($b, $v) => [self::hari(self::akhirBulan($b.'-01')), $v], array_keys($m), $m);
            $L['last'][$k] = array_key_last($m);
        }
        self::korelasiPasangan($L);
    }

    /** Hitung ulang korelasi tiap pasangan di Quant Lab dari deret bulanannya. */
    public static function korelasiPasangan(array &$L): void
    {
        // Harga yang berhenti di awal bulan tidak dipasangkan dengan harga akhir bulan yang sama.
        $beda = function (string $a, string $b, string $k) use ($L) {
            $t = array_map(fn ($s) => str_starts_with($d = $L['tgl'][$s] ?? '', $k) ? $d : self::akhirBulan($k.'-01'), [$a, $b]);

            return abs(self::hari($t[0]) - self::hari($t[1])) > 7;
        };
        foreach ($L['ch'] as &$c) {
            $b = [];
            foreach ($L['s'][$c['b']] as [$h, $v]) {
                $b[substr(self::awalBulan(self::iso($h), $c['lag']), 0, 7)] = $v;
            }
            $x = $y = [];
            foreach ($L['s'][$c['a']] as [$h, $v]) {
                if (isset($b[$k = substr(self::iso($h), 0, 7)]) && ($c['lag'] || ! $beda($c['a'], $c['b'], $k))) {
                    $x[$k] = $v;
                    $y[$k] = $b[$k];
                }
            }
            if (count($x) >= 12) {
                $c['c'] = round(St::korelasi($x, $y), 2);
                $c['c36'] = round(St::korelasi(array_slice($x, -36), array_slice($y, -36)), 2);
                $c['n0'] = array_key_first($x);
                if ($c['d']) {
                    $c['d'] = [round(end($x) - end($y), 2), array_key_last($x), $c['d'][2]];
                }
            }
        }
    }
}
