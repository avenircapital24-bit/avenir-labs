<?php

namespace App\Services\LaporanKeuangan;

use App\Services\FinancialScalingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Periode yang xlsx-nya tidak ada di menu Finansial, diisi dari emiten_financials (angka yang sama dengan Fundamental).
 *
 * Isinya kumulatif sejak awal tahun seperti xlsx, tapi hanya sebagian akun. Satu kolom ringkasan dipasang ke akun xlsx yang angkanya terbukti sama
 * di periode yang ada di keduanya. Akun lain dibiarkan kosong, bukan nol.
 */
class LaporanRingkasan
{
    private const UMUM = 'Penjualan dan pendapatan usaha', POKOK = 'Beban pokok penjualan dan pendapatan', PAJAK = 'Pendapatan (beban) pajak';
    private const NONPENGENDALI = 'Laba (rugi) yang dapat diatribusikan ke kepentingan non-pengendali';
    /** kolom ringkasan => [nama akun kalau xlsx-nya tidak ada sama sekali, pola akun di xlsx, jumlah?]. Kolom berawalan = dihitung dari dua jumlah. */
    private const AKUN = [
        'income' => [
            'revenue' => [self::UMUM, '/^(penjualan dan pendapatan usaha|pendapatan(?! komprehensif)|penerimaan)/i', false],
            '=pokok' => [self::POKOK, '/^beban pokok penjualan dan pendapatan$/i', false],
            'gross_profit' => ['Jumlah laba bruto', '/^jumlah laba bruto$/i', true],
            'selling_expenses' => ['Beban penjualan', '/^beban (penjualan|pemasaran)$/i', false],
            'general_admin_expenses' => ['Beban umum dan administrasi', '/^beban umum dan administrasi$/i', false],
            'finance_income' => ['Pendapatan keuangan', '/^pendapatan (keuangan|bunga|investasi)/i', false],
            'finance_cost' => ['Beban bunga dan keuangan', '/^beban (bunga|keuangan|pendanaan)/i', false],
            'interest_expense' => [null, '/^beban (bunga|keuangan|pendanaan)/i', false],
            'share_profit_associate' => [null, '/entitas asosiasi/i', false],
            'share_profit_jv' => [null, '/ventura bersama/i', false],
            'final_tax_expense' => [null, '/^beban pajak final$/i', false],
            'other_operating_income' => ['Pendapatan lainnya', '/^(pendapatan|keuntungan)( operasional| operasi| usaha)? lainnya$/i', false],
            'other_operating_expenses' => ['Beban lainnya', '/^(beban|kerugian)( operasional| operasi| usaha)? lainnya$/i', false],
            'operating_profit' => [null, '/^jumlah laba operasional$/i', true],
            'profit_before_tax' => ['Jumlah laba (rugi) sebelum pajak penghasilan', '/^jumlah laba \(rugi\) sebelum pajak penghasilan$/i', true],
            '=pajak' => [self::PAJAK, '/^pendapatan \(beban\) pajak$/i', false],
            'net_profit' => ['Jumlah laba (rugi)', '/^jumlah laba \(rugi\)$/i', true],
            'net_profit_parent' => ['Laba (rugi) yang dapat diatribusikan ke entitas induk', '/^laba \(rugi\) yang dapat diatribusikan ke entitas induk$/i', false],
            '=lain' => [self::NONPENGENDALI, '/^laba \(rugi\) yang dapat diatribusikan ke kepentingan non-pengendali$/i', false],
        ],
        'balance' => [
            'cash_and_equivalents' => ['Kas dan setara kas', '/^kas( dan setara kas)?$/i', false],
            'inventory' => ['Persediaan lancar', '/^persediaan( lancar)?$/i', false],
            'current_assets' => ['Jumlah aset lancar', '/^jumlah aset lancar$/i', true],
            'non_current_assets' => ['Jumlah aset tidak lancar', '/^jumlah aset tidak lancar$/i', true],
            'total_assets' => ['Jumlah aset', '/^jumlah aset$/i', true],
            'short_term_liabilities' => ['Jumlah liabilitas jangka pendek', '/^jumlah liabilitas jangka pendek$/i', true],
            'long_term_liabilities' => ['Jumlah liabilitas jangka panjang', '/^jumlah liabilitas jangka panjang$/i', true],
            'total_liabilities' => ['Jumlah liabilitas', '/^jumlah liabilitas$/i', true],
            'total_equity' => ['Jumlah ekuitas', '/^jumlah ekuitas$/i', true],
        ],
        'cashflow' => [
            'operating_cash_flow' => ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', '/^jumlah arus kas.*aktivitas operasi$/i', true],
            'capex' => ['Pembayaran untuk belanja modal (capex)', '/^pembayaran untuk perolehan aset tetap$/i', false],
            'investing_cash_flow' => ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi', '/^jumlah arus kas.*aktivitas investasi$/i', true],
            'financing_cash_flow' => ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan', '/^jumlah arus kas.*aktivitas pendanaan$/i', true],
        ],
    ];

