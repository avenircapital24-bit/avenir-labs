<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class IntrinsicValuePanelTest extends TestCase
{
    /**
     * 1. Uji Dukungan 3 Model Valuasi Nilai Intrinsik:
     *    - 'dcf' : Arus Kas Diskonto (Discounted Cash Flow)
     *    - 'rel' : Pembanding Industri (Relative Valuation Multiples)
     *    - 'ddm' : Diskonto Dividen (Dividend Discount Model - Gordon Growth)
     *
     * @test
     */
    public function test_three_intrinsic_valuation_models_mapping()
    {
        $supportedModels = [
            'dcf' => [
                'name'        => 'Arus Kas Diskonto',
                'description' => 'Proyeksi arus kas bebas masa depan didiskontokan ke nilai saat ini.',
                'primary_arg' => 'fcf',
            ],
            'rel' => [
                'name'        => 'Pembanding Industri',
                'description' => 'Mengalikan metrik fundamental emiten dengan kelipatan wajar industri/pasar.',
                'primary_arg' => 'multiples',
            ],
            'ddm' => [
                'name'        => 'Diskonto Dividen',
                'description' => 'Gordon Growth Model mendiskontokan arus dividen konstan di masa depan.',
                'primary_arg' => 'dps',
            ],
        ];

        $this->assertCount(3, $supportedModels);
        $this->assertArrayHasKey('dcf', $supportedModels);
        $this->assertArrayHasKey('rel', $supportedModels);
        $this->assertArrayHasKey('ddm', $supportedModels);
    }

    /**
     * 2. Uji Kalkulasi DCF (Discounted Cash Flow) 2-Tahap & Enterprise Value:
     *    - Tahap 1: 5 tahun pertama dengan pertumbuhan g1
     *    - Tahap 2: tahun ke-6 s.d. N dengan pertumbuhan g2
     *    - Terminal Value Gordon: TV = CF_N * (1 + g_term) / (r - g_term)
     *    - Firm Value = PV(CF) + PV(TV)
     *    - Equity Value = Firm Value - Net Debt
     *    - Value per Share = (Equity Value * 10^9) / Shares
     *
     * @test
     */
    public function test_dcf_two_stage_calculation_and_equity_value_derivation()
    {
        // Parameter Uji Emiten Sehat (Contoh AADI):
        // FCF Dasar = Rp 5.349,93 Miliar (~ 5,35 T)
        // Shares = 2.719.697.000 lembar (~ 2,72 Miliar lembar)
        // Total Utang/Liabilitas = Rp 25.000 Miliar, Kas = Rp 10.000 Miliar -> Net Debt = Rp 15.000 Miliar
        $fcfBase = 5349.93;
        $shares = 2719697000;
        $netDebt = 15000.0;

        $g1 = 0.10;     // 10% tahun 1-5
        $g2 = 0.06;     // 6% tahun 6-10
        $yrs = 10;      // 10 tahun proyeksi
        $r = 0.09;      // 9% diskonto (Cost of Capital / WACC)
        $termG = 0.02;  // 2% terminal growth rate

        // Guardrail: Diskonto wajib lebih tinggi dari terminal growth
        $this->assertGreaterThan($termG, $r);

        $pv = 0;
        $cf = $fcfBase;
        $cfHistory = [];

        for ($y = 1; $y <= $yrs; $y++) {
            $growth = ($y <= 5) ? $g1 : $g2;
            $cf = $cf * (1 + $growth);
            $discountFactor = pow(1 + $r, $y);
            $d = $cf / $discountFactor;
            $pv += $d;
            $cfHistory[] = ['year' => $y, 'cf' => $cf, 'pv' => $d];
        }

        // Terminal Value
        $termVal = ($cf * (1 + $termG)) / ($r - $termG);
        $termPV = $termVal / pow(1 + $r, $yrs);

        // Firm Value & Equity Value
        $firmValue = $pv + $termPV;
        $equityValue = $firmValue - $netDebt;

        // Nilai per Lembar Saham (IDR)
        $valPerShare = round(($equityValue * 1e9) / $shares, 0);

        // Assertions kebenaran matematis
        $this->assertGreaterThan(0, $pv);
        $this->assertGreaterThan(0, $termPV);
        $this->assertGreaterThan($pv, $firmValue);
        $this->assertEquals(round($firmValue - $netDebt, 2), round($equityValue, 2));
        $this->assertGreaterThan(10000, $valPerShare, 'Nilai per saham AADI berbasis FCF kuat berada di atas Rp 10.000');
    }

    /**
     * 3. Uji DCF Error Guard Saat Tingkat Diskonto Kurang dari atau Sama dengan Terminal Growth:
     *    Jika r <= termG, pembagi (r - termG) menjadi nol atau negatif (singularitas matematis).
     *    Sistem WAJIB mengembalikan error terstruktur tanpa crash.
     *
     * @test
     */
    public function test_dcf_guard_against_discount_rate_below_or_equal_to_terminal_growth()
    {
        $calcDcf = function ($r, $termG) {
            if ($r <= $termG) {
                return ['err' => 'Tingkat diskonto harus lebih besar daripada pertumbuhan akhir.'];
            }
            return ['ok' => true];
        };

        $resultEqual = $calcDcf(0.02, 0.02);
        $this->assertArrayHasKey('err', $resultEqual);
        $this->assertEquals('Tingkat diskonto harus lebih besar daripada pertumbuhan akhir.', $resultEqual['err']);

        $resultLower = $calcDcf(0.015, 0.02);
        $this->assertArrayHasKey('err', $resultLower);
        $this->assertEquals('Tingkat diskonto harus lebih besar daripada pertumbuhan akhir.', $resultLower['err']);

        $resultValid = $calcDcf(0.08, 0.02);
        $this->assertArrayHasKey('ok', $resultValid);
    }

    /**
     * 4. Uji Penurunan Net Debt Otomatis (Debt - Cash):
     *    Net Debt = Liabilities (atau Financial Debt) - Cash & Cash Equivalents.
     *    Jika kas lebih besar dari utang (Net Cash), Net Debt bernilai negatif
     *    sehingga menambah Nilai Ekuitas (Equity Value > Firm Value).
     *
     * @test
     */
    public function test_net_debt_calculation_and_net_cash_balance_boost()
    {
        // Kasus 1: Perusahaan dengan Utang Bersih Positif (Contoh Utang 5.000 M, Kas 2.000 M)
        $debt1 = 5000.0;
        $cash1 = 2000.0;
        $netDebt1 = $debt1 - $cash1;
        $this->assertEquals(3000.0, $netDebt1);

        // Kasus 2: Perusahaan Net Cash / Kas Melimpah (Contoh Utang 1.000 M, Kas 4.000 M)
        $debt2 = 1000.0;
        $cash2 = 4000.0;
        $netDebt2 = $debt2 - $cash2;
        $this->assertEquals(-3000.0, $netDebt2);

        // Efek ke Ekuitas: Firm Value 10.000 M
        $firmValue = 10000.0;
        $equityWithNetCash = $firmValue - $netDebt2; // 10000 - (-3000) = 13000
        $this->assertEquals(13000.0, $equityWithNetCash);
        $this->assertGreaterThan($firmValue, $equityWithNetCash, 'Kas bersih (Net Cash) wajib menambah nilai ekuitas pemegang saham');
    }

    /**
     * 5. Uji Model Pembanding Industri (Relative Valuation Multiples):
     *    Mengalikan rasio industri/pasar dengan metrik fundamental emiten:
     *    - P/E Multiple * EPS TTM (Hanya jika EPS > 0)
     *    - P/BV Multiple * BVPS (atau Tangible BVPS)
     *    - P/S Multiple * Sales Per Share (SPS = Revenue TTM / Shares)
     *    Nilai wajar komposit = rata-rata seluruh baris yang valid.
     *
     * @test
     */
    public function test_relative_valuation_multiples_and_composite_average()
    {
        // Emiten Sehat (Contoh AADI):
        $eps = 1654.60;
        $bvps = 7500.0;
        $revTTM = 24040.0; // 24,04 Triliun
        $shares = 2719697000;
        $sps = round(($revTTM * 1e9) / $shares, 2); // Rp 8.839,22 per lembar

        // Pengali Industri IDX (Contoh Coal / Energy Sector):
        $subIndustryMultiples = ['pe' => 6.50, 'pbv' => 1.20, 'ps' => 1.10];
        $sectorMultiples      = ['pe' => 7.00, 'pbv' => 1.30, 'ps' => 1.15];
        $marketMultiples      = ['pe' => 14.00, 'pbv' => 1.80, 'ps' => 1.50];

        $rows = [];
        $addMultiple = function ($name, $mult, $base, $unit) use (&$rows) {
            if ($mult === null || $base === null || $base <= 0) return;
            $rows[] = [
                'name'  => $name,
                'mult'  => $mult,
                'base'  => $base,
                'val'   => round($mult * $base, 0),
                'unit'  => $unit,
            ];
        };

        // Sub Sektor
        $addMultiple('P/E sub-sektor', $subIndustryMultiples['pe'], $eps, 'laba per saham');
        $addMultiple('P/BV sub-sektor', $subIndustryMultiples['pbv'], $bvps, 'nilai buku per saham');
        $addMultiple('P/S sub-sektor', $subIndustryMultiples['ps'], $sps, 'penjualan per saham');

        // Sektor
        $addMultiple('P/E sektor', $sectorMultiples['pe'], $eps, 'laba per saham');
        $addMultiple('P/BV sektor', $sectorMultiples['pbv'], $bvps, 'nilai buku per saham');
        $addMultiple('P/S sektor', $sectorMultiples['ps'], $sps, 'penjualan per saham');

        // Pasar IDX
        $addMultiple('P/E pasar IDX', $marketMultiples['pe'], $eps, 'laba per saham');
        $addMultiple('P/BV pasar IDX', $marketMultiples['pbv'], $bvps, 'nilai buku per saham');
        $addMultiple('P/S pasar IDX', $marketMultiples['ps'], $sps, 'penjualan per saham');

        $this->assertCount(9, $rows);

        // Verifikasi Nilai per Pendekatan
        // P/E Sub-Sektor: 6.50 * 1654.60 = 10.755
        $this->assertEquals(10755, $rows[0]['val']);
        // P/BV Sub-Sektor: 1.20 * 7500 = 9.000
        $this->assertEquals(9000, $rows[1]['val']);

        // Rata-rata Komposit
        $totalVal = array_sum(array_column($rows, 'val'));
        $avgVal = round($totalVal / count($rows), 0);

        $this->assertGreaterThan(9000, $avgVal);
        $this->assertLessThan(25000, $avgVal);
    }

    /**
     * 6. Uji Zero-Normalization pada Relative Valuation untuk Emiten Rugi (EPS <= 0):
     *    Sesuai PRD & .cursorrules Rule 18:
     *    Jika EPS <= 0 (emiten rugi), baris P/E WAJIB DIKECUALIKAN dari kalkulasi
     *    dan DILARANG meminjam EPS lampau atau mengubahnya menjadi nilai absolut!
     *
     * @test
     */
    public function test_relative_valuation_excludes_negative_eps_without_fake_normalization()
    {
        // Emiten Rugi (Contoh ADMG / ACST): EPS = -11.83 IDR
        $epsLoss = -11.83;
        $bvpsValid = 850.0;
        $spsValid = 1200.0;

        $rows = [];
        $addMultiple = function ($name, $mult, $base) use (&$rows) {
            // Guard: dasar wajib positif
            if ($mult === null || $base === null || $base <= 0) return;
            $rows[] = ['name' => $name, 'val' => $mult * $base];
        };

        // Coba tambahkan P/E
        $addMultiple('P/E sub-sektor', 8.0, $epsLoss);
        $addMultiple('P/E sektor', 9.0, $epsLoss);

        // Coba tambahkan P/BV dan P/S
        $addMultiple('P/BV sub-sektor', 1.0, $bvpsValid);
        $addMultiple('P/S sub-sektor', 0.8, $spsValid);

        // Baris P/E harus ditolak dan tidak masuk ke dalam kalkulasi
        $this->assertCount(2, $rows, 'Hanya P/BV dan P/S yang boleh dihitung untuk emiten rugi');
        $this->assertEquals('P/BV sub-sektor', $rows[0]['name']);
        $this->assertEquals('P/S sub-sektor', $rows[1]['name']);
    }

    /**
     * 7. Uji Gordon Growth Model pada Model Diskonto Dividen (DDM):
     *    Formula: Value = D1 / (r - g) = (DPS * (1 + g)) / (r - g)
     *    Jika dividen tidak dilaporkan di database namun EPS positif,
     *    sistem mengestimasikan DPS berbasis payout wajar (35% EPS) sebagai acuan awal.
     *
     * @test
     */
    public function test_ddm_gordon_growth_model_and_dividend_estimation()
    {
        // Skenario A: Emiten dengan Data Dividen Riil (Contoh BBRI / BMRI / PTBA)
        // DPS = Rp 400, Pertumbuhan Dividen g = 5% (0.05), Required Return r = 10% (0.10)
        $dps = 400.0;
        $g = 0.05;
        $r = 0.10;

        $this->assertGreaterThan($g, $r, 'Required return wajib lebih besar daripada dividend growth rate');

        $d1 = $dps * (1 + $g); // Rp 420
        $valPerShare = round($d1 / ($r - $g), 0); // 420 / 0.05 = Rp 8.400

        $this->assertEquals(420.0, $d1);
        $this->assertEquals(8400.0, $valPerShare);

        // Skenario B: Guardrail jika r <= g
        $calcDdm = function ($dpsVal, $gVal, $rVal) {
            if ($rVal <= $gVal) {
                return ['err' => 'Imbal hasil yang diminta harus lebih besar daripada pertumbuhan dividen.'];
            }
            if ($dpsVal <= 0) {
                return ['kosong' => true];
            }
            $d1 = $dpsVal * (1 + $gVal);
            return ['val' => round($d1 / ($rVal - $gVal), 0), 'd1' => $d1];
        };

        $resultError = $calcDdm(400, 0.12, 0.10);
        $this->assertArrayHasKey('err', $resultError);

        // Skenario C: Emiten tanpa dividen eksplisit tapi EPS > 0 (Estimasi 35% Payout)
        $epsSample = 1000.0;
        $estimatedDps = round($epsSample * 0.35, 0); // Rp 350
        $resultEstimated = $calcDdm($estimatedDps, 0.05, 0.10);
        $this->assertArrayHasKey('val', $resultEstimated);
        $this->assertEquals(7350, $resultEstimated['val']);
    }

    /**
     * 8. Uji Verdict Engine (Evaluasi Nilai Intrinsik vs Harga Pasar Terakhir):
     *    - Diskon > +15%  => 'harga di bawah perkiraan' (Undervalued / Hijau #22c98d)
     *    - Premi  < -15%  => 'harga di atas perkiraan' (Overvalued / Merah #ff5c72)
     *    - Di antara -15% s.d. +15% => 'harga mendekati perkiraan' (Fairly Valued / Kuning #e0a940)
     *
     * @test
     */
    public function test_intrinsic_verdict_engine_and_color_thresholds()
    {
        $px = 10000.0; // Harga pasar terakhir Rp 10.000

        $evaluateVerdict = function ($intrinsicVal, $lastPrice) {
            if ($intrinsicVal === null || $lastPrice === null || $lastPrice <= 0) {
                return null;
            }
            $diffPct = (($intrinsicVal / $lastPrice) - 1) * 100;
            if ($diffPct > 15) {
                return [
                    'status' => 'harga di bawah perkiraan',
                    'color'  => '#22c98d', // Green
                    'diff'   => round($diffPct, 1),
                ];
            } elseif ($diffPct < -15) {
                return [
                    'status' => 'harga di atas perkiraan',
                    'color'  => '#ff5c72', // Red
                    'diff'   => round($diffPct, 1),
                ];
            } else {
                return [
                    'status' => 'harga mendekati perkiraan',
                    'color'  => '#e0a940', // Amber
                    'diff'   => round($diffPct, 1),
                ];
            }
        };

        // Kasus 1: Nilai wajar Rp 13.000 vs Harga Rp 10.000 (+30% -> Undervalued)
        $v1 = $evaluateVerdict(13000, $px);
        $this->assertEquals('harga di bawah perkiraan', $v1['status']);
        $this->assertEquals('#22c98d', $v1['color']);
        $this->assertEquals(30.0, $v1['diff']);

        // Kasus 2: Nilai wajar Rp 7.000 vs Harga Rp 10.000 (-30% -> Overvalued)
        $v2 = $evaluateVerdict(7000, $px);
        $this->assertEquals('harga di atas perkiraan', $v2['status']);
        $this->assertEquals('#ff5c72', $v2['color']);
        $this->assertEquals(-30.0, $v2['diff']);

        // Kasus 3: Nilai wajar Rp 10.500 vs Harga Rp 10.000 (+5% -> Fair Value)
        $v3 = $evaluateVerdict(10500, $px);
        $this->assertEquals('harga mendekati perkiraan', $v3['status']);
        $this->assertEquals('#e0a940', $v3['color']);
        $this->assertEquals(5.0, $v3['diff']);
    }

    /**
     * 9. Uji Proteksi Emiten Tanpa Data Laporan Keuangan (Empty / No Data Guard):
     *    Jika emiten belum mengunggah laporan keuangan (empty dataset),
     *    sistem menampilkan pesan 'Nilai Intrinsik belum tersedia' tanpa exception error.
     *
     * @test
     */
    public function test_no_data_guard_for_unpopulated_emitens()
    {
        $emitenDataset = [
            'empty'   => true,
            'no_data' => true,
            'labels'  => [],
        ];

        $checkDataAvailability = function ($F, $code) {
            if (!$F || !empty($F['empty']) || !empty($F['no_data']) || empty($F['labels'])) {
                return [
                    'available' => false,
                    'message'   => "Nilai Intrinsik {$code} belum tersedia",
                    'detail'    => 'Data laporan keuangan belum di-upload di sistem untuk emiten ini.',
                ];
            }
            return ['available' => true];
        };

        $resEmpty = $checkDataAvailability($emitenDataset, 'NEW1');
        $this->assertFalse($resEmpty['available']);
        $this->assertEquals('Nilai Intrinsik NEW1 belum tersedia', $resEmpty['message']);

        $resPopulated = $checkDataAvailability(['empty' => false, 'labels' => ['2026 Q1', '2026 Q2']], 'AADI');
        $this->assertTrue($resPopulated['available']);
    }

    /**
     * 10. Uji Format Satuan Display Finansial (Standar Miliar vs Triliun & Format Angka Indonesia):
     *     - Nilai < 1.000 Miliar => akhiran 'M' (atau 'B')
     *     - Nilai >= 1.000 Miliar => akhiran 'T'
     *
     * @test
     */
    public function test_display_units_billion_vs_trillion_formatting_standards()
    {
        $formatFinancial = function ($v) {
            if ($v === null || !is_numeric($v)) return '—';
            $abs = abs($v);
            if ($abs >= 1000) {
                return number_format($v / 1000, 2, ',', '.') . ' T';
            }
            return number_format($v, 1, ',', '.') . ' M';
        };

        // 450 Miliar (Dilarang menampilkan 450 T)
        $this->assertEquals('450,0 M', $formatFinancial(450.0));

        // 2.500 Miliar => 2,50 T
        $this->assertEquals('2,50 T', $formatFinancial(2500.0));

        // -1.123,37 Miliar => -1,12 T
        $this->assertEquals('-1,12 T', $formatFinancial(-1123.37));
    }
}
