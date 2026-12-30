<?php

namespace App\Services\LaporanKeuangan;

use App\Services\CurrencyExchangeService;
use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Capex dan free cash flow, dihitung saat dibaca dari laporan arus kas xlsx (fs_*).
 *
 * FCF = arus kas operasi dikurangi pembelian aset produktif jangka panjang (AKUN) di laporan dan periode yang sama. Satu aturan untuk semua emiten.
 * Total arus investasi tidak pernah dipakai sebagai gantinya, karena isinya juga akuisisi dan penempatan dana. Tanpa xlsx-nya, hasilnya null.
 *
 * Periode yang file xlsx-nya tidak tersimpan memakai ringkasan yang dulu dibaca dari xlsx yang sama (emiten_financials), kalau ringkasan emiten itu
 * terbukti benar: di semua periode yang punya kedua sumber angkanya sama. Capex ringkasan hanya pembelian aset tetap, jadi perhitungan yang memakainya
 * memakai aset tetap saja di semua periodenya, supaya dua definisi tidak tercampur.
 *
 * Laporan arus kas selalu kumulatif sejak awal tahun, jadi satu kuartal adalah selisih dua laporan, dan TTM adalah kumulatif tahun ini ditambah
 * setahun lalu dikurangi kumulatif periode yang sama tahun lalu. Hasilnya rupiah penuh.
 */
class ArusKasBebas
{
    /** Harus sama dengan AKUN_CAPEX di scripts/parse_idx_xbrl.py. */
    public const AKUN = [
        'pembayaran untuk perolehan aset tetap',
        'pembayaran uang muka pembelian aset tetap',
        'pembayaran untuk perolehan aset takberwujud',
        'pembayaran untuk perolehan persediaan hewan ternak produksi',
        'pembayaran untuk perolehan hutan tanaman industri',
        'pembayaran untuk perolehan tanaman perkebunan',
        'pembayaran untuk perolehan aset minyak dan gas bumi',
        'pembayaran untuk perolehan aset eksplorasi dan evaluasi',
        'pembayaran untuk perolehan properti pertambangan',
        'pembayaran untuk perolehan hak penguasaan jalan tol',
    ];
    private const OPERASI = ['jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 'jumlah arus kas bersih dari (untuk) aktivitas operasi'];
    private const PENDANAAN = ['jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan', 'jumlah arus kas bersih dari (untuk) aktivitas pendanaan'];
    private const INVESTASI = ['jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi', 'jumlah arus kas bersih dari (untuk) aktivitas investasi'];

    private const ASET_TETAP = 'pembayaran untuk perolehan aset tetap';
    /** Selisih paling besar antara definisi lengkap dan aset tetap saja yang masih boleh digantikan ringkasan. */
    private const SELISIH_DEFINISI = 0.10;

    /**
     * @param array<int, array{operasi: float, capex: float, aset_tetap: ?float, dolar: bool}> $kumulatif kunci tahun x 4 + kuartal
     * @param array<int, array{operasi: float, aset_tetap: float, dolar: bool}> $ringkasan hanya periode yang tidak ada di $kumulatif
     * @param array<int, array{operasi: ?float, investasi: ?float, pendanaan: ?float, capex: ?float, dolar: bool}> $laporan semua periode di xlsx, juga yang tidak memuat akun capex
     */
    private function __construct(private array $kumulatif, private array $ringkasan = [], private array $laporan = []) {}

    /** @param iterable<object>|null $ringkasan baris kuartalan emiten_financials yang sudah lewat MataUangLaporan::luruskan */
    public static function untuk(string $kode, ?iterable $ringkasan = null): self
    {
        if (!Schema::hasTable('fs_filings')) {
            return new self([]);
        }
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'cashflow')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')
            ->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            // Yang disimpan pembaca lama belum memeriksa pembulatan dan pembandingnya, dan sedang dibaca ulang.
            ->where('f.kode', $kode)->where('f.is_current_published', true)->whereNotIn('f.id', LaporanTertukar::ditahan($kode))->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->where(fn ($q) => $q->where('l.original_label_id', 'like', 'Pembayaran%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%operasi%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%investasi%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%pendanaan%'))
            ->whereNotNull('v.normalized_numeric')->orderByDesc('f.fiscal_year')->orderBy('f.id')
            ->get(['f.id', 'f.currency', 's.sheet_name', 'l.original_label_id as label', 'v.period_key', 'v.is_comparative', 'v.normalized_numeric as nilai']);

        $peta = [];
        $benar = $baris->isEmpty() ? [] : array_column(MataUangLaporan::laporan($kode), null, 'id');
        foreach ($baris as $b) {
            // Digit pertama nama lembar IDX adalah jenis laporannya: 4 bank, 5 sekuritas, 6 asuransi, 8 pembiayaan. FCF tidak bermakna di sana.
            if (preg_match('/^[4568]\d{6}/', (string) $b->sheet_name)) {
                return new self([]);
            }
            $b->nilai *= $benar[$b->id]->kali ?? 1;
            $label = mb_strtolower(trim((string) $b->label));
            $periode = ((int) substr((string) $b->period_key, 0, 4) + MataUangLaporan::geser($kode)) . substr((string) $b->period_key, 4);
            $isi = &$peta[(int) (bool) $b->is_comparative . "|{$b->id}|{$periode}"];
            $isi ??= ['operasi' => null, 'investasi' => null, 'pendanaan' => null, 'capex' => null, 'aset_tetap' => null, 'dolar' => ($benar[$b->id]->mata_uang ?? $b->currency) === 'USD', 'periode' => $periode];
            if (in_array($label, self::OPERASI, true)) {
                $isi['operasi'] ??= (float) $b->nilai;
            } elseif (in_array($label, self::INVESTASI, true)) {
                $isi['investasi'] ??= (float) $b->nilai;
            } elseif (in_array($label, self::PENDANAAN, true)) {
                $isi['pendanaan'] ??= (float) $b->nilai;
            } elseif (in_array($label, self::AKUN, true)) {
                // Akun pembayaran ada yang ditulis minus, padahal artinya sama-sama uang keluar.
                $isi['capex'] += abs((float) $b->nilai);
                $isi['aset_tetap'] = $label === self::ASET_TETAP ? abs((float) $b->nilai) : $isi['aset_tetap'];
            }
            unset($isi);
        }
        // Laporan aslinya dulu, baru kolom pembanding di laporan setahun sesudahnya. Urutan ini untuk memeriksa ringkasan, yang dibaca dari laporan asli.
        ksort($peta);
        [$asli] = self::perPeriode($peta);
        // Yang dipakai kebalikannya: pembanding di berkas terbaru sudah disajikan kembali, sedangkan aslinya ada yang cuma angka bulat (BUMI 9M25).
        krsort($peta);
        [$kumulatif, $laporan] = self::perPeriode($peta);

        return new self($kumulatif, $ringkasan ? array_diff_key(self::cadangan($asli, $ringkasan), $kumulatif) : [], $laporan);
    }

