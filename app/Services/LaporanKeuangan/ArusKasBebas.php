<?php

namespace App\Services\LaporanKeuangan;

use App\Services\CurrencyExchangeService;
use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Capex dan free cash flow, dihitung saat dibaca dari laporan arus kas xlsx (fs_*). Kolom capex dan free_cash_flow di emiten_financials tidak dipakai.
 *
 * FCF = arus kas operasi dikurangi pembelian aset produktif jangka panjang (AKUN) di laporan dan periode yang sama. Satu aturan untuk semua emiten.
 * Total arus investasi tidak pernah dipakai sebagai gantinya, karena isinya juga akuisisi dan penempatan dana. Tanpa xlsx-nya, hasilnya null.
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
    private const INVESTASI = ['jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi', 'jumlah arus kas bersih dari (untuk) aktivitas investasi'];

    /** @param array<int, array{operasi: float, capex: float, dolar: bool}> $kumulatif kunci tahun x 4 + kuartal */
    private function __construct(private array $kumulatif) {}

    public static function untuk(string $kode): self
    {
        if (!Schema::hasTable('fs_filings')) {
            return new self([]);
        }
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'cashflow')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')
            ->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            // Yang disimpan pembaca lama belum memeriksa pembulatan dan pembandingnya, dan sedang dibaca ulang.
            ->where('f.kode', $kode)->where('f.is_current_published', true)->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->where(fn ($q) => $q->where('l.original_label_id', 'like', 'Pembayaran%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%operasi%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%investasi%'))
            ->whereNotNull('v.normalized_numeric')->orderByDesc('f.fiscal_year')->orderBy('f.id')
            ->get(['f.id', 'f.currency', 's.sheet_name', 'l.original_label_id as label', 'v.period_key', 'v.is_comparative', 'v.normalized_numeric as nilai']);

        $peta = [];
        foreach ($baris as $b) {
            // Digit pertama nama lembar IDX adalah jenis laporannya: 4 bank, 5 sekuritas, 6 asuransi, 8 pembiayaan. FCF tidak bermakna di sana.
            if (preg_match('/^[4568]\d{6}/', (string) $b->sheet_name)) {
                return new self([]);
            }
            $label = mb_strtolower(trim((string) $b->label));
            $isi = &$peta[(int) (bool) $b->is_comparative . "|{$b->id}|{$b->period_key}"];
            $isi ??= ['operasi' => null, 'investasi' => null, 'capex' => null, 'dolar' => $b->currency === 'USD', 'periode' => $b->period_key];
            if (in_array($label, self::OPERASI, true)) {
                $isi['operasi'] ??= (float) $b->nilai;
            } elseif (in_array($label, self::INVESTASI, true)) {
                $isi['investasi'] ??= (float) $b->nilai;
            } elseif (in_array($label, self::AKUN, true)) {
                // Akun pembayaran ada yang ditulis minus, padahal artinya sama-sama uang keluar.
                $isi['capex'] += abs((float) $b->nilai);
            }
            unset($isi);
        }
        // Laporan aslinya dulu, baru kolom pembanding di laporan setahun sesudahnya.
        ksort($peta);
        $kumulatif = [];
        foreach ($peta as $isi) {
            // Akun pembeliannya kosong: capex nol hanya kalau arus investasinya memang nol. Selain itu bisa jadi selnya terlewat diisi, jadi dianggap tidak diketahui.
            $isi['capex'] ??= $isi['investasi'] === 0.0 ? 0.0 : null;
            if ($isi['operasi'] !== null && $isi['capex'] !== null && preg_match('/^(\d{4})-(Q1|Q2|Q3|FY)$/', $isi['periode'], $m)) {
                $kumulatif[$m[1] * 4 + ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4][$m[2]]] ??= array_diff_key($isi, ['periode' => 1, 'investasi' => 1]);
            }
        }

        return new self($kumulatif);
    }

    /** @return array{capex: float, fcf: float}|null satu kuartal saja */
    public function kuartal(int $tahun, int $q): ?array
    {
        return $this->jumlahkan(array_merge([[1, $tahun, $q]], $q > 1 ? [[-1, $tahun, $q - 1]] : []), fn () => CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}")['avg']);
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
        $dolar = $this->kumulatif[$bagian[0][1] * 4 + $bagian[0][2]]['dolar'] ?? null;
        foreach ($bagian as [$tanda, $tahun, $q]) {
            $k = $this->kumulatif[$tahun * 4 + $q] ?? null;
            if (!$k || $kurs && $k['dolar'] !== $dolar) {
                return null;
            }
            $kali = $tanda * ($k['dolar'] ? ($kurs ? $kurs() : CurrencyExchangeService::rataSejakAwalTahun($tahun, $q)) : 1);
            $capex += $k['capex'] * $kali;
            $fcf += ($k['operasi'] - $k['capex']) * $kali;
        }

        return ['capex' => $capex, 'fcf' => $fcf];
    }
}
