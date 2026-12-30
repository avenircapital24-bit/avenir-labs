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
    /** Akun beban dan pendapatan lain yang ikut dibawa saat satu periode seluruhnya diambil dari xlsx. Emiten keuangan memakai lembar lain, jadi tidak dibaca. */
    private const RINCIAN = [
        'beban penjualan' => 'selling_expenses',
        'beban umum dan administrasi' => 'general_admin_expenses',
        'pendapatan lainnya' => 'other_operating_income',
        'beban lainnya' => 'other_operating_expenses',
        'pendapatan keuangan' => 'finance_income',
        'beban bunga dan keuangan' => 'interest_expense',
        'bagian atas laba (rugi) entitas asosiasi yang dicatat dengan menggunakan metode ekuitas' => 'share_profit_associate',
        'bagian atas laba (rugi) entitas ventura bersama yang dicatat menggunakan metode ekuitas' => 'share_profit_jv',
        'beban pajak final' => 'final_tax_expense',
    ];
    private const NERACA = [
        'jumlah aset' => 'total_assets', 'jumlah liabilitas' => 'total_liabilities', 'jumlah ekuitas' => 'total_equity', 'kas dan setara kas' => 'cash_and_equivalents',
        'jumlah aset lancar' => 'current_assets', 'jumlah aset tidak lancar' => 'non_current_assets',
        'jumlah liabilitas jangka pendek' => 'short_term_liabilities', 'jumlah liabilitas jangka panjang' => 'long_term_liabilities',
    ];
    private const ARUS_KAS = [
        'jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi' => 'operating_cash_flow', 'jumlah arus kas bersih dari (untuk) aktivitas operasi' => 'operating_cash_flow',
        'jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi' => 'investing_cash_flow', 'jumlah arus kas bersih dari (untuk) aktivitas investasi' => 'investing_cash_flow',
        'jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan' => 'financing_cash_flow', 'jumlah arus kas bersih dari (untuk) aktivitas pendanaan' => 'financing_cash_flow',
    ];
    /** Kartu Fundamental mulai dari 1Q22. */
    private const AWAL = 2022 * 4 + 1;
    private const KUARTAL = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4];
    /** Baris ringkasan sebesar ini dibanding pembandingnya bukan sekadar disajikan ulang, tapi baris atau satuannya keliru. */
    private const BEDA_BARIS = 3;
    /** Pendapatan per kuartal yang kurang dari seperlima puluh angka terkecil di xlsx sekitarnya. */
    private const JAUH = 50;
    /** Bank, asuransi, sekuritas dan pembiayaan pendapatannya tidak bermusim, dan ringkasannya hanya memuat sebagian pos pendapatannya (ARTO 2Q26). */
    private const JAUH_KEUANGAN = 5;
    /** Pendapatan di ringkasan yang kurang dari xlsx-nya sebesar ini hanya memuat sebagian posnya. */
    private const SEBAGIAN = 1.5;
    /** Selisih total aset ringkasan dari xlsx periode yang sama, yang berarti barisnya bukan dari laporan itu. Pelapor dolar lebih longgar, karena sebagian barisnya sudah dirupiahkan dengan kurs lain. */
    private const LAPORAN_LAIN = ['IDR' => 0.01, 'USD' => 0.05];
    /** Kumulatif yang turun lebih dari ini di tahun yang sama bukan koreksi. */
    private const TURUN = 0.9;

    /**
     * @param array<int, array<string, ?float>> $kini kunci tahun x 4 + kuartal, kumulatif, satuan penuh dalam mata uang laporannya
     * @param array<int, array<string, ?float>> $lalu dari kolom pembanding laporan setahun sesudahnya
     * @param array<int, object> $laporan hasil MataUangLaporan::laporan
     * @param array<int, array<string, float>> $posisi neraca dan arus kas periode berjalan
     * @param array<int, array<string, float>> $posisiLalu dari kolom pembanding: arus kas setahun sebelumnya, neraca akhir tahun sebelumnya
     * @param array<int, float> $ekuitasAwal ekuitas akhir tahun sebelumnya menurut neraca tiap laporan, untuk mengetahui laporan mana yang disajikan ulang
     */
    private function __construct(private array $kini, private array $lalu, public readonly array $laporan, private array $ekuitasAwal = [], private array $posisi = [], private array $posisiLalu = [], private bool $keuangan = false) {}

    /** @var array<int, bool> */
    private array $adaKurs = [];
    /** Emiten keuangan yang pendapatan di ringkasannya lebih sering kurang dari xlsx-nya daripada sama. Yang tanpa xlsx dan pembanding lalu dikosongkan, karena posnya lain. */
    private bool $sebagian = false;

    public static function untuk(string $kode): self
    {
        if (!Schema::hasTable('fs_filings') || !($laporan = MataUangLaporan::laporan($kode))) {
            return new self([], [], []);
        }
        $mataUang = array_column($laporan, 'mata_uang', 'id');
        $kali = array_filter(array_column($laporan, 'kali', 'id'), fn ($x) => $x != 1);
        $luruskan = fn ($b) => isset($kali[$b->id]) ? $b->nilai *= $kali[$b->id] : null;
        $ditahan = LaporanTertukar::ditahan($kode);
        $geser = MataUangLaporan::geser($kode) * 4;
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'income')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->whereNotIn('f.id', $ditahan)->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->whereNotNull('v.normalized_numeric')->where('v.normalized_numeric', '!=', 0)->orderBy('f.id')->orderBy('l.source_order')
            ->get(['f.id', 'f.fiscal_year', 'f.quarter', 's.sheet_name', 'l.source_order', 'l.original_label_id as label', 'v.is_comparative', 'v.normalized_numeric as nilai'])->each(function ($b) use ($luruskan) {
                $luruskan($b);
            });
        $kini = $lalu = [];
        $keuangan = false;
        foreach ($baris->groupBy('id') as $id => $isi) {
            $satu = $isi->first();
            if (!($q = self::KUARTAL[$satu->quarter] ?? null)) {
                continue;
            }
            $k = $satu->fiscal_year * 4 + $q + $geser;
            $keuangan = $keuangan || preg_match('/^[4568]\d{6}/', (string) $satu->sheet_name);
            foreach (self::baca($isi, (string) $satu->sheet_name) as $banding => $nilai) {
                $nilai['dolar'] = ($mataUang[$id] ?? 'IDR') === 'USD';
                $banding ? $lalu[$k - 4] = $nilai : $kini[$k] = $nilai;
            }
        }

        $ekuitas = $posisi = $posisiLalu = [];
        foreach (DB::table('fs_filings as f')->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->whereIn('s.statement_type', ['balance', 'cashflow'])->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->whereNotIn('f.id', $ditahan)->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->where(fn ($q) => $q->where('l.original_label_id', 'like', 'Jumlah %')->orWhere('l.original_label_id', 'Kas dan setara kas'))->whereNotNull('v.normalized_numeric')
            ->orderBy('f.fiscal_year')->orderBy('f.quarter')->orderBy('l.source_order') // FY lebih dulu dari Q1
            ->get(['f.id', 'f.fiscal_year', 'f.quarter', 's.statement_type', 'l.original_label_id as label', 'v.is_comparative', 'v.normalized_numeric as nilai']) as $b) {
            $luruskan($b);
            $neraca = $b->statement_type === 'balance';
            $pos = ($neraca ? self::NERACA : self::ARUS_KAS)[mb_strtolower(trim((string) $b->label))] ?? null;
            if (!$pos || !($q = self::KUARTAL[$b->quarter] ?? null)) {
                continue;
            }
            $k = $b->fiscal_year * 4 + $q + $geser;
            if (!$b->is_comparative) {
                $posisi[$k][$pos] ??= (float) $b->nilai;
                continue;
            }
            $posisiLalu[$neraca ? $k - $q : $k - 4][$pos] ??= (float) $b->nilai;
            if ($pos === 'total_equity') {
                $ekuitas[$k] ??= (float) $b->nilai;
            }
        }

        return new self($kini, $lalu, $laporan, $ekuitas, $posisi, $posisiLalu, $keuangan);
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
                } elseif (!$keuangan && ($rinci = self::RINCIAN[$label] ?? null)) {
                    $hasil[$n][$rinci] ??= (float) $s->nilai;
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

    /** Rumusnya sama dengan op_profit di parse_idx_xbrl.py. */
    private static function labaUsaha(array $r): ?float
    {
        return isset($r['gross_profit']) && (isset($r['selling_expenses']) || isset($r['general_admin_expenses']))
            ? $r['gross_profit'] - abs($r['selling_expenses'] ?? 0) - abs($r['general_admin_expenses'] ?? 0) + abs($r['other_operating_income'] ?? 0) - abs($r['other_operating_expenses'] ?? 0) : null;
    }

    /** @return array<int, float> total aset rupiah penuh dari xlsx yang melapor rupiah, kunci tahun x 4 + kuartal */
    public function aset(): array
    {
        return array_map(fn ($l) => $l->aset * $l->skala, array_filter($this->laporan, fn ($l) => $l->mata_uang === 'IDR'));
    }

    /** @return array<int, float> laba bersih rupiah penuh, kolom berjalan dulu lalu kolom pembanding */
    public function laba(): array
    {
        return array_filter(array_map(fn ($isi) => $isi['dolar'] ? null : $isi['net_profit'], $this->kini)) + array_filter(array_map(fn ($isi) => $isi['dolar'] ? null : $isi['net_profit'], $this->lalu));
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
     * Baris pengganti untuk kuartal yang tidak ada di ringkasan, dalam satuan penuh dan mata uang laporannya. Dipakai My Avenir menghitung selisih kuartal sebelahnya:
     * tanpa 6M25, 3Q25 tidak bisa dihitung dari 9M25, padahal 6M25 ada di kolom pembanding laporan 2Q26.
     */
    public function baris(int $tahun, int $q, bool $dolar): ?object
    {
        foreach ([$this->kini, $this->lalu] as $pembanding => $sumber) {
            if (($isi = $sumber[$tahun * 4 + $q] ?? null) && $isi['dolar'] === $dolar) {
                return (object) (array_intersect_key($isi, array_flip(self::POS)) + ['year' => $tahun, 'quarter' => "Q{$q}", 'period' => null, 'currency' => $dolar ? 'USD' : 'IDR', 'unit' => 'full', 'total_assets' => null, 'total_equity' => null, 'dari_pembanding' => (bool) $pembanding]);
            }
        }

        return null;
    }

    /**
     * Periode yang tidak ada di ringkasan padahal angkanya ada di xlsx: dari laporannya sendiri, kalau tidak ada dari kolom pembanding laporan setahun sesudahnya.
     * Satuan penuh, mata uang laporannya. Kolom pembanding tidak memuat neraca kuartalannya, jadi neraca Q1 sampai Q3 dari situ kosong.
     *
     * @param list<int> $ada periode yang sudah ada, tahun x 4 + kuartal
     * @param array<string, mixed> $kolom bentuk baris ringkasan
     * @param ?string $tercatat hari pertama diperdagangkan. Kuartal di depan riwayat yang berakhir sebelum itu, atau yang tidak bisa diselisihkan dan tidak dibutuhkan kuartal sesudahnya, tidak ditambahkan
     * @return array<int, object> kunci tahun x 4 + kuartal
     */
    public function susulan(array $ada, ?bool $dolar, array $kolom, ?string $tercatat = null): array
    {
        $calon = array_unique([...array_keys($this->kini), ...array_keys($this->lalu)]);
        $awal = min([PHP_INT_MAX, ...$ada, ...array_keys($this->kini)]);
        $hasil = [];
        foreach (array_diff($calon, $ada) as $k) {
            [$tahun, $q] = [intdiv($k - 1, 4), ($k - 1) % 4 + 1];
            $sendiri = isset($this->kini[$k]) && ($dolar === null || $this->kini[$k]['dolar'] === $dolar);
            $isi = $sendiri ? $this->kini[$k] : $this->lalu[$k] ?? null;
            if ($k < self::AWAL || !$isi || $dolar !== null && $isi['dolar'] !== $dolar || ($isi['revenue'] ?? $isi['net_profit']) === null
                || !$sendiri && $k < $awal && ($tercatat && sprintf('%d-%02d-31', $tahun, $q * 3) < $tercatat || array_diff(range($k - $q + 1, $k), $calon, $ada) && ($q === 4 || !in_array($k + 1, $ada, true)))) {
                continue;
            }
            $hasil[$k] = $this->barisPeriode($k, $sendiri, $kolom);
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * Periode yang tidak ditampilkan (sebelum tercatat di bursa) tapi dibutuhkan untuk menghitung kuartal sesudahnya: 4Q24 AADI adalah setahun 2024 dikurangi 9M24,
     * dua-duanya ada di kolom pembanding.
     */
    public function bantuan(int $tahun, int $q, bool $dolar, array $kolom): ?object
    {
        $k = $tahun * 4 + $q;
        foreach (['kini', 'lalu'] as $sumber) {
            if (($this->$sumber[$k]['dolar'] ?? null) === $dolar) {
                return $this->barisPeriode($k, $sumber === 'kini', $kolom);
            }
        }

        return null;
    }

    private function barisPeriode(int $k, bool $sendiri, array $kolom): object
    {
        $isi = $sendiri ? $this->kini[$k] : $this->lalu[$k];
        $r = array_diff_key($isi, ['dolar' => 1]) + ($sendiri ? $this->posisi[$k] ?? [] : []) + ($this->posisiLalu[$k] ?? []);
        $r['finance_cost'] = $r['interest_expense'] ?? null;
        $r['operating_profit'] = self::labaUsaha($r);

        return (object) ($r + ['id' => -$k, 'year' => intdiv($k - 1, 4), 'quarter' => 'Q' . (($k - 1) % 4 + 1), 'period' => null, 'period_type' => 'Quarterly', 'currency' => $isi['dolar'] ? 'USD' : 'IDR', 'unit' => 'full',
            'data_source' => 'xlsx', 'satuan_pasti' => true, 'dari_xlsx' => $sendiri, 'dari_pembanding' => !$sendiri] + array_fill_keys(array_keys($kolom), null));
    }

    /**
     * Ekuitas akhir tahun itu menurut laporan asal barisnya. Dua kumulatif hanya boleh dikurangkan kalau ini sama: laporan yang disajikan ulang mengubahnya.
     * Null kalau tidak diketahui. Pindah pos di dalam laba rugi saja tidak terlihat dari sini.
     */
    public function dasar(int $tahun, int $q, bool $pembanding): ?float
    {
        return $pembanding ? $this->ekuitasAwal[($tahun + 1) * 4 + $q] ?? null : $this->posisi[$tahun * 4 + 4]['total_equity'] ?? null;
    }

    public static function dasarSama(?float $a, ?float $b): bool
    {
        return !$a || !$b || abs($a - $b) <= abs($b) * 0.005;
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
        return isset($this->kini[($tahun - 1) * 4 + 4]) || self::dasarSama($this->ekuitasAwal[$tahun * 4 + $q] ?? null, $this->ekuitasAwal[$tahun * 4 + 4] ?? null);
    }

    private function adaKurs(int $tahun, int $q): bool
    {
        return $this->adaKurs[$tahun * 4 + $q] ??= !array_filter(range(1, $q), fn ($n) => CurrencyExchangeService::getQuarterRates($tahun, "Q{$n}")['source'] === 'default_fallback');
    }

    /**
     * Baris ringkasan (sudah satuan penuh) dengan pos yang benar:
     * 1. yang punya xlsx-nya sendiri mengikuti xlsx itu, termasuk neraca dan arus kasnya;
     * 2. baris yang isinya ternyata satu kuartal, bukan kumulatif (ANTM 4Q24), dikosongkan pos laba rugi dan arus kasnya;
     * 3. tahun yang pendapatan kumulatifnya turun dibaca ulang dari kolom pembanding, karena laporan akhir tahunnya disajikan dengan dasar baru (lihat disajikanUlang);
     * 4. pos yang kosong, atau jelas terambil dari baris lain, diisi kolom pembanding laporan setahun sesudahnya;
     * 5. pendapatan yang jelas terambil dari baris lain tapi belum ada gantinya dikosongkan (lihat salahBaris).
     */
    public function lengkapi(Collection $daftar, bool $tahunan = false): Collection
    {
        $ke = fn (object $r) => (int) $r->year * 4 + ($tahunan ? 4 : (preg_match('/([1-4])/', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4));
        $peta = [];
        $this->sebagian = $this->sebagian || $this->keuangan && $this->hanyaSebagian($daftar, $ke);
        $daftar = $daftar->map(function ($r) use ($ke, &$peta) {
            $k = $ke($r);
            $xlsx = $this->kini[$k] ?? null;
            if ($xlsx && $xlsx['dolar'] === MataUangLaporan::dolar($r)) {
                $beda = fn ($lama, $baru) => abs((float) $lama - $baru) > abs($baru) * 0.005 + 1;
                $r = self::isi($r, $xlsx, $beda);
                $r->dari_xlsx = true;
                // Neraca dan arus kasnya juga. Kalau total asetnya jauh dari xlsx, isi barisnya milik laporan lain (CDIA 2Q25 berisi angka UNTR, HEXA FY24 berisi laporan setahun sebelumnya), jadi sisa posnya dibuang.
                $posisi = $this->posisi[$k] ?? [];
                if (isset($r->total_assets, $posisi['total_assets']) && abs($r->total_assets - $posisi['total_assets']) > $posisi['total_assets'] * self::LAPORAN_LAIN[$xlsx['dolar'] ? 'USD' : 'IDR']) {
                    foreach ([...array_diff(\App\Services\FinancialScalingService::posUang(), array_keys(array_filter($xlsx, fn ($x) => $x !== null))), 'eps', 'bvps'] as $pos) {
                        if (property_exists($r, $pos)) {
                            $r->$pos = null;
                        }
                    }
                    $r->operating_profit = self::labaUsaha($xlsx);
                }
                foreach ($posisi as $pos => $nilai) {
                    if (!isset($r->$pos) || $beda($r->$pos, $nilai)) {
                        $r->$pos = $nilai;
                    }
                }
            }

            return $peta[$k] = $r;
        });

        $ulang = $tahunan ? [] : $this->disajikanUlang($peta);

        return $daftar->map(function ($r) use ($ke, $peta, $tahunan, $ulang) {
            $k = $ke($r);
            if (isset($ulang[$k])) {
                return $ulang[$k];
            }
            $sebelum = !$tahunan && ($k - 1) % 4 ? $peta[$k - 1] ?? null : null;
            if ($sebelum && empty($r->dari_xlsx) && !isset($ulang[$k - 1]) && self::satuKuartal($r, $sebelum)) {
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
                // Laba bersihnya harus sama: kalau beda, pembandingnya disajikan ulang (FORU 3Q25 sesudah akuisisi) dan angka lamanya belum tentu keliru.
                // Yang jelas salah baris tetap diganti (PNLF 1Q23: ringkasannya menyimpan laba induk sebagai laba bersih).
                $sama = ($r->revenue ?? 0) <= 0 || $this->salahBaris($r, $k) || !isset($r->net_profit, $lalu['net_profit']) || abs($r->net_profit - $lalu['net_profit']) <= abs($lalu['net_profit']) * 0.02;
                $r = self::isi($r, $lalu, fn ($lama, $baru, $pos) => $sama && $pos === 'revenue' && $baru > 0 && ($lama <= 0 || max($lama / $baru, $baru / $lama) > ($this->sebagian ? 1.05 : self::BEDA_BARIS)));
                $r->sama_pembanding = $sama && ($lalu['revenue'] ?? 0) > 0 && abs((float) $r->revenue - $lalu['revenue']) <= $lalu['revenue'] * 0.05;
            }
            if ($this->salahBaris($r, $k)) {
                $r = clone $r;
                $r->revenue = $r->gross_profit = $r->operating_profit = null;
                $r->salah_baris = true;
            }

            return $r;
        });
    }

    /**
     * Pendapatan sejak awal tahun tidak bisa turun. Kalau turun karena laporan akhir tahunnya mengeluarkan usaha yang dihentikan (ADRO 4Q24 sesudah AADI dilepas), kuartal
     * sebelumnya dengan dasar yang baru ada di kolom pembanding laporan tahun berikutnya. Dipakai hanya kalau semua kuartal sebelum yang turun ada di sana dan hasilnya tidak turun lagi.
     *
     * @param array<int, object> $peta
     * @return array<int, object>
     */
    private function disajikanUlang(array $peta): array
    {
        $hasil = [];
        foreach ($peta as $k => $r) {
            $q = ($k - 1) % 4 + 1;
            $pendapatan = fn (int $n) => isset($peta[$n]->revenue) && ($peta[$n]->data_source ?? null) !== 'yfinance_tv' ? (float) $peta[$n]->revenue : null;
            if ($q === 1 || $pendapatan($k) === null || $pendapatan($k - 1) === null || $pendapatan($k) >= $pendapatan($k - 1)) {
                continue;
            }
            $baru = [];
            $lalu = 0.0;
            for ($n = $k - $q + 1; $n < $k; $n++) {
                $isi = $this->lalu[$n] ?? null;
                if (!isset($peta[$n])) {
                    continue;
                }
                if (!isset($isi['revenue']) || $isi['dolar'] !== MataUangLaporan::dolar($peta[$n]) || $isi['revenue'] < $lalu) {
                    continue 2;
                }
                $lalu = $isi['revenue'];
                $b = clone $peta[$n];
                foreach (array_diff(\App\Services\FinancialScalingService::posArus(), ['operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow']) as $pos) {
                    if (property_exists($b, $pos)) {
                        $b->$pos = $isi[$pos] ?? null;
                    }
                }
                $b->eps = null;
                $b->dari_pembanding = true;
                $baru[$n] = $b;
            }
            if ($lalu <= $pendapatan($k)) {
                $hasil = $baru + $hasil;
            }
        }

        return $hasil;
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

    /**
     * Pengunggah lama membaca pendapatan sebagian laporan dari baris lain: pendapatan bunga (TOSK, UNIQ, VOKS; laba kotornya lalu berisi beban bunga, jadi minus) atau hasil
     * investasi (AMAG, LPGI, SMMA). Tandanya jauh di bawah semua pendapatan xlsx dari setahun sebelum sampai setahun sesudahnya. Emiten yang memang sedang tidak berjualan
     * laba kotornya tidak minus, atau pendapatan xlsx-nya juga kecil, jadi tidak kena.
     */
    private function salahBaris(object $r, int $k): bool
    {
        if (!isset($r->revenue) || !empty($r->dari_xlsx) || !empty($r->dari_pembanding) || !empty($r->sama_pembanding) || ($r->data_source ?? null) === 'yfinance_tv' || !$this->keuangan && ($r->gross_profit ?? 0) >= 0 && ($r->gross_profit ?? 0) != $r->revenue) {
            return false;
        }
        if ($this->sebagian) {
            return true;
        }
        $kuartal = fn (int $n) => ($n - 1) % 4 + 1;
        $sekitar = [];
        foreach ([$this->kini, $this->lalu] as $sumber) {
            foreach ($sumber as $n => $isi) {
                if (abs($n - $k) <= 4 && ($isi['revenue'] ?? 0) > 0 && $isi['dolar'] === MataUangLaporan::dolar($r)) {
                    $sekitar[] = $isi['revenue'] / $kuartal($n);
                }
            }
        }

        return $sekitar && (float) $r->revenue / $kuartal($k) * ($this->keuangan ? self::JAUH_KEUANGAN : self::JAUH) < min($sekitar);
    }

    /** AMAR dan ARTO: pendapatan di ringkasannya satu pos saja. Ketahuan dari periode yang ada di kedua sumber dengan laba yang sama. */
    private function hanyaSebagian(Collection $daftar, callable $ke): bool
    {
        $kurang = $cocok = 0;
        foreach ($daftar as $r) {
            $isi = $this->kini[$ke($r)] ?? $this->lalu[$ke($r)] ?? null;
            if (!isset($r->revenue, $r->net_profit, $isi['revenue'], $isi['net_profit']) || $isi['revenue'] <= 0 || $isi['dolar'] !== MataUangLaporan::dolar($r) || abs($r->net_profit - $isi['net_profit']) > abs($isi['net_profit']) * 0.02) {
                continue;
            }
            $kurang += (int) ($r->revenue * self::SEBAGIAN < $isi['revenue']);
            $cocok += (int) (abs($r->revenue - $isi['revenue']) <= $isi['revenue'] * 0.05);
        }

        return $kurang >= 2 && $kurang > $cocok;
    }

    private static function isi(object $r, array $sumber, callable $ganti): object
    {
        $r = clone $r;
        $kotor = $r->gross_profit ?? null;
        $pendapatanDiganti = false;
        foreach (self::POS as $pos) {
            if ($sumber[$pos] !== null && (!isset($r->$pos) || $ganti((float) $r->$pos, $sumber[$pos], $pos))) {
                $pendapatanDiganti = $pendapatanDiganti || $pos === 'revenue' && isset($r->revenue);
                $r->$pos = $sumber[$pos];
            }
        }
        // Pendapatan dan laba kotornya diambil dari baris yang sama-sama keliru, dan laba usahanya dihitung dari situ.
        if ($pendapatanDiganti && $sumber['gross_profit'] !== null) {
            $r->gross_profit = $sumber['gross_profit'];
        }
        if (($r->gross_profit ?? null) !== $kotor) {
            foreach (self::RINCIAN as $pos) {
                $r->$pos = $sumber[$pos] ?? $r->$pos ?? null;
            }
            $r->operating_profit = self::labaUsaha($sumber + ['gross_profit' => null]);
        }

        return $r;
    }
}