    /** Emiten tercatat yang asetnya di bawah ini pasti salah satuan. */
    private const ASET_TERLALU_KECIL = 5e9;

    /** @param array<int, array{tahun: int, q: int, v: array<string, float>}> $periode kunci tahun x 4 + kuartal, dalam satuan penuh */
    private function __construct(private array $periode, public readonly string $mataUang, private bool $keuangan) {}

    /**
     * @param array<int, float> $aset total aset menurut xlsx, kunci tahun x 4 + kuartal, untuk memastikan satuan ringkasannya
     */
    public static function baca(string $kode, ?string $mataUang, array $aset, bool $keuangan): self
    {
        if (!Schema::hasTable('emiten_financials')) {
            return new self([], $mataUang ?? 'IDR', $keuangan);
        }
        $baris = DB::table('emiten_financials')->whereIn('kode', [$kode, "{$kode}.JK"])->whereIn('period_type', ['Quarterly', 'Annual'])->orderBy('id')->get()->groupBy('period_type');
        [$kuartal, $tahunan] = [LaporanTertukar::buang($kode, $baris->get('Quarterly', collect())), $baris->get('Annual', collect())];
        $dolar = MataUangLaporan::dalamDolar($kode, $kuartal, $tahunan);
        $mataUang ??= $dolar ? 'USD' : 'IDR';
        if ($mataUang === 'USD') {
            [$kuartal, $tahunan] = $dolar ?? [collect(), collect()];
        } elseif ($dolar) {
            return new self([], $mataUang, $keuangan); // mata uangnya tidak bisa dipastikan
        }

        // Satu baris tiap periode: yang isinya paling lengkap, dan yang dari xlsx didahulukan. Laporan tahunan dipakai kalau Q4-nya tidak ada.
        $pilih = [];
        foreach ([$kuartal, $tahunan] as $n => $daftar) {
            foreach ($daftar as $r) {
                $q = $n ? 4 : (preg_match('/([1-4])$/', (string) $r->quarter, $m) ? (int) $m[1] : null);
                $k = (int) $r->year * 4 + $q;
                $nilai = [$n ? 0 : 1, ($r->data_source ?? null) === 'excel' ? 1 : 0, count(array_filter(['revenue', 'net_profit', 'total_assets', 'total_equity', 'operating_cash_flow'], fn ($p) => isset($r->$p)))];
                if ($q && (!isset($pilih[$k]) || $nilai > $pilih[$k][0])) {
                    $pilih[$k] = [$nilai, $r];
                }
            }
        }
        krsort($pilih);
        // Dengan xlsx, satuannya dipastikan dari total asetnya. Tanpa xlsx, dari kapitalisasi pasarnya, sama seperti Fundamental.
        $harga = $aset || !$pilih || !Schema::hasTable('stock_prices') ? null : DB::table('stock_prices')->whereIn('kode', [$kode, "{$kode}.JK"])->where('listed_shares', '>', 0)->where('close', '>', 0)->orderByDesc('date')->first(['close', 'listed_shares']);
        $kapitalisasi = $harga ? $harga->close * $harga->listed_shares / 1e9 : null;
        $satuan = FinancialScalingService::skalaLaporan(array_column($pilih, 1), $kapitalisasi, $kapitalisasi, $harga ? (float) $harga->listed_shares : null);
        $hasil = [];
        foreach (array_keys($pilih) as $n => $k) {
            $r = $pilih[$k][1];
            $kali = $mataUang === 'USD' ? 1.0 : self::pengali($r, 1e9 / ($satuan[$n]['skala'] ?: 1), $k, $aset, $satuan[$n]['ragu']);
            if ($kali === null) {
                continue;
            }
            $v = [];
            foreach (array_merge(...array_values(array_map('array_keys', self::AKUN))) as $p) {
                if (isset($r->$p) && is_numeric($r->$p)) {
                    $v[$p] = (float) $r->$p * $kali;
                }
            }
            $hasil[$k] = ['tahun' => intdiv($k - 1, 4), 'q' => ($k - 1) % 4 + 1, 'v' => $v];
            if ($aset && !isset($aset[$k]) && isset($v['total_assets'])) {
                $aset[$k] = $v['total_assets']; // periode sebelahnya diuji dengan yang sudah pasti
            }
        }

        return new self($hasil, $mataUang, $keuangan);
    }

