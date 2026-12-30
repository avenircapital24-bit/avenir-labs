<?php

namespace App\Services\LaporanKeuangan;

use App\Services\CurrencyExchangeService;
use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pos laba rugi langsung dari xlsx, dua kolomnya: periode laporan dan periode yang sama setahun sebelumnya. Dihitung saat dibaca, tidak ada tabel yang diubah.
 *
 * Dipakai melengkapi emiten_financials, yang hanya menyimpan kolom periode berjalan dan di laporan lama ada yang pendapatannya kosong atau terambil dari baris lain.
 * Kolom tahun sebelumnya di laporan 2022 juga jadi bahan TTM 1Q22 sampai 3Q22: setahun 2021 + 3M22 - 3M21.
 */
class AngkaLaporan
{
    public const POS = ['revenue', 'gross_profit', 'profit_before_tax', 'net_profit', 'net_profit_parent'];
    private const BARIS = [
        'penjualan dan pendapatan usaha' => 'revenue',
        'jumlah laba bruto' => 'gross_profit',
        'jumlah laba (rugi) sebelum pajak penghasilan' => 'profit_before_tax',
        'jumlah laba (rugi)' => 'net_profit',
        'laba (rugi) yang dapat diatribusikan ke entitas induk' => 'net_profit_parent',
    ];
    private const KUARTAL = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4];
    /** Baris ringkasan sebesar ini dibanding pembandingnya bukan sekadar disajikan ulang, tapi baris atau satuannya keliru. */
    private const BEDA_BARIS = 3;
    /** Kumulatif yang turun lebih dari ini di tahun yang sama bukan koreksi. */
    private const TURUN = 0.9;

    /**
     * @param array<int, array<string, ?float>> $kini kunci tahun x 4 + kuartal, kumulatif, satuan penuh dalam mata uang laporannya
     * @param array<int, array<string, ?float>> $lalu dari kolom pembanding laporan setahun sesudahnya
     * @param array<int, object> $laporan hasil MataUangLaporan::laporan
     * @param array<int, float> $ekuitasAwal ekuitas akhir tahun sebelumnya menurut neraca tiap laporan, untuk mengetahui laporan mana yang disajikan ulang
     */
    private function __construct(private array $kini, private array $lalu, public readonly array $laporan, private array $ekuitasAwal = []) {}

    /** @var array<int, bool> */
    private array $adaKurs = [];

    public static function untuk(string $kode): self
    {
        if (!Schema::hasTable('fs_filings') || !($laporan = MataUangLaporan::laporan($kode))) {
            return new self([], [], []);
        }
        $mataUang = array_column($laporan, 'mata_uang', 'id');
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'income')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->whereNotNull('v.normalized_numeric')->where('v.normalized_numeric', '!=', 0)->orderBy('f.id')->orderBy('l.source_order')
            ->get(['f.id', 'f.fiscal_year', 'f.quarter', 's.sheet_name', 'l.source_order', 'l.original_label_id as label', 'v.is_comparative', 'v.normalized_numeric as nilai']);
        $kini = $lalu = [];
        foreach ($baris->groupBy('id') as $id => $isi) {
            $satu = $isi->first();
            if (!($q = self::KUARTAL[$satu->quarter] ?? null)) {
                continue;
            }
            $k = $satu->fiscal_year * 4 + $q;
            foreach (self::baca($isi, (string) $satu->sheet_name) as $banding => $nilai) {
                $nilai['dolar'] = ($mataUang[$id] ?? 'IDR') === 'USD';
                $banding ? $lalu[$k - 4] = $nilai : $kini[$k] = $nilai;
            }
        }

        $ekuitas = [];
        foreach (DB::table('fs_filings as f')->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'balance')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->where('l.original_label_id', 'Jumlah ekuitas')->where('v.is_comparative', true)->whereNotNull('v.normalized_numeric')
            ->get(['f.fiscal_year', 'f.quarter', 'v.normalized_numeric as nilai']) as $b) {
            $ekuitas[$b->fiscal_year * 4 + (self::KUARTAL[$b->quarter] ?? 0)] = (float) $b->nilai;
        }

        return new self($kini, $lalu, $laporan, $ekuitas);
    }

    /** @return array{0: array<string, ?float>, 1: array<string, ?float>} kolom berjalan dan kolom pembanding */
    private static function baca(Collection $isi, string $lembar): array
    {
        $hasil = [array_fill_keys(self::POS, null), array_fill_keys(self::POS, null)];
        $keuangan = preg_match('/^([4568])\d{6}/', $lembar, $m) ? (int) $m[1] : 0;
        $selesai = false;
        $bunga = [null, null];
        foreach ($isi->groupBy('source_order')->sortKeys() as $sel) {
            $label = mb_strtolower(trim((string) $sel->first()->label));
            $pos = self::BARIS[$label] ?? null;
            // Emiten keuangan tidak punya satu baris pendapatan. Definisinya sama dengan pendapatan_emiten_keuangan di parse_idx_xbrl.py: pos pendapatan berurutan dari atas.
            $pendapatan = $keuangan && !$selesai && preg_match('/^(pendapatan|penerimaan)/', $label);
            $selesai = $selesai || !$pendapatan;
            foreach ($sel as $s) {
                $n = (int) (bool) $s->is_comparative;
                if ($pendapatan) {
                    $hasil[$n]['revenue'] += (float) $s->nilai;
                } elseif ($pos && !($keuangan && $pos === 'revenue')) {
                    $hasil[$n][$pos] ??= (float) $s->nilai;
                } elseif ($keuangan === 4 && preg_match('/^(beban bunga|hak pihak ketiga)/', $label)) {
                    $bunga[$n] += abs((float) $s->nilai);
                }
            }
        }
        foreach ($hasil as $n => &$h) {
            $h['net_profit_parent'] ??= $h['net_profit'];
            if ($keuangan === 4 && $h['revenue'] !== null) {
                $h['gross_profit'] = $h['revenue'] - (float) $bunga[$n];
            }
        }

        return $hasil;
    }

    /** @return array<int, float> total aset rupiah penuh dari xlsx yang melapor rupiah, kunci tahun x 4 + kuartal */
    public function aset(): array
    {
        return array_map(fn ($l) => $l->aset * $l->skala, array_filter($this->laporan, fn ($l) => $l->mata_uang === 'IDR'));
    }

    /** Kumulatif satu periode dalam rupiah penuh: laporannya sendiri, lalu kolom pembanding laporan setahun sesudahnya. Null kalau tidak ada, atau kurs tahun itu belum ada di CMS. */
    public function rupiah(string $pos, int $tahun, int $q, ?float $kurs = null): ?float
    {
        foreach ([$this->kini, $this->lalu] as $sumber) {
            $isi = $sumber[$tahun * 4 + $q] ?? null;
            if (isset($isi[$pos])) {
                if (!$isi['dolar']) {
                    return $isi[$pos];
                }

                return $this->adaKurs($tahun, $q) ? $isi[$pos] * ($kurs ?? CurrencyExchangeService::rataSejakAwalTahun($tahun, $q)) : null;
            }
        }

        return null;
    }

    /**
     * Baris pengganti untuk kuartal yang tidak ada di ringkasan, dalam satuan penuh dan mata uang laporannya. Dipakai menghitung selisih kuartal sebelahnya:
     * tanpa 6M25, 3Q25 tidak bisa dihitung dari 9M25, padahal 6M25 ada di kolom pembanding laporan 2Q26.
     */
    public function baris(int $tahun, int $q, bool $dolar): ?object
    {
        foreach ([$this->kini, $this->lalu] as $sumber) {
            if (($isi = $sumber[$tahun * 4 + $q] ?? null) && $isi['dolar'] === $dolar) {
                return (object) (array_intersect_key($isi, array_flip(self::POS)) + ['year' => $tahun, 'quarter' => "Q{$q}", 'period' => null, 'currency' => $dolar ? 'USD' : 'IDR', 'unit' => 'full', 'total_assets' => null, 'total_equity' => null]);
            }
        }

        return null;
    }

    /** Satu kuartal dalam rupiah penuh, dari selisih dua kumulatif. */
    public function kuartal(string $pos, int $tahun, int $q): ?float
    {
        $kurs = CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}")['avg'];
        $kini = $this->rupiah($pos, $tahun, $q, $kurs);
        $awal = $q === 1 ? 0.0 : $this->rupiah($pos, $tahun, $q - 1, $kurs);

        return $kini === null || $awal === null || $pos === 'revenue' && $kini < $awal ? null : $kini - $awal;
    }

    /**
     * Setahun lalu dari kolom pembanding laporan tahunan, dan periode sama tahun lalu dari laporan kuartal ini, hanya boleh dikurangkan kalau penyajiannya sama.
     * Tandanya ekuitas akhir tahun lalu di kedua neraca itu. Kalau salah satunya tidak ada, dianggap sama. Pindah pos di dalam laba rugi saja tidak terlihat dari sini.
     */
    public function sedasar(int $tahun, int $q): bool
    {
        [$a, $b] = [$this->ekuitasAwal[$tahun * 4 + $q] ?? null, $this->ekuitasAwal[$tahun * 4 + 4] ?? null];

        return isset($this->kini[($tahun - 1) * 4 + 4]) || !$a || !$b || abs($a - $b) <= abs($b) * 0.005;
    }

    private function adaKurs(int $tahun, int $q): bool
    {
        return $this->adaKurs[$tahun * 4 + $q] ??= !array_filter(range(1, $q), fn ($n) => CurrencyExchangeService::getQuarterRates($tahun, "Q{$n}")['source'] === 'default_fallback');
    }

    /**
     * Baris ringkasan (sudah satuan penuh) dengan pos laba rugi yang benar:
     * 1. yang punya xlsx-nya sendiri mengikuti xlsx itu;
     * 2. baris yang isinya ternyata satu kuartal, bukan kumulatif (ANTM 4Q24), dikosongkan pos laba rugi dan arus kasnya;
     * 3. pos yang kosong, atau jelas terambil dari baris lain, diisi kolom pembanding laporan setahun sesudahnya.
     */
    public function lengkapi(Collection $daftar, bool $tahunan = false): Collection
    {
        $ke = fn (object $r) => (int) $r->year * 4 + ($tahunan ? 4 : (preg_match('/([1-4])/', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4));
        $peta = [];
        $daftar = $daftar->map(function ($r) use ($ke, &$peta) {
            $k = $ke($r);
            $xlsx = $this->kini[$k] ?? null;
            if ($xlsx && $xlsx['dolar'] === MataUangLaporan::dolar($r)) {
                $r = self::isi($r, $xlsx, fn ($lama, $baru) => abs((float) $lama - $baru) > abs($baru) * 0.005 + 1);
                $r->dari_xlsx = true;
            }

            return $peta[$k] = $r;
        });

        return $daftar->map(function ($r) use ($ke, $peta, $tahunan) {
            $k = $ke($r);
            $sebelum = !$tahunan && ($k - 1) % 4 ? $peta[$k - 1] ?? null : null;
            if ($sebelum && empty($r->dari_xlsx) && self::satuKuartal($r, $sebelum)) {
                $r = clone $r;
                foreach (\App\Services\FinancialScalingService::posArus() as $pos) {
                    if (property_exists($r, $pos)) {
                        $r->$pos = null;
                    }
                }
                $r->eps = null;
                $r->satu_kuartal = true;
            }
            $lalu = $this->lalu[$k] ?? null;
            if ($lalu && empty($r->dari_xlsx) && $lalu['dolar'] === MataUangLaporan::dolar($r)) {
                $r = self::isi($r, $lalu, fn ($lama, $baru, $pos) => $pos === 'revenue' && $baru > 0 && ($lama <= 0 || max($lama / $baru, $baru / $lama) > self::BEDA_BARIS));
            }

            return $r;
        });
    }

    /** Laporan IDX selalu kumulatif. Pendapatan, laba sebelum pajak, dan laba bersih yang semuanya lebih kecil dari periode sebelumnya berarti barisnya hanya satu kuartal. */
    private static function satuKuartal(object $r, object $sebelum): bool
    {
        if (($r->data_source ?? null) === 'yfinance_tv' || ($sebelum->data_source ?? null) === 'yfinance_tv') {
            return false;
        }
        $bukti = 0;
        foreach (['revenue', 'gross_profit', 'profit_before_tax', 'net_profit'] as $pos) {
            [$a, $b] = [(float) ($r->$pos ?? 0), (float) ($sebelum->$pos ?? 0)];
            if ($a == 0 || $b == 0) {
                continue;
            }
            if ($a / $b >= self::TURUN || $a / $b <= 0) {
                return false;
            }
            $bukti++;
        }

        return $bukti >= 2 && ($r->revenue ?? 0) > 0 && ($sebelum->revenue ?? 0) > 0;
    }

    private static function isi(object $r, array $sumber, callable $ganti): object
    {
        $r = clone $r;
        foreach (self::POS as $pos) {
            if ($sumber[$pos] !== null && (!isset($r->$pos) || $ganti((float) $r->$pos, $sumber[$pos], $pos))) {
                $r->$pos = $sumber[$pos];
            }
        }

        return $r;
    }
}
