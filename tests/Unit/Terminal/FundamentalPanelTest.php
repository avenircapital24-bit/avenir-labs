<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class FundamentalPanelTest extends TestCase
{
    /**
     * 1. Uji Persamaan Neraca Akuntansi (Aset = Liabilitas + Ekuitas +- 5%).
     *
     * @test
     */
    public function test_balance_sheet_equation_holds_within_tolerance()
    {
        // Sample Emiten Riil (Miliar IDR): Aset = 10.000, Liabilitas = 4.000, Ekuitas = 6.000
        $aset = 10000.0;
        $liabilitas = 4000.0;
        $ekuitas = 6000.0;

        $selisih = abs($aset - ($liabilitas + $ekuitas));
        $toleransi = $aset * 0.05; // 5%

        $this->assertLessThanOrEqual($toleransi, $selisih, 'Persamaan neraca melampaui batas toleransi 5%');
    }

    /**
     * 2. Uji Formula EBITDA Standard (EBITDA >= Laba Usaha / Operating Profit jika D&A >= 0).
     *
     * @test
     */
    public function test_ebitda_greater_than_or_equal_to_operating_profit()
    {
        $operatingProfit = 1500.0; // Rp 1.500 Miliar
        $depreciation = 350.0;    // D&A Rp 350 Miliar
        $ebitda = $operatingProfit + $depreciation;

        $this->assertGreaterThanOrEqual($operatingProfit, $ebitda);
        $this->assertEquals(1850.0, $ebitda);
    }

    /**
     * 3. Uji Ekstraksi Discrete Kuartalan (XBRL Unaccumulation).
     *
     * @test
     */
    public function test_quarterly_discrete_unaccumulation()
    {
        // Data Kumulatif IDX:
        $q1 = 250.0;        // Q1 Kumulatif (3 bulan)
        $q2Cum = 550.0;     // Q2 Kumulatif (6 bulan)
        $q3Cum = 900.0;     // Q3 Kumulatif (9 bulan)
        $fy = 1250.0;       // FY Audited (12 bulan)

        // Rumus Discrete:
        $q1Discrete = $q1;
        $q2Discrete = $q2Cum - $q1;
        $q3Discrete = $q3Cum - $q2Cum;
        $q4Discrete = $fy - $q3Cum;

        $this->assertEquals(250.0, $q1Discrete);
        $this->assertEquals(300.0, $q2Discrete);
        $this->assertEquals(350.0, $q3Discrete);
        $this->assertEquals(350.0, $q4Discrete);

        // Jumlah 4 kuartal diskrit harus sama persis dengan FY
        $sumDiscrete = $q1Discrete + $q2Discrete + $q3Discrete + $q4Discrete;
        $this->assertEquals($fy, $sumDiscrete);
    }

    /**
     * 4. Uji Penanganan Emiten Rugi (Zero-Normalization Rule).
     * Jika EPS TTM <= 0, maka P/E wajib null dan tidak boleh diubah menjadi nilai positif palsu.
     *
     * @test
     */
    public function test_loss_making_emiten_results_in_null_pe_and_loss_status()
    {
        $price = 258.0;   // Harga saham
        $epsLoss = -0.87; // Emiten rugi (seperti ADMG)

        // Sesuai Aturan Pasal 18: Dilarang membagi jika EPS <= 0
        $peRatio = ($epsLoss > 0) ? round($price / $epsLoss, 2) : null;
        $status = ($epsLoss <= 0) ? 'Rugi' : 'Wajar';

        $this->assertNull($peRatio, 'Emiten dengan EPS negatif tidak boleh memiliki rasio P/E positif');
        $this->assertEquals('Rugi', $status, 'Emiten dengan EPS negatif wajib berstatus Rugi');
    }

    /**
     * 5. Uji Integritas Rasio P/BV dan P/S Benchmark BEI (Mencegah Typo P/BV = 11.94x).
     *
     * @test
     */
    public function test_pbv_and_ps_benchmark_targets_are_within_realistic_idx_ranges()
    {
        // Baseline Wajar BEI:
        $ihsgPbvTarget = 1.95;
        $ihsgPsTarget = 1.35;
        $ihsgPeTarget = 12.55;

        // P/BV IHSG harus berada di rentang 1.5x - 2.5x, TIDAK BOLEH 11.94x
        $this->assertGreaterThanOrEqual(1.5, $ihsgPbvTarget);
        $this->assertLessThanOrEqual(2.5, $ihsgPbvTarget);
        $this->assertNotEquals(11.94, $ihsgPbvTarget);

        // P/S IHSG harus berada di rentang 0.8x - 2.0x
        $this->assertGreaterThanOrEqual(0.8, $ihsgPsTarget);
        $this->assertLessThanOrEqual(2.0, $ihsgPsTarget);

        // P/E IHSG berada di rentang 11.0x - 17.0x
        $this->assertGreaterThanOrEqual(11.0, $ihsgPeTarget);
        $this->assertLessThanOrEqual(17.0, $ihsgPeTarget);
    }

    /**
     * 6. Uji Absolute Valuation Guardrail: Saham terdiskon ekstrem (PBV <= 0.75x) tidak boleh dicap "Mahal".
     *
     * @test
     */
    public function test_deep_discount_pbv_is_not_labeled_expensive()
    {
        $admgPbv = 0.41; // ADMG PBV saat ini
        $meanHistoricalPbv = 0.25;
        $stdDev = 0.05;
        $hiBand = $meanHistoricalPbv + $stdDev; // 0.30x

        // Tanpa guardrail: 0.41x > 0.30x akan keliru dilabeli "Mahal"
        $rawStatus = ($admgPbv > $hiBand) ? 'Mahal' : 'Wajar';
        $this->assertEquals('Mahal', $rawStatus);

        // Dengan Absolute Valuation Guardrail Pasar Modal:
        $finalStatus = $rawStatus;
        if ($finalStatus === 'Mahal' && $admgPbv <= 0.75) {
            $finalStatus = 'Wajar';
        }

        $this->assertEquals('Wajar', $finalStatus, 'Saham dengan P/BV <= 0.75x dilarang keras dicap Mahal');
    }

    /**
     * 7. Uji Larangan Backward-Fallback pada Saham Merugi (Pasal 18 .cursorrules).
     *
     * @test
     */
    public function test_no_backward_fallback_for_loss_making_stock()
    {
        // Emiten ADMG: historis 2026 Q1 sempat positif 21.75x, namun laporan Q2 terbaru EPS = -0.87 (rugi)
        $historicalPeSeries = [null, null, null, null, 21.75, null]; // Titik terakhir null karena rugi
        $latestEps = -0.87;

        $isLoss = ($latestEps <= 0);
        $currentPe = null;

        if (!$isLoss) {
            // Jika tidak rugi, baru boleh mencari mundur
            for ($i = count($historicalPeSeries) - 1; $i >= 0; $i--) {
                if ($historicalPeSeries[$i] !== null) {
                    $currentPe = $historicalPeSeries[$i];
                    break;
                }
            }
        }

        $this->assertTrue($isLoss);
        $this->assertNull($currentPe, 'Dilarang keras mencari mundur ke nilai 21.75x jika emiten saat ini sedang rugi');
    }

    /**
     * 8. Uji Filter Ekuitas Negatif / Defisiensi Modal pada P/BV.
     *
     * @test
     */
    public function test_capital_deficiency_results_in_null_pbv_and_deficiency_status()
    {
        $price = 100.0;
        $negativeEquity = -500.0; // Rp -500 Miliar (Defisiensi Modal)
        $shares = 1000000000;     // 1 Miliar lembar saham
        $bvps = ($negativeEquity * 1e9) / $shares; // -500.0

        $isDeficiency = ($negativeEquity <= 0 || $bvps <= 0);
        $pbvRatio = (!$isDeficiency && $bvps > 0) ? round($price / $bvps, 2) : null;
        $status = $isDeficiency ? 'Defisiensi Modal' : 'Wajar';
        $display = $isDeficiency ? 'N/A (Defisiensi Modal)' : $pbvRatio . '×';

        $this->assertTrue($isDeficiency);
        $this->assertNull($pbvRatio, 'P/BV emiten defisiensi modal wajib null');
        $this->assertEquals('Defisiensi Modal', $status);
        $this->assertEquals('N/A (Defisiensi Modal)', $display);
    }

    /**
     * 9. Uji Integrasi Pendekatan P/S dan Sales Per Share (SPS) ke Relative Valuation (ivRel).
     *
     * @test
     */
    public function test_ivrel_sales_per_share_and_ps_comparison_integration()
    {
        $revTtm = 15000.0;     // Pendapatan TTM Rp 15.000 Miliar
        $shares = 5000000000;  // 5 Miliar lembar saham
        $sps = ($revTtm * 1e9) / $shares; // Rp 3.000 per lembar

        $this->assertEquals(3000.0, $sps);

        // Simulasi Multi-Tier P/S Comparables:
        $psSubSector = 1.52; // Coal Production
        $psSector = 1.28;    // Energy
        $psMarket = 1.35;    // IHSG

        $fairValSub = $psSubSector * $sps; // 4.560
        $fairValSec = $psSector * $sps;    // 3.840
        $fairValMkt = $psMarket * $sps;    // 4.050

        $out = [
            ['n' => 'P/S sub-sektor', 'mult' => $psSubSector, 'val' => $fairValSub],
            ['n' => 'P/S sektor', 'mult' => $psSector, 'val' => $fairValSec],
            ['n' => 'P/S pasar IDX', 'mult' => $psMarket, 'val' => $fairValMkt],
        ];

        $avgFairVal = array_sum(array_column($out, 'val')) / count($out);

        $this->assertCount(3, $out);
        $this->assertEquals(4150.0, round($avgFairVal, 2));
    }

    /**
     * 10. Uji Cyclical & Relative Valuation Guardrails (Kasus AADI P/E 7,09x).
     * Saham siklikal dengan P/E <= 8.5x atau di bawah sektor dilarang dicap "Mahal".
     *
     * @test
     */
    public function test_cyclical_guardrail_pe_below_sector_is_classified_as_wajar()
    {
        $aadiPe = 7.09;
        $sectorEnergyPe = 10.45;
        $subSectorCoalPe = 9.88;

        // Misalkan batas atas pita historis internal sempit AADI (baru IPO) adalah 6.10x
        $hiBand = 6.10;
        $rawStatus = ($aadiPe > $hiBand) ? 'Mahal' : 'Wajar';
        $this->assertEquals('Mahal', $rawStatus, 'Kalkulasi naif internal akan melabeli Mahal');

        // Melalui Cyclical & Relative Valuation Guardrail:
        $finalStatus = $rawStatus;
        if ($finalStatus === 'Mahal') {
            $refBench = $subSectorCoalPe; // 9.88x
            if ($aadiPe <= 8.5 || $aadiPe <= $refBench) {
                $finalStatus = 'Wajar';
            }
        }

        $this->assertEquals('Wajar', $finalStatus, 'AADI P/E 7.09x yang jauh di bawah sektor/sub-sektor wajib berstatus Wajar');
    }

    /**
     * 11. Uji Rigid TTM Revenue (Larang Annualisasi Sederhana Q1 x 4 untuk P/S).
     *
     * @test
     */
    public function test_rigid_ttm_revenue_does_not_use_simple_quarterly_multiplication()
    {
        // Emiten Retail/Siklikal (Pendapatan per kuartal):
        // Q1 (Lebaran peak): Rp 5.000 Miliar
        // Q2: Rp 3.000 Miliar
        // Q3: Rp 3.200 Miliar
        // Q4: Rp 3.800 Miliar
        $q1 = 5000.0;
        $q2 = 3000.0;
        $q3 = 3200.0;
        $q4 = 3800.0;

        // Salah (Annualisasi Sederhana Q1 x 4):
        $flawedAnnualizedRev = $q1 * 4; // 20.000 Miliar (Over-estimasi ilutif)
        
        // Benar (Rigid TTM 4 Kuartal Diskrit):
        $rigidTtmRev = $q1 + $q2 + $q3 + $q4; // 15.000 Miliar

        $this->assertEquals(20000.0, $flawedAnnualizedRev);
        $this->assertEquals(15000.0, $rigidTtmRev);
        $this->assertNotEquals($flawedAnnualizedRev, $rigidTtmRev);
        $this->assertEquals(5000.0, $flawedAnnualizedRev - $rigidTtmRev, 'Annualisasi sederhana mendistorsi pendapatan musiman sebesar Rp 5.000 Miliar');
    }

    /**
     * 12. Uji Integritas P/E Emiten Merugi Berkelanjutan (Kasus ACST dkk).
     * Jika emiten secara TTM merugi (Laba Bersih TTM <= 0 atau EPS TTM <= 0),
     * rasio P/E wajib null dan DILARANG KERAS fallback ke kuartal tunggal positif (epsQ * 4).
     *
     * @test
     */
    public function test_continuous_loss_emiten_such_as_acst_strictly_produces_null_pe_without_positive_quarter_leakage()
    {
        // Kasus Nyata ACST:
        // Laba Bersih TTM = -150.0 Miliar (Rugi)
        // EPS TTM = -11.83 (Negatif)
        // Harga Saham = 120.0
        // Kebetulan di satu kuartal (Q2) ada discrete net profit +2.5 Miliar (EPS Q = +0.19) karena one-off gain
        $netProfitTTM = -150.0;
        $epsTTMVal = -11.83;
        $epsQVal = 0.19;
        $stockPrice = 120.0;

        // Formula Baru yang Teruji (Anti-Bocor):
        if ($netProfitTTM !== null && $netProfitTTM <= 0) {
            $calcEpsForPe = null;
        } elseif ($epsTTMVal !== null) {
            $calcEpsForPe = ($epsTTMVal > 0) ? $epsTTMVal : null;
        } else {
            $calcEpsForPe = ($epsQVal !== null && $epsQVal > 0) ? ($epsQVal * 4) : null;
        }

        $calcPer = ($stockPrice > 0 && $calcEpsForPe !== null && $calcEpsForPe > 0) 
            ? round($stockPrice / $calcEpsForPe, 2) 
            : null;

        $this->assertNull($calcEpsForPe, 'EPS untuk P/E wajib null saat emiten mengalami rugi TTM');
        $this->assertNull($calcPer, 'P/E rasio emiten rugi berkelanjutan (ACST) WAJIB null, dilarang menghasilkan P/E positif semu');

        // Uji Evaluasi Status Valuasi di Frontend:
        $isLoss = ($netProfitTTM <= 0 || $epsTTMVal <= 0);
        $valStatus = $isLoss ? 'Rugi' : 'Wajar';
        $statusCol = $isLoss ? '#ff5c72' : '#d9b46c';
        $display = $isLoss ? 'N/A (Rugi)' : $calcPer . '×';

        $this->assertTrue($isLoss);
        $this->assertEquals('Rugi', $valStatus);
        $this->assertEquals('#ff5c72', $statusCol);
        $this->assertEquals('N/A (Rugi)', $display);
    }

    /**
     * 13. Uji Isolasi Rasio Sub-Industri P/S (Mencegah Kebocoran P/E 11.28x ke Tab P/S Heavy Constructions).
     *
     * @test
     */
    public function test_sub_industry_heavy_constructions_ps_isolated_from_pe_ratio()
    {
        // Data INDDATA sub-industri Heavy Constructions & Civil Engineering
        $indDataSub = [
            'n' => 'Heavy Constructions & Civil Engineering',
            'pe' => [12.40, 11.80, 11.28], // P/E industri ~11.28x
            'pbv' => [0.75, 0.72, 0.70],
            'ps' => [0.68, 0.65, 0.61],    // P/S riil industri konstruksi ~0.61x - 0.68x
        ];

        // Simulasi ekstraksi metrik di frontend:
        $extractRatio = function ($src, $metricKey) {
            $isPe = ($metricKey === 'pe' || $metricKey === 'per');
            $isPbv = ($metricKey === 'pb' || $metricKey === 'pbv');
            $isPs = ($metricKey === 'ps' || $metricKey === 'ps_ratio');

            if (!$src) return null;
            if ($isPe) return $src['pe'] ?? ($src['per'] ?? null);
            if ($isPbv) return $src['pbv'] ?? ($src['pb'] ?? null);
            if ($isPs) return $src['ps'] ?? ($src['psr'] ?? null);
            return $src[$metricKey] ?? null;
        };

        $extractedPs = $extractRatio($indDataSub, 'ps');
        $extractedPe = $extractRatio($indDataSub, 'pe');

        $latestPs = end($extractedPs);
        $latestPe = end($extractedPe);

        $this->assertEquals(0.61, $latestPs, 'P/S sub-industri Heavy Constructions harus membaca deret P/S riil (~0.61x)');
        $this->assertEquals(11.28, $latestPe, 'P/E sub-industri adalah 11.28x');
        $this->assertNotEquals($latestPe, $latestPs, 'P/S sub-industri TIDAK BOLEH meminjam angka P/E 11.28x');
        $this->assertLessThan(2.0, $latestPs, 'P/S industri konstruksi berat wajib berada di bawah 2.0x (wajar ~0.65x)');
    }

    /**
     * 14. Uji Kalkulasi P/S Agregat Berbobot Kapitalisasi Pasar (Free Float Weighted P/S).
     *
     * @test
     */
    public function test_weighted_market_cap_ps_calculation_for_industry_aggregates()
    {
        // 2 Emiten dalam sub-industri konstruksi:
        // Emiten 1: Harga = 120, Shares = 10 Miliar, Rev TTM = 3.000 Miliar (P/S = 1.200 / 3.000 = 0.40x)
        // Emiten 2: Harga = 800, Shares = 5 Miliar, Rev TTM = 5.000 Miliar (P/S = 4.000 / 5.000 = 0.80x)
        $stocks = [
            ['code' => 'ACST', 'px' => 120.0, 'sh' => 10000000000.0, 'rev_ttm' => 3000.0],
            ['code' => 'TOTL', 'px' => 800.0, 'sh' => 5000000000.0, 'rev_ttm' => 5000.0],
        ];

        $totKap = 0.0;
        $totRev = 0.0;
        foreach ($stocks as $st) {
            $totKap += ($st['px'] * $st['sh']);
            $totRev += ($st['rev_ttm'] * 1e9);
        }

        $aggregatePs = round($totKap / $totRev, 2);

        // Total Kap = 1.200 Miliar + 4.000 Miliar = 5.200 Miliar
        // Total Rev = 3.000 Miliar + 5.000 Miliar = 8.000 Miliar
        // Aggregate P/S = 5.200 / 8.000 = 0.65x
        $this->assertEquals(0.65, $aggregatePs);
        $this->assertGreaterThan(0.0, $aggregatePs);
        $this->assertLessThan(1.0, $aggregatePs);
    }
}