    /** Pengali ke rupiah penuh. Total asetnya harus bersambung dengan periode terdekat yang sudah pasti, karena salah satuan berarti beda seribu kali. */
    private static function pengali(object $r, float $kira, int $k, array $aset, bool $ragu): ?float
    {
        $jumlah = (float) ($r->total_assets ?? 0);
        if (!$aset || $jumlah <= 0) {
            return $ragu || $jumlah > 0 && $jumlah * $kira < self::ASET_TERLALU_KECIL ? null : $kira;
        }
        uksort($aset, fn ($a, $b) => abs($a - $k) <=> abs($b - $k));
        $acuan = reset($aset);
        foreach ([[$kira, 0.1, 10], [1, 0.3, 3.5], [1e3, 0.3, 3.5], [1e6, 0.3, 3.5], [1e9, 0.3, 3.5], [1e-3, 0.3, 3.5]] as [$kali, $bawah, $atas]) {
            if ($jumlah * $kali >= $acuan * $bawah && $jumlah * $kali <= $acuan * $atas) {
                return $kali;
            }
        }

        return null;
    }

    public function ada(): bool
    {
        return (bool) $this->periode;
    }

    public function terakhir(): ?int
    {
        return $this->periode ? max(array_keys($this->periode)) : null;
    }

    /**
     * Isi periode yang belum ada di $tabel. $info dan $tabel bentuknya seperti di PembacaLaporan::gabung.
     *
     * @return array<string, array>|null daftar akun yang baru, kalau berubah
     */
    public function lengkapi(string $jenis, array $info, array &$tabel): ?array
    {
        $kosong = !$info;
        $peta = $kosong ? $this->petaBawaan($jenis) : $this->cocokkan($jenis, $info, $tabel);
        $jumlahPos = null;
        if ($jenis === 'income' && !$kosong && $this->keuangan && !isset($peta['revenue']) && array_diff_key($this->periode, $tabel) && ($jumlahPos = $this->jumlahPendapatan($info, $tabel))) {
            $peta['revenue'] = [array_key_first($jumlahPos), 0];
        }
        foreach ($this->periode as $k => $p) {
            if (isset($tabel[$k])) {
                continue;
            }
            $isi = [];
            foreach ($peta as $kolom => [$kunci, $tanda]) {
                $v = $this->ambil($kolom, $p['v']);
                if ($v !== null && ($kolom !== 'revenue' || !$this->keuangan || $this->pendapatanWajar($p, $kunci, $tabel))) {
                    $isi[$kunci] = ['v' => $tanda === 0 ? $v : $tanda * abs($v), 'baris' => null];
                }
            }
            if ($isi) {
                $tabel[$k] = ['tahun' => $p['tahun'], 'q' => $p['q'], 'mata_uang' => $this->mataUang, 'skala' => 1000000, 'akhir' => $p['tahun'] . ['', '-03-31', '-06-30', '-09-30', '-12-31'][$p['q']], 'awal' => null,
                    'audit' => null, 'file' => null, 'lembar' => null, 'filing' => null, 'pembanding' => false, 'ringkasan' => true, 'baris' => $isi];
            }
        }
        if (!$kosong) {
            return $jumlahPos ? $jumlahPos + $info : null;
        }
        $baru = [];
        $terpakai = array_flip(array_merge(...array_values(array_map(fn ($t) => array_keys($t['baris']), $tabel)) ?: [[]]));
        foreach (self::AKUN[$jenis] as [$nama, , $jumlah]) {
            if ($nama !== null && isset($terpakai[$k = SusunanBaris::kunci($nama)])) {
                $baru[$k] = ['label' => $nama, 'en' => null, 'peran' => $jumlah ? 'TOTAL' : 'DETAIL', 'induk' => null, 'eps' => false, 'kurang' => SusunanBaris::mengurangi($jenis, $nama) && !$jumlah];
            }
        }

        return $baru;
    }