    /** @return array{0: array, 1: array} yang punya capex, dan semuanya. Yang lebih dulu di $peta menang. */
    private static function perPeriode(array $peta): array
    {
        $kumulatif = $laporan = [];
        foreach ($peta as $isi) {
            // Akun pembeliannya kosong: capex nol hanya kalau arus investasinya memang nol. Selain itu bisa jadi selnya terlewat diisi, jadi dianggap tidak diketahui.
            if ($isi['capex'] === null && $isi['investasi'] === 0.0) {
                $isi['capex'] = $isi['aset_tetap'] = 0.0;
            }
            if ($isi['operasi'] === null || !preg_match('/^(\d{4})-(Q1|Q2|Q3|FY)$/', $isi['periode'], $m)) {
                continue;
            }
            $k = $m[1] * 4 + ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4][$m[2]];
            $laporan[$k] ??= $isi;
            if ($isi['capex'] !== null) {
                $kumulatif[$k] ??= array_diff_key($isi, ['periode' => 1, 'investasi' => 1, 'pendanaan' => 1]);
            }
        }

        return [$kumulatif, $laporan];
    }

    /**
     * Ringkasan untuk periode yang xlsx-nya tidak ada. Kosong kalau ringkasan emiten ini tidak terbukti: ada satu saja periode yang berbeda, kurang dari
     * dua periode yang bisa dibandingkan, atau yang sama cuma kuartal pertama (di situ angka kumulatif dan satu kuartal tidak bisa dibedakan).
     */
    private static function cadangan(array $kumulatif, iterable $ringkasan): array
    {
        $lama = [];
        foreach ($ringkasan as $r) {
            if (($r->data_source ?? null) !== 'excel' || !isset($r->operating_cash_flow, $r->capex, $r->total_assets) || !preg_match('/Q([1-4])/i', (string) $r->quarter, $m)) {
                continue;
            }
            $lama[$r->year * 4 + $m[1]] = ['operasi' => (float) $r->operating_cash_flow, 'aset_tetap' => abs((float) $r->capex), 'dolar' => MataUangLaporan::dolar($r), 'aset' => (float) $r->total_assets];
        }
        $dua = array_intersect_key($lama, $kumulatif);
        $sama = fn (float $a, float $b) => abs($a - $b) <= max(1, abs($b) * 1e-3);
        foreach ($dua as $k => $l) {
            $x = $kumulatif[$k];
            if ($x['aset_tetap'] === null || $x['dolar'] !== $l['dolar'] || !$sama($l['operasi'], $x['operasi']) || !$sama($l['aset_tetap'], $x['aset_tetap'])
                || $x['capex'] > $x['aset_tetap'] * (1 + self::SELISIH_DEFINISI)) {
                return [];
            }
        }
        if (count($dua) < 2 || !array_filter(array_keys($dua), fn ($k) => $k % 4 !== 1)) {
            return [];
        }

        // Ringkasan bisa berganti satuan atau berisi angka satu kuartal di tengah jalan, jadi tiap baris masih diperiksa sendiri.
        $aset = array_column($dua, 'aset');
        $hasil = array_filter(array_diff_key($lama, $kumulatif), fn ($l) => $l['dolar'] === reset($dua)['dolar'] && $l['aset_tetap'] <= $l['aset'] && $l['aset'] >= min($aset) / 20 && $l['aset'] <= max($aset) * 20);
        $deret = array_filter(array_map(fn ($x) => $x['aset_tetap'], $kumulatif), fn ($v) => $v !== null) + array_map(fn ($x) => $x['aset_tetap'], $hasil);
        foreach ($hasil as $k => $l) {
            $awal = $k - ($k + 3) % 4;
            foreach (range($awal, $awal + 3) as $n) {
                // Belanja kumulatif tidak mungkin turun di tahun yang sama.
                if (isset($deret[$n]) && ($n < $k ? $deret[$n] > $l['aset_tetap'] * 1.001 : $deret[$n] < $l['aset_tetap'] * 0.999)) {
                    unset($hasil[$k]);
                }
            }
        }

        return $hasil;
    }

    /** @return array{capex: float, fcf: float}|null satu kuartal saja */
    public function kuartal(int $tahun, int $q): ?array
    {
        return $this->jumlahkan(array_merge([[1, $tahun, $q]], $q > 1 ? [[-1, $tahun, $q - 1]] : []), fn () => CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}")['avg']);
    }

    /**
     * Angka sejak awal tahun persis seperti di laporannya (3M, 6M, 9M, setahun), rupiah penuh. Tidak ada yang dibagi atau diselisihkan, jadi satu berkas 3Q sudah cukup
     * untuk 9M tahun ini dan pembandingnya. Akun yang tidak ada di laporan null. Periode tanpa xlsx memakai ringkasan yang terbukti, yaitu operasi dan aset tetap saja.
     *
     * @return array{cfo: ?float, cfi: ?float, cff: ?float, capex: ?float, fcf: ?float}|null
     */
    public function sejakAwalTahun(int $tahun, int $q): ?array
    {
        $k = $this->laporan[$tahun * 4 + $q] ?? null;
        if (!$k && !($k = $this->ringkasan[$tahun * 4 + $q] ?? null)) {
            return null;
        }
        $kurs = $k['dolar'] ? CurrencyExchangeService::rataSejakAwalTahun($tahun, $q) : 1;
        $kali = fn (?float $v) => $v === null ? null : $v * $kurs;
        // Akun capex yang kosong di satu berkas bisa saja terisi di berkas lain untuk periode yang sama.
        $lain = $this->kumulatif[$tahun * 4 + $q] ?? null;
        $capex = $k['capex'] ?? ($lain && $lain['dolar'] === $k['dolar'] ? $lain['capex'] : null) ?? $k['aset_tetap'] ?? null;

        return ['cfo' => $kali($k['operasi']), 'cfi' => $kali($k['investasi'] ?? null), 'cff' => $kali($k['pendanaan'] ?? null), 'capex' => $kali($capex), 'fcf' => $kali($capex === null ? null : $k['operasi'] - $capex)];
    }

    /** @return array{capex: float, fcf: float}|null setahun penuh */
    public function tahunan(int $tahun): ?array
    {
        return $this->jumlahkan([[1, $tahun, 4]]);
    }

    /** @return array{capex: float, fcf: float}|null empat kuartal sampai kuartal itu */
    public function ttm(int $tahun, int $q): ?array
    {
        if ($q === 4 && ($setahun = $this->tahunan($tahun))) {
            return $setahun;
        }

        return $q === 4 ? null : $this->jumlahkan([[1, $tahun, $q], [1, $tahun - 1, 4], [-1, $tahun - 1, $q]]);
    }

    /**
     * @param list<array{0: int, 1: int, 2: int}> $bagian tanda, tahun, kuartal kumulatif
     * @param (callable(): float)|null $kurs satu kurs untuk selisihnya; tanpa ini tiap bagian memakai rata-rata sejak awal tahunnya
     */
    private function jumlahkan(array $bagian, ?callable $kurs = null): ?array
    {
        $capex = $fcf = 0.0;
        $isi = array_map(fn ($b) => $this->kumulatif[$b[1] * 4 + $b[2]] ?? $this->ringkasan[$b[1] * 4 + $b[2]] ?? null, $bagian);
        $asetTetapSaja = (bool) array_filter($isi, fn ($k) => $k && !isset($k['capex']));
        foreach ($bagian as $i => [$tanda, $tahun, $q]) {
            $k = $isi[$i];
            if (!$k || $kurs && $k['dolar'] !== $isi[0]['dolar'] || $asetTetapSaja && $k['aset_tetap'] === null) {
                return null;
            }
            $k['capex'] = $asetTetapSaja ? $k['aset_tetap'] : $k['capex'];
            $kali = $tanda * ($k['dolar'] ? ($kurs ? $kurs() : CurrencyExchangeService::rataSejakAwalTahun($tahun, $q)) : 1);
            $capex += $k['capex'] * $kali;
            $fcf += ($k['operasi'] - $k['capex']) * $kali;
        }

        return ['capex' => $capex, 'fcf' => $fcf];
    }
}