    /**
     * Sekuritas, pembiayaan, dan bank yang pendapatannya beberapa pos: ringkasan hanya menyimpan jumlahnya, jadi jumlah itu jadi baris sendiri paling atas.
     * Definisinya sama dengan pendapatan_emiten_keuangan di parse_idx_xbrl.py: pos pendapatan berurutan dari atas.
     */
    private function jumlahPendapatan(array $info, array &$tabel): ?array
    {
        $jumlah = [];
        foreach ($tabel as $n => $t) {
            foreach ($info as $k => $r) {
                if ($r['peran'] !== 'DETAIL' || !($v = $t['baris'][$k]['v'] ?? 0)) {
                    continue;
                }
                if (!preg_match('/^(pendapatan|penerimaan)/i', $r['label'])) {
                    break;
                }
                $jumlah[$n] = ($jumlah[$n] ?? 0) + $v;
            }
        }
        $sama = array_filter(array_intersect_key($jumlah, $this->periode), fn ($x, $n) => abs($x - ($this->periode[$n]['v']['revenue'] ?? 0)) <= abs($x) * 1e-4 + 1, ARRAY_FILTER_USE_BOTH);
        if (!$sama) {
            return null;
        }
        foreach ($jumlah as $n => $v) {
            $tabel[$n]['baris']['jumlah_pendapatan'] = ['v' => $v, 'baris' => null];
        }

        return ['jumlah_pendapatan' => ['label' => 'Jumlah pos pendapatan', 'en' => null, 'peran' => 'TOTAL', 'induk' => null, 'eps' => false, 'kurang' => false]];
    }

    private function ambil(string $kolom, array $v): ?float
    {
        $selisih = fn (string $a, string $b) => isset($v[$a], $v[$b]) ? $v[$a] - $v[$b] : null;

        return match ($kolom) {
            '=pokok' => $selisih('revenue', 'gross_profit'),
            '=pajak' => $selisih('net_profit', 'profit_before_tax'),
            '=lain' => $selisih('net_profit', 'net_profit_parent'),
            default => $v[$kolom] ?? null,
        };
    }

    /** Emiten tanpa xlsx sama sekali. Pendapatan emiten keuangan di ringkasan sering salah baris, jadi di sana tidak dipakai. */
    private function petaBawaan(string $jenis): array
    {
        $peta = [];
        foreach (self::AKUN[$jenis] as $kolom => [$nama, , $jumlah]) {
            if ($nama !== null && !($this->keuangan && in_array($kolom, ['revenue', '=pokok', 'gross_profit', 'current_assets', 'non_current_assets', 'short_term_liabilities', 'long_term_liabilities', 'inventory'], true))) {
                $peta[$kolom] = [SusunanBaris::kunci($nama), !$jumlah && SusunanBaris::mengurangi($jenis, $nama) ? 1 : 0];
            }
        }

        return $peta;
    }

    /** @return array<string, array{0: string, 1: int}> kolom ringkasan => akun xlsx-nya, dan tandanya kalau xlsx menulis bebannya dengan tanda yang berbeda (0 = ikut ringkasan) */
    private function cocokkan(string $jenis, array $info, array $tabel): array
    {
        $dua = array_intersect_key($this->periode, $tabel);
        $peta = $terpakai = [];
        foreach (self::AKUN[$jenis] as $kolom => [$nama, $pola, $jumlah]) {
            $terbaik = null;
            foreach ($info as $k => $r) {
                if ($r['peran'] === 'HEADING' || $r['eps'] || isset($terpakai[$k]) || !preg_match($pola, $r['label'])) {
                    continue;
                }
                $sama = $beda = $minus = 0;
                foreach ($dua as $n => $p) {
                    $x = $tabel[$n]['baris'][$k]['v'] ?? null;
                    $v = $this->ambil($kolom, $p['v']);
                    if ($x === null || $v === null || !$x && !$v) {
                        continue;
                    }
                    $cocok = abs(abs($x) - abs($v)) <= abs($x) * 1e-4 + 1 && ($r['kurang'] || $x * $v > 0);
                    $cocok ? $sama++ : $beda++;
                    $minus += $cocok && $x < 0 ? 1 : 0;
                }
                // Jumlah yang namanya persis tetap dipakai walaupun tidak ada periode yang bisa dibandingkan.
                if (($sama || !$beda && ($jumlah || $k === SusunanBaris::kunci(self::UMUM))) && ($sama >= $beda || $kolom === 'revenue' && $this->keuangan) && $sama - $beda > ($terbaik[2] ?? -INF)) {
                    $terbaik = [$k, $r['kurang'] ? ($minus * 2 > $sama ? -1 : 1) : 0, $sama - $beda];
                }
            }
            if ($terbaik) {
                $peta[$kolom] = array_slice($terbaik, 0, 2);
                $terpakai[$terbaik[0]] = true;
            }
        }
        // Yang dihitung dari dua jumlah hanya benar kalau keduanya benar.
        foreach (['=pokok' => ['revenue', 'gross_profit'], '=pajak' => ['net_profit', 'profit_before_tax'], '=lain' => ['net_profit', 'net_profit_parent']] as $kolom => $dari) {
            if (count(array_intersect_key($peta, array_flip($dari))) < 2) {
                unset($peta[$kolom]);
            }
        }

        return $peta;
    }

    /** Pendapatan emiten keuangan: laba brutonya harus pendapatan dikurangi beban bunga, atau besarnya sewajarnya dibanding periode terdekat yang xlsx-nya ada. */
    private function pendapatanWajar(array $p, string $kunci, array $tabel): bool
    {
        $v = $p['v'];
        if (isset($v['gross_profit'], $v['interest_expense']) && abs($v['revenue'] - abs($v['interest_expense']) - $v['gross_profit']) <= $v['revenue'] * 0.02) {
            return true;
        }
        $k = $p['tahun'] * 4 + $p['q'];
        $pasti = array_filter($tabel, fn ($t) => !isset($t['ringkasan']) && ($t['baris'][$kunci]['v'] ?? 0) > 0);
        uksort($pasti, fn ($a, $b) => abs($a - $k) <=> abs($b - $k));
        $t = reset($pasti);
        $kali = $t ? ($v['revenue'] / $p['q']) / ($t['baris'][$kunci]['v'] / $t['q']) : 0;

        return $kali > 0.4 && $kali < 2.5;
    }
}
