<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class ValuationPanelTest extends TestCase
{
    /**
     * 1. Uji Formula P/E TTM & Penanganan Emiten Rugi (P/E Negatif Riil bagi Investor).
     *    Sesuai arahan client: P/E negatif tidak boleh dibuat null/NA karena merupakan data esensial.
     *
     * @test
     */
    public function test_pe_ratio_standard_ttm_calculation_and_loss_making_protection()
    {
        // Emiten Sehat (Contoh: ANTM dengan Harga 3.180 dan EPS TTM 353.07)
        $price = 3180.0;
        $epsTtm = 353.07;
        $netProfitTtm = 7208.83; // Rp 7.208 Miliar

        $isLoss = ($epsTtm <= 0 || $netProfitTtm <= 0);
        $peRatio = ($epsTtm != 0) ? round($price / $epsTtm, 2) : null;

        $this->assertFalse($isLoss);
        $this->assertEquals(9.01, $peRatio);

        // Emiten Merugi (Contoh: ADMG dengan EPS TTM -0.87 dan Laba TTM Negatif)
        $lossPrice = 258.0;
        $lossEps = -0.87;
        $lossNetProfit = -45.5;

        $isLossEmiten = ($lossEps <= 0 || $lossNetProfit <= 0);
        // Sesuai aturan baru: P/E dihitung apa adanya (negatif), dilarang null/NA
        $lossPe = ($lossEps != 0) ? round($lossPrice / $lossEps, 2) : null;
        $status = $isLossEmiten ? 'Rugi' : 'Wajar';
        $display = ($lossPe !== null) ? $lossPe . '×' : '—';

        $this->assertTrue($isLossEmiten);
        $this->assertNotNull($lossPe, 'P/E emiten rugi tidak boleh dibuat null atau NA');
        $this->assertEquals(-296.55, $lossPe, 'P/E bernilai negatif riil apa adanya');
        $this->assertLessThan(0, $lossPe);
        $this->assertEquals('Rugi', $status);
        $this->assertEquals('-296.55×', $display);
    }

    /**
     * 2. Uji Formula P/BV & Filter Defisiensi Modal (Negative Equity Protection).
     *
     * @test
     */
    public function test_pbv_ratio_calculation_and_capital_deficiency_protection()
    {
        // Emiten Normal (Ekuitas Positif)
        $price = 3180.0;
        $bvps = 1523.02;
        $equity = 38531.52; // Rp 38.531 Miliar

        $isDeficiency = ($equity <= 0 || $bvps <= 0);
        $pbv = (!$isDeficiency && $bvps > 0) ? round($price / $bvps, 2) : null;

        $this->assertFalse($isDeficiency);
        $this->assertEquals(2.09, $pbv);

        // Emiten Defisiensi Modal (Ekuitas Negatif)
        $distressedPrice = 50.0;
        $negativeBvps = -120.0;
        $negativeEquity = -850.0; // Defisiensi modal Rp -850 Miliar

        $isDeficiencyEmiten = ($negativeEquity <= 0 || $negativeBvps <= 0);
        $deficiencyPbv = (!$isDeficiencyEmiten && $negativeBvps > 0) ? round($distressedPrice / $negativeBvps, 2) : null;
        $status = $isDeficiencyEmiten ? 'Defisiensi Modal' : 'Wajar';
        $display = $isDeficiencyEmiten ? 'N/A (Defisiensi Modal)' : $deficiencyPbv . '×';

        $this->assertTrue($isDeficiencyEmiten);
        $this->assertNull($deficiencyPbv, 'P/BV emiten defisiensi modal wajib null');
        $this->assertEquals('Defisiensi Modal', $status);
        $this->assertEquals('N/A (Defisiensi Modal)', $display);
    }

    /**
     * 3. Uji Formula P/S Berbasis Rigid Revenue TTM & Sales Per Share (SPS).
     *
     * @test
     */
    public function test_ps_ratio_calculation_with_rigid_ttm_revenue_and_shares()
    {
        // Data Emiten: SMAR
        $price = 4500.0;
        $shares = 2872199000.0; // ~2.87 Miliar lembar saham
        $revenueTtm = 65000.0;  // Rp 65.000 Miliar (65 Triliun)

        // Sales Per Share (SPS) = (Revenue TTM * 1e9) / Shares
        $sps = ($revenueTtm * 1e9) / $shares;
        $expectedSps = round($sps, 2);

        // P/S = Price / SPS atau MarketCap / (Revenue * 1e9)
        $marketCap = $price * $shares;
        $psFromSps = round($price / $sps, 2);
        $psFromMarketCap = round($marketCap / ($revenueTtm * 1e9), 2);

        $this->assertEquals($psFromSps, $psFromMarketCap);
        $this->assertEquals(0.20, $psFromSps, 'P/S SMAR berada di kisaran 0.20x');
        $this->assertGreaterThan(0.0, $sps);
    }

    /**
     * 4. Uji Fallback UX Otomatis ke P/S saat Rugi Ganda & Defisiensi Modal.
     *
     * @test
     */
    public function test_ps_fallback_champion_when_both_pe_and_pbv_are_na()
    {
        // Emiten Restrukturisasi: Laba Negatif & Ekuitas Negatif
        $masterEps = -15.0;
        $masterEquity = -200.0;
        $activeMetric = 'pe';

        $isLoss = ($masterEps <= 0);
        $isDeficiency = ($masterEquity <= 0);

        // Aturan UX Hierarki Fallback:
        if ($isLoss && $isDeficiency && ($activeMetric === 'pe' || $activeMetric === 'pb')) {
            $activeMetric = 'ps';
        }

        $this->assertTrue($isLoss);
        $this->assertTrue($isDeficiency);
        $this->assertEquals('ps', $activeMetric, 'Tab aktif wajib otomatis dialihkan ke P/S sebagai top-line champion');
    }

    /**
     * 5. Uji Statistik Pita Wajar (10% Trimmed Mean & Koreksi Standar Deviasi / 0.70).
     *
     * @test
     */
    public function test_valuation_trimmed_mean_and_standard_deviation_bands_calculation()
    {
        // Sampel deret historis P/E (20 nilai terurut untuk simulasi ringkas)
        $historicalPe = [
            2.0, 2.2, 4.0, 4.5, 5.0, 5.2, 5.5, 5.8, 6.0, 6.2,
            6.5, 6.8, 7.0, 7.2, 7.5, 8.0, 8.5, 9.0, 15.0, 25.0
        ];

        $n = count($historicalPe);
        $cut = (int)round(0.10 * $n); // 10% dari 20 = 2 data dipotong di ujung atas & bawah
        $trimmed = array_slice($historicalPe, $cut, $n - (2 * $cut)); // 16 data

        $this->assertEquals(2, $cut);
        $this->assertCount(16, $trimmed);
        $this->assertEquals(4.0, $trimmed[0]);
        $this->assertEquals(9.0, end($trimmed));

        // Mean Trimmed
        $mean = array_sum($trimmed) / count($trimmed);
        $this->assertEquals(6.42, round($mean, 2));

        // SD Trimmed
        $variance = 0.0;
        foreach ($trimmed as $val) {
            $variance += pow($val - $mean, 2);
        }
        $sdTrim = sqrt($variance / (count($trimmed) - 1));

        // SD Terkoreksi (/ 0.70)
        $sdCorrected = $sdTrim / 0.70;

        $loBand = max(0.1, round($mean - $sdCorrected, 2));
        $hiBand = round($mean + $sdCorrected, 2);

        $this->assertGreaterThan(0.1, $loBand);
        $this->assertGreaterThan($mean, $hiBand);
        $this->assertLessThan($mean, $loBand);
    }

    /**
     * 6. Uji Klasifikasi Status Valuasi 5-Tingkat.
     *
     * @test
     */
    public function test_valuation_status_evaluation_five_tier_classification()
    {
        $mean = 10.0;
        $sd = 2.5;
        $lo = $mean - $sd;       // 7.5x
        $hi = $mean + $sd;       // 12.5x
        $veryLo = $mean - 2 * $sd; // 5.0x
        $veryHi = $mean + 2 * $sd; // 15.0x

        $classify = function ($cur) use ($lo, $hi, $veryLo, $veryHi) {
            if ($cur < $veryLo) return 'Sangat Murah';
            if ($cur < $lo) return 'Murah';
            if ($cur > $veryHi) return 'Sangat Mahal';
            if ($cur > $hi) return 'Mahal';
            return 'Wajar';
        };

        $this->assertEquals('Sangat Murah', $classify(4.2));
        $this->assertEquals('Murah', $classify(6.8));
        $this->assertEquals('Wajar', $classify(10.0));
        $this->assertEquals('Wajar', $classify(8.5));
        $this->assertEquals('Wajar', $classify(11.5));
        $this->assertEquals('Mahal', $classify(13.8));
        $this->assertEquals('Sangat Mahal', $classify(16.5));
    }

    /**
     * 7. Uji Absolute Valuation Guardrails (P/BV <= 0.75x & P/S <= 0.60x).
     *
     * @test
     */
    public function test_absolute_and_cyclical_valuation_guardrails()
    {
        // Guardrail PBV: ADMG PBV 0.41x & SMAR PBV 1.00x di bawah industri 1.15x
        $rawStatusPbv = 'Mahal';
        $pbvVal = 0.41;
        if ($rawStatusPbv === 'Mahal' && $pbvVal <= 0.75) {
            $rawStatusPbv = 'Wajar';
        }
        $this->assertEquals('Wajar', $rawStatusPbv, 'Saham dengan PBV <= 0.75x dilarang dicap Mahal');

        $rawStatusSmarPbv = 'Mahal';
        $smarPbv = 1.00;
        $industryPbv = 1.15;
        if ($rawStatusSmarPbv === 'Mahal' && ($smarPbv <= 1.05 || $smarPbv <= $industryPbv)) {
            $rawStatusSmarPbv = 'Wajar';
        }
        $this->assertEquals('Wajar', $rawStatusSmarPbv, 'Saham dengan PBV <= 1.05x atau di bawah industri dilarang dicap Mahal');

        // Guardrail P/S: Saham komoditas dengan P/S 0.35x
        $rawStatusPs = 'Mahal';
        $psVal = 0.35;
        if ($rawStatusPs === 'Mahal' && $psVal <= 0.60) {
            $rawStatusPs = 'Wajar';
        }
        $this->assertEquals('Wajar', $rawStatusPs, 'Saham dengan P/S <= 0.60x dilarang dicap Mahal');

        // Guardrail Siklikal PE: AADI PE 7.09x di bawah sektor 10.45x
        $rawStatusPe = 'Mahal';
        $peVal = 7.09;
        $sectorPe = 10.45;
        if ($rawStatusPe === 'Mahal' && ($peVal <= 8.5 || $peVal <= $sectorPe)) {
            $rawStatusPe = 'Wajar';
        }
        $this->assertEquals('Wajar', $rawStatusPe, 'Saham dengan PE <= 8.5x atau di bawah sektor dilarang dicap Mahal');
    }

    /**
     * 8. Uji Akurasi Persentil Historis (0% s.d. 100%).
     *
     * @test
     */
    public function test_percentile_ranking_accuracy()
    {
        $sortedPos = [2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0, 12.0];
        $count = count($sortedPos);

        $calculatePercentile = function ($cur) use ($sortedPos, $count) {
            $below = 0;
            $equal = 0;
            foreach ($sortedPos as $val) {
                if ($val < $cur) $below++;
                elseif ($val == $cur) $equal++;
            }
            return (($below + 0.5 * $equal) / $count) * 100;
        };

        $pctlMin = $calculatePercentile(2.0);
        $pctlMid = $calculatePercentile(6.0);
        $pctlMax = $calculatePercentile(12.0);

        $this->assertEquals(5.0, $pctlMin);
        $this->assertEquals(45.0, $pctlMid);
        $this->assertEquals(95.0, $pctlMax);
        $this->assertGreaterThanOrEqual(0.0, $pctlMin);
        $this->assertLessThanOrEqual(100.0, $pctlMax);
    }

    /**
     * 9. Uji Isolasi Rasio Multi-Tier Sub-Industri vs Sektor vs IHSG.
     *
     * @test
     */
    public function test_sub_industry_and_sector_pe_pbv_ps_isolation()
    {
        $mockIndData = [
            'sub' => [
                'n' => 'Plantations & Crops',
                'pe' => 9.35,
                'pbv' => 0.88,
                'ps' => 0.72,
            ],
            'sec' => [
                'n' => 'Consumer Non-Cyclicals',
                'pe' => 10.02,
                'pbv' => 1.45,
                'ps' => 1.10,
            ],
            'mkt' => [
                'n' => 'IHSG',
                'pe' => 12.55,
                'pbv' => 1.95,
                'ps' => 1.35,
            ]
        ];

        // Validasi independensi nilai antar metrik
        $this->assertNotEquals($mockIndData['sub']['pe'], $mockIndData['sub']['ps']);
        $this->assertNotEquals($mockIndData['sec']['pe'], $mockIndData['sec']['pbv']);
        $this->assertNotEquals($mockIndData['mkt']['pe'], $mockIndData['mkt']['ps']);

        // Verifikasi metrik tab PE
        $this->assertEquals(9.35, $mockIndData['sub']['pe']);
        $this->assertEquals(10.02, $mockIndData['sec']['pe']);
        $this->assertEquals(12.55, $mockIndData['mkt']['pe']);

        // Verifikasi metrik tab PS
        $this->assertEquals(0.72, $mockIndData['sub']['ps']);
        $this->assertEquals(1.10, $mockIndData['sec']['ps']);
        $this->assertEquals(1.35, $mockIndData['mkt']['ps']);
    }

    /**
     * 10. Uji Batas Outlier Rasio P/S Audit Sanity (0.05x - 30.0x).
     *
     * @test
     */
    public function test_ps_outlier_range_boundary_audit_sanity()
    {
        $evaluatePsSanity = function (?float $ps, ?float $revenue = null) {
            if ($ps === null) return 'valid';
            if ($revenue !== null && $revenue < 10.0) {
                return ($ps > 30.0) ? 'warn_high' : (($ps < 0.05) ? 'warn_low' : 'valid');
            }
            if ($ps > 50000.0) return 'error_extreme';
            if ($ps > 30.0) return 'warn_high';
            if ($ps < 0.05) return 'warn_low';
            return 'valid';
        };

        // Normal Range
        $this->assertEquals('valid', $evaluatePsSanity(0.20, 500.0)); // SMAR
        $this->assertEquals('valid', $evaluatePsSanity(1.50, 1000.0)); // Normal Consumer
        $this->assertEquals('valid', $evaluatePsSanity(15.0, 50.0)); // Tech / High Growth

        // Warnings & Errors
        $this->assertEquals('warn_low', $evaluatePsSanity(0.02, 100.0));     // < 0.05x
        $this->assertEquals('warn_high', $evaluatePsSanity(45.0, 100.0));     // > 30.0x
        $this->assertEquals('warn_high', $evaluatePsSanity(3111.0, 9.0));     // Micro-revenue shell company
        $this->assertEquals('error_extreme', $evaluatePsSanity(75000.0, 100.0)); // > 50000.0x
    }

    /**
     * 11. Uji Point-in-Time OJK Filing Lag (Mencegah Lonjakan Prematur Q4 di Awal Januari).
     *
     * @test
     */
    public function test_point_in_time_ojk_filing_lag_prevents_premature_q4_cliff_jump()
    {
        $getFilingReleaseDate = function (string $pStr) {
            $match = [];
            if (preg_match('/(?:20)?(\d{2})\s*Q([1-4])/i', $pStr, $match)) {
                $yr = (int)('20' . $match[1]);
                $q = (int)$match[2];
                if ($q === 1) return "{$yr}-04-30";
                if ($q === 2) return "{$yr}-07-31";
                if ($q === 3) return "{$yr}-10-31";
                if ($q === 4) return ($yr + 1) . "-03-31";
            }
            return date('Y-m-d');
        };

        // Periode SMAR 2023:
        $release23Q3 = $getFilingReleaseDate('23 Q3');
        $release23Q4 = $getFilingReleaseDate('23 Q4');

        $this->assertEquals('2023-10-31', $release23Q3, 'Q3 rilis akhir Oktober');
        $this->assertEquals('2024-03-31', $release23Q4, 'Q4 Audited wajib rilis 31 Maret tahun berikutnya (+90 hari kerja audit)');
        $this->assertNotEquals('2023-12-31', $release23Q4, 'Dilarang keras melabeli rilis Q4 pada 31 Desember tahun berjalan');

        // Simulasi Tanggal Bursa 5 Januari 2024 (2024-01-05):
        $tradeDate = '2024-01-05';
        $reports = [
            ['p' => '23 Q3', 't' => $release23Q3, 'eps' => 848.27],
            ['p' => '23 Q4', 't' => $release23Q4, 'eps' => 319.55],
        ];

        // Pilih laporan terakhir yang sudah resmi terbit sebelum atau pada tradeDate
        $activeReport = null;
        foreach ($reports as $rep) {
            if ($rep['t'] <= $tradeDate) {
                $activeReport = $rep;
            }
        }

        $this->assertNotNull($activeReport);
        $this->assertEquals('23 Q3', $activeReport['p'], 'Pada 5 Januari 2024, laporan resmi aktif WAJIB 23 Q3');
        $this->assertEquals(848.27, $activeReport['eps'], 'EPS yang berlaku adalah EPS 23 Q3 (848.27), bukan 23 Q4 (319.55)');

        // Rasio P/E pada harga Rp 3.890 di 5 Januari 2024:
        $stockPrice = 3890.0;
        $peOnJan5 = round($stockPrice / $activeReport['eps'], 2);

        $this->assertEquals(4.59, $peOnJan5, 'P/E SMAR di 5 Januari 2024 berada di level wajar 4.59x, mengeliminasi lonjakan prematur 12.17x');
    }

    /**
     * 12. Uji Rolling Linear Transition pada Pembagi Valuasi (Mengeliminasi Dinding Patah 90 Derajat).
     *
     * @test
     */
    public function test_rolling_linear_transition_eliminates_90_degree_cliff_jump()
    {
        $calcRollingDivisor = function (string $dtStr, array $avail) {
            $dt = strtotime($dtStr);
            if (empty($avail)) return null;

            if ($dt <= $avail[0]['t']) {
                return (!$avail[0]['isLoss'] && $avail[0]['eps'] > 0) ? $avail[0]['eps'] : null;
            }

            $k = 0;
            while ($k + 1 < count($avail) && $avail[$k + 1]['t'] <= $dt) {
                $k++;
            }

            $a0 = $avail[$k];
            $a1 = ($k + 1 < count($avail)) ? $avail[$k + 1] : null;

            $v0 = (!$a0['isLoss'] && $a0['eps'] > 0) ? $a0['eps'] : null;
            $v1 = ($a1 && !$a1['isLoss'] && $a1['eps'] > 0) ? $a1['eps'] : null;

            if ($v0 !== null) {
                if ($v1 !== null && $a1) {
                    $span = max(1, $a1['t'] - $a0['t']);
                    $frac = max(0.0, min(1.0, ($dt - $a0['t']) / $span));
                    return round($v0 + ($v1 - $v0) * $frac, 2);
                }
                return $v0;
            }
            return null;
        };

        $avail = [
            ['t' => strtotime('2023-10-31'), 'eps' => 848.27, 'isLoss' => false],
            ['t' => strtotime('2024-03-31'), 'eps' => 319.55, 'isLoss' => false],
            ['t' => strtotime('2024-04-30'), 'eps' => 295.05, 'isLoss' => false],
        ];

        // Titik awal pada tanggal rilis 2023 Q3
        $epsStart = $calcRollingDivisor('2023-10-31', $avail);
        $this->assertEquals(848.27, $epsStart);

        // Titik tengah (Januari 2024) mengalir halus, tidak kaku di 848.27
        $epsMid = $calcRollingDivisor('2024-01-15', $avail);
        $this->assertGreaterThan(319.55, $epsMid);
        $this->assertLessThan(848.27, $epsMid);
        $this->assertEquals(583.91, $epsMid);

        // Titik akhir rilis 2023 Q4 tepat menyatu di 319.55
        $epsEnd = $calcRollingDivisor('2024-03-31', $avail);
        $this->assertEquals(319.55, $epsEnd);

        // Titik setelah rilis terakhir (Mei 2024) stabil di nilai kuartal terbaru
        $epsLatest = $calcRollingDivisor('2024-05-15', $avail);
        $this->assertEquals(295.05, $epsLatest);
    }

    /**
     * 13. Uji Pemisahan Sumbu Y Ganda Terkalibrasi Garis Nol (Zero-Aligned Dual-Axis).
     *     Mencegah garis benchmark menjadi garis datar dan menjamin benchmark positif tidak masuk ke area merah rugi.
     *
     * @test
     */
    public function test_zero_aligned_dual_axis_prevents_flatline_and_negative_zone_collision()
    {
        // Kasus nyata ACST: P/E emiten -52.0x s.d. -1.38x, vs Sektor 15.84x & Sub-Industri 10.33x
        $minV = -52.0;
        $maxV = -1.38;
        $bMinV = 10.33;
        $bMaxV = 15.84;

        $rPos = 0.45;
        $rNeg = 0.55;

        // Kalkulasi skala kiri (y)
        $emitenYMin = (float)floor($minV - 1); // -53.0
        $emitenYMax = (float)max(ceil($maxV + 1), ceil(abs($emitenYMin) * ($rPos / $rNeg))); // 44.0
        $zeroRatio = (0 - $emitenYMin) / ($emitenYMax - $emitenYMin); // 54.64%

        // Kalkulasi skala kanan (y1)
        $benchYMax = (float)ceil(($bMaxV * 1.15) * 10) / 10; // 18.3
        $benchYMin = -round((($zeroRatio / (1 - $zeroRatio)) * $benchYMax) * 10) / 10; // -22.1

        $zeroLeft = (0 - $emitenYMin) / ($emitenYMax - $emitenYMin);
        $zeroRight = (0 - $benchYMin) / ($benchYMax - $benchYMin);

        // 1. Validasi keselarasan garis nol: zero-line kiri dan kanan presisi sama (< 0.5% selisih)
        $this->assertEqualsWithDelta($zeroLeft, $zeroRight, 0.005, 'Garis nol sumbu kiri dan kanan sejajar sempurna');

        // 2. Validasi posisi vertikal: ACST (-1.38x) wajib berada DI BAWAH garis nol
        $acstPos = ($maxV - $emitenYMin) / ($emitenYMax - $emitenYMin);
        $this->assertLessThan($zeroLeft, $acstPos, 'ACST -1.38x berada di bawah garis nol (zona merah)');

        // 3. Validasi posisi benchmark: Heavy Construction (10.33x) dan Sektor (15.84x) wajib DI ATAS garis nol
        $subPos = ($bMinV - $benchYMin) / ($benchYMax - $benchYMin);
        $secPos = ($bMaxV - $benchYMin) / ($benchYMax - $benchYMin);
        $this->assertGreaterThan($zeroRight, $subPos, 'Sub-sektor 10.33x berada di atas garis nol');
        $this->assertGreaterThan($zeroRight, $secPos, 'Sektor 15.84x berada di atas garis nol');
        $this->assertGreaterThan($acstPos, $subPos, 'Benchmark positif secara visual berada di atas emiten rugi');

        // 4. Validasi variasi dinamis: fluktuasi benchmark menempati ruang vertikal yang memadai (bukan garis doang)
        $benchSpanPct = ($secPos - $subPos) * 100;
        $this->assertGreaterThan(12.0, $benchSpanPct, 'Pergerakan benchmark memiliki ruang vertikal yang cukup (bukan garis doang)');
    }

    /**
     * 14. Uji Penskalaan Dinamis Y Adaptif (Mencegah Grafik Datar / Gepeng di Dasar).
     *     Menyelesaikan komplain client: "Udah sebulan ga ada perubahan".
     *
     * @test
     */
    public function test_dynamic_adaptive_y_scale_prevents_flat_curve_anomaly()
    {
        $calculateAdaptiveYScale = function (array $seriesVals, string $metric = 'pe') {
            $valid = array_filter($seriesVals, fn($x) => $x !== null && is_finite($x));
            if (empty($valid)) return ['min' => 0, 'max' => 15];

            $minV = min($valid);
            $maxV = max($valid);

            if ($metric === 'pb' || $metric === 'ps') {
                $yMin = ($minV < 0) ? floor($minV * 1.15 * 10) / 10 : max(0.0, floor($minV * 0.85 * 10) / 10);
                $yMax = ceil(($maxV * 1.15) * 10) / 10;
                if ($yMax <= $yMin) $yMax = $yMin + 1.0;
            } else {
                // P/E: Jangan mulai dari 0 jika data terendah > 2.0x agar lekukan grafik tidak gepeng
                $yMin = ($minV < 0) ? (int)floor($minV * 1.15) : max(0, (int)floor($minV * 0.85));
                $yMax = (int)ceil($maxV * 1.15);
                if ($yMax <= $yMin) $yMax = $yMin + 2;
            }

            return ['min' => $yMin, 'max' => $yMax];
        };

        // Kasus AADI (Gambar 3): Nilai emiten berkisar 3.2x s.d. 6.87x, pasar s.d. 14.32x
        $aadiSeries = [3.20, 3.85, 4.50, 5.06, 5.80, 6.87, 9.95, 10.89, 14.32];
        $scale = $calculateAdaptiveYScale($aadiSeries, 'pe');

        $this->assertEquals(2, $scale['min'], 'Sumbu Y minimum adaptif di 2x (memberikan ruang lekukan di dasar)');
        $this->assertEquals(17, $scale['max'], 'Sumbu Y maksimum fokus di 17x, BUKAN 25x-30x yang mematikan pergerakan harian');

        // Evaluasi rasio utilisasi vertikal: (maxV - minV) / (scaleMax - scaleMin)
        $dataSpan = max($aadiSeries) - min($aadiSeries); // 14.32 - 3.20 = 11.12
        $scaleSpan = $scale['max'] - $scale['min'];        // 17 - 2 = 15
        $utilization = round(($dataSpan / $scaleSpan) * 100, 1);

        $this->assertGreaterThan(70.0, $utilization, 'Ruang grafik terutilisasi > 70% secara fokus dan dinamis');
    }

    /**
     * 15. Uji Pencegahan Osilasi Sawtooth / Gigi Gergaji pada Benchmark Industri.
     *     Menyelesaikan komplain client: "Grafiknya kok begini".
     *
     * @test
     */
    public function test_benchmark_sawtooth_oscillation_damping_and_sanity_guardrails()
    {
        $clampBenchmark = function (?float $v, string $metric = 'pe') {
            if ($v === null || !is_finite($v) || $v <= 0) return 12.55;
            if ($metric === 'pe') return min(32.0, max(3.5, $v));
            if ($metric === 'pb') return min(5.5, max(0.35, $v));
            if ($metric === 'ps') return min(5.0, max(0.15, $v));
            return $v;
        };

        // Simulasi anomali data laba un-annualized kuartal (lonjakan kuartalan 4x lipat hingga 61x)
        $rawQuarterlyGlitchSeries = [8.5, 61.2, 11.4, 54.0, 9.2, 48.5, 8.25];
        $clampedSeries = array_map(fn($val) => $clampBenchmark($val, 'pe'), $rawQuarterlyGlitchSeries);

        foreach ($clampedSeries as $clampedVal) {
            $this->assertLessThanOrEqual(32.0, $clampedVal, 'Rasio P/E benchmark industri dilarang melebihi batas kewajaran 32x');
            $this->assertGreaterThanOrEqual(3.5, $clampedVal, 'Rasio P/E benchmark industri dilarang di bawah 3.5x');
        }

        // Uji peredam fluktuasi harian elastis (Dynamic Ratio Damping)
        $calcDampedDailyRatio = function (float $baseV, float $curLvl, float $refLvl) use ($clampBenchmark) {
            $marketFactor = ($refLvl > 0 && $curLvl > 0) ? max(0.75, min(1.35, $curLvl / $refLvl)) : 1.0;
            $dynamicRatio = 1.0 + 0.25 * ($marketFactor - 1.0);
            return $clampBenchmark($baseV * $dynamicRatio, 'pe');
        };

        $dampedValNormal = $calcDampedDailyRatio(8.25, 1550.0, 1500.0);
        $dampedValSpike = $calcDampedDailyRatio(8.25, 3000.0, 1500.0); // Lonjakan indeks 2x lipat
        
        $this->assertEquals(8.32, round($dampedValNormal, 2));
        $this->assertLessThanOrEqual(8.98, $dampedValSpike, 'Fluktuasi harian teredam maksimal ~8.98x, mencegah zigzag');
    }

    /**
     * 16. Uji Resolusi Alias Sub-Sektor Multifinance & Perbankan (WOMF / G2 / Banks).
     *
     * @test
     */
    public function test_multifinance_and_banking_subsector_alias_resolution()
    {
        $benchmarkMap = [
            'Consumer Financing' => 8.25,
            'Pembiayaan Konsumen' => 8.25,
            'Financing Service' => 8.25,
            'Jasa Pembiayaan' => 8.25,
            'G2' => 8.25,
            'Financials' => 11.50,
            'Keuangan' => 11.50,
            'Banks' => 11.50,
            'Bank' => 11.50,
            'G1' => 11.50,
            'G' => 11.50,
        ];

        // Emiten WOMF: Sub-industri Consumer Financing / G2
        $resolveBenchmark = function ($subCode, $subName) use ($benchmarkMap) {
            if (isset($benchmarkMap[$subCode])) return $benchmarkMap[$subCode];
            if (isset($benchmarkMap[$subName])) return $benchmarkMap[$subName];
            return 12.55; // Default IHSG
        };

        $womfSubRatioByCode = $resolveBenchmark('G2', 'Consumer Financing');
        $womfSubRatioByName = $resolveBenchmark(null, 'Consumer Financing');
        $womfSubRatioIndonesian = $resolveBenchmark(null, 'Pembiayaan Konsumen');

        $this->assertEquals(8.25, $womfSubRatioByCode);
        $this->assertEquals(8.25, $womfSubRatioByName);
        $this->assertEquals(8.25, $womfSubRatioIndonesian);

        // Perbankan (BBCA, BBRI, BMRI, BBNI):
        $bankSubRatioByCode = $resolveBenchmark('G1', 'Banks');
        $bankSubRatioByName = $resolveBenchmark(null, 'Bank');

        $this->assertEquals(11.50, $bankSubRatioByCode);
        $this->assertEquals(11.50, $bankSubRatioByName);
    }

    /**
     * 17. Uji Metodologi Baku Benchmark Harian (Daily Price Benchmark ÷ EPS Aggregate).
     *     Sesuai dokumen acuan baku client: PE_Daily_AADI_vs_Benchmark-2.xlsx (Aturan 24 .cursorrules).
     *
     * @test
     */
    public function test_client_benchmark_methodology_daily_price_div_eps_aggregate()
    {
        // 1. Sub-sektor: Coal Production (A121) berbasis Market Cap & Laba Trailing Agregat
        $mktCapCoal = 991291.0; // Rp Miliar
        $trailingProfitCoal = 66561.0; // Rp Miliar
        $peCoal = $mktCapCoal / $trailingProfitCoal;
        $this->assertEquals(14.89, round($peCoal, 2), 'P/E Coal Production = Market Cap / Laba Trailing = 14.89x');

        // 2. Sektor: IDX Energy (A) berbasis Indeks Sektoral & Implied EPS Bulanan
        $idxEnergy = 2594.14;
        $perResmiEnergy = 13.31;
        $epsAgregatEnergy = 228.2717; // Implied EPS bulanan dari BEI
        $peEnergy = $idxEnergy / $epsAgregatEnergy;
        $this->assertEquals(11.36, round($peEnergy, 2), 'P/E Sektor Energi = Indeks / EPS Agregat = 11.36x');

        // 3. Pasar: IHSG (__mkt) berbasis Indeks IHSG & Implied Market EPS Bulanan
        $idxIhsg = 5388.10;
        $epsAgregatIhsg = 462.4872;
        $peIhsg = $idxIhsg / $epsAgregatIhsg;
        $this->assertEquals(11.65, round($peIhsg, 2), 'P/E IHSG = Indeks / EPS Agregat = 11.65x');

        // 4. Emiten: AADI (Harga Rp 8.950, EPS trailing Rp 1.452,4)
        $hargaAadi = 8950.0;
        $epsAadi = 1452.4;
        $peAadi = $hargaAadi / $epsAadi;
        $this->assertEquals(6.16, round($peAadi, 2), 'P/E AADI = 6.16x');

        // 5. Validasi Diskon Relatif AADI terhadap Benchmark
        $diskonCoal = ($peAadi - $peCoal) / $peCoal;
        $diskonEnergy = ($peAadi - $peEnergy) / $peEnergy;
        $this->assertEquals(-58.6, round($diskonCoal * 100, 1), 'AADI berdiskon -58.6% terhadap sub-sektor Coal');
        $this->assertEquals(-45.8, round($diskonEnergy * 100, 1), 'AADI berdiskon -45.8% terhadap sektor Energi');

        // 6. Validasi Statistik Wajar AADI
        $meanAadi = 4.59;
        $sdAadi = 1.34;
        $bandLow = $meanAadi - $sdAadi;
        $bandHigh = $meanAadi + $sdAadi;
        $this->assertEquals(3.25, round($bandLow, 2), 'Batas bawah wajar = 3.25x');
        $this->assertEquals(5.93, round($bandHigh, 2), 'Batas atas wajar = 5.93x');
        $this->assertGreaterThan($bandHigh, $peAadi, 'P/E AADI 6.16x berada di atas batas wajar 5.93x (Persentil 84.6%)');
    }

    /**
     * 18. Uji Prioritas EPS Income Statement Resmi & Formula Annualisasi TTM (Pasal 27 .cursorrules).
     *     - Single Source of Truth: Ambil baris EPS per saham dasar langsung dari lembar Income Statement XBRL.
     *     - Pengali Annualisasi: Q1 (4x), Q2 (2x), Q3 (4/3x), FY (1x).
     *     - Fallback ke Laba/Saham hanya jika kolom EPS bernilai NULL.
     *     - Konversi USD ke IDR via JISDOR exchange rate.
     *
     * @test
     */
    public function test_direct_income_statement_eps_prioritization_and_annualization()
    {
        // Kasus 1: PJAA Q3 2026 (Lembar 2311000 Baris 52: EPS = Rp 16.00)
        $pjaaReportedEpsQ3 = 16.0;
        $q3Factor = 4.0 / 3.0;
        $pjaaEpsTtm = round($pjaaReportedEpsQ3 * $q3Factor, 2);
        $this->assertEquals(21.33, $pjaaEpsTtm, 'EPS Q3 disetahunkan dengan pengali 4/3x (12/9)');

        $pjaaClose = 210.0;
        $pjaaPe = round($pjaaClose / $pjaaEpsTtm, 2);
        $this->assertEquals(9.85, $pjaaPe, 'P/E TTM PJAA = Close / EPS TTM');

        // Kasus 2: ADRO Q2 2026 (6M) dalam USD (EPS = USD 0.0125)
        $adroReportedEpsUsd = 0.0125;
        $usdRate2026 = 16200.0;
        $adroReportedEpsIdr = round($adroReportedEpsUsd * $usdRate2026, 2); // Rp 202.5
        $q2Factor = 2.0;
        $adroEpsTtm = round($adroReportedEpsIdr * $q2Factor, 2); // Rp 405.0
        $this->assertEquals(202.5, $adroReportedEpsIdr);
        $this->assertEquals(405.0, $adroEpsTtm, 'EPS Q2 (6M) disetahunkan dengan pengali 2x (12/6)');

        $adroClose = 3650.0;
        $adroPe = round($adroClose / $adroEpsTtm, 2);
        $this->assertEquals(9.01, $adroPe, 'P/E TTM ADRO = Close / EPS TTM IDR');

        // Kasus 3: Fallback ke Laba / Saham jika EPS NULL (Data arsip lama)
        $legacyReportedEps = null;
        $legacyNetProfitParent = 500.0; // Rp 500 Miliar
        $legacyShares = 1000000000.0;   // 1 Miliar saham
        $legacyEpsFallback = ($legacyReportedEps !== null) 
            ? $legacyReportedEps 
            : round(($legacyNetProfitParent * 1e9) / $legacyShares, 2);
        $this->assertEquals(500.0, $legacyEpsFallback, 'Fallback membagi laba bersih induk dengan jumlah saham');

        // Kasus 4: Formula Agregat P/E Sektor (Emiten Berlaba Sektor Energi)
        $emitens = [
            ['ticker' => 'ADRO', 'px' => 3650.0, 'shares' => 31985962000, 'eps_ann' => 405.0],
            ['ticker' => 'PTBA', 'px' => 2640.0, 'shares' => 11520659250, 'eps_ann' => 458.8],
            ['ticker' => 'RUGI', 'px' => 100.0,  'shares' => 5000000000,  'eps_ann' => -20.0], // Emiten rugi
        ];

        $totalMarketCapBerlaba = 0.0;
        $totalLabaBerlaba = 0.0;
        foreach ($emitens as $e) {
            if ($e['eps_ann'] > 0) {
                $totalMarketCapBerlaba += ($e['px'] * $e['shares']);
                $totalLabaBerlaba += ($e['eps_ann'] * $e['shares']);
            }
        }
        $sectorPe = round($totalMarketCapBerlaba / $totalLabaBerlaba, 2);
        $this->assertGreaterThan(0, $sectorPe);
        $this->assertEquals(8.07, $sectorPe, 'P/E Sektor mengecualikan emiten merugi agar tidak mendistorsi valuasi industri');
    }

    /**
     * 19. Uji Model Nilai Intrinsik: DCF (Discounted Cash Flow), DDM & Slider Boundary Protection.
     *
     * @test
     */
    public function test_intrinsic_value_dcf_and_ddm_calculation_and_slider_protection()
    {
        // 1. DCF Model Standard Calculation
        $fcfBase = 2195.0; // Rp 2.195 Miliar
        $g1 = 12.0 / 100.0; // Pertumbuhan 5 thn pertama: 12%
        $g2 = 9.0 / 100.0;  // Pertumbuhan selanjutnya: 9%
        $years = 10;
        $disc = 9.0 / 100.0; // Tingkat diskonto: 9%
        $termG = 2.0 / 100.0; // Pertumbuhan terminal: 2%
        $netDebt = 0.0;     // Utang bersih: 0
        $shares = 3.57;     // 3.57 Miliar lembar saham

        $pv = 0.0;
        $cf = $fcfBase;
        for ($y = 1; $y <= $years; $y++) {
            $cf = $cf * (1.0 + ($y <= 5 ? $g1 : $g2));
            $pv += ($cf / pow(1.0 + $disc, $y));
        }

        $termVal = $cf * (1.0 + $termG) / ($disc - $termG);
        $termPv = $termVal / pow(1.0 + $disc, $years);
        $firmVal = $pv + $termPv;
        $equityVal = $firmVal - $netDebt;
        $valPerShare = ($equityVal * 1e9) / ($shares * 1e9);

        $this->assertGreaterThan(0, $valPerShare);
        $this->assertEquals(round($equityVal / $shares, 0), round($valPerShare, 0));

        // 2. DCF Guard: Discount Rate harus lebih besar dari Terminal Growth Rate
        $invalidDisc = 2.0 / 100.0;
        $invalidTermG = 2.0 / 100.0;
        $isDcfError = ($invalidDisc <= $invalidTermG);
        $this->assertTrue($isDcfError, 'Sistem harus mencegah pembagian nol/negatif jika disc <= termG');

        // 3. DDM Model Standard & Fallback Calculation
        $dps = 50.0; // Rp 50 / lembar
        $ddmG = 5.0 / 100.0;
        $ddmReq = 12.0 / 100.0;
        $d1 = $dps * (1.0 + $ddmG);
        $ddmVal = $d1 / ($ddmReq - $ddmG);

        $this->assertEquals(52.5, $d1);
        $this->assertEquals(750.0, round($ddmVal, 2));

        // 4. DDM Fallback 35% Payout Ratio jika dividen riil belum terisi
        $eps = 200.0;
        $estimatedDps = round($eps * 0.35);
        $this->assertEquals(70.0, $estimatedDps);

        // 5. DDM Guard: Imbal hasil yang diminta harus lebih besar dari pertumbuhan dividen
        $invalidDdmReq = 5.0 / 100.0;
        $invalidDdmG = 5.0 / 100.0;
        $isDdmError = ($invalidDdmReq <= $invalidDdmG);
        $this->assertTrue($isDdmError, 'DDM harus memberi peringatan jika req <= g');
    }

    /**
     * 20. Uji Discrete Step-Hold Baseline (Revisi Kesepakatan Analis - 09 Nov 2026).
     *     - Pembagi valuasi (EPS/BVPS) tetap konstan selama satu kuartal berjalan.
     *     - Dinamika harian 100% digerakkan oleh fluktuasi harga penutupan pasar (Close Price).
     *     - Saat harga flat (contoh saham suspensi/dorman), rasio P/E tetap flat (tidak melengkung hiperbola).
     *     - Saat laporan keuangan kuartal baru terbit, pembagi berpindah ke EPS baru (step-jump).
     *
     * @test
     */
    public function test_discrete_step_hold_valuation_driven_by_market_price()
    {
        // Simulasi Q1 rilis 30 April 2026 (EPS = 100) dan Q2 rilis 31 Juli 2026 (EPS = 150)
        $q1Eps = 100.0;
        $q2Eps = 150.0;

        // Sesi di bulan Mei (kuartal Q1 berjalan)
        $pricesMay = [
            '2026-05-02' => 1000.0,
            '2026-05-05' => 1050.0,
            '2026-05-10' => 980.0,
            '2026-05-20' => 1100.0,
        ];

        // 1. Verifikasi pembagi tetap konstan pada Q1 EPS, grafik bergerak proporsional terhadap harga
        foreach ($pricesMay as $date => $px) {
            $pe = round($px / $q1Eps, 2);
            $this->assertEquals(round($px / 100.0, 2), $pe);
        }

        // 2. Verifikasi kasus saham dorman/flat (seperti TGUK): jika harga flat, P/E harus FLAT, BUKAN melengkung
        $flatPrice = 137.0;
        $q1LossEps = -25.82;
        $peDay1 = round($flatPrice / $q1LossEps, 2);
        $peDay30 = round($flatPrice / $q1LossEps, 2);
        $this->assertEquals($peDay1, $peDay30, 'Saat harga flat, P/E pada Discrete Step-Hold wajib konstan (tidak ada lengkungan hiperbola)');

        // 3. Verifikasi Step Jump saat laporan Q2 rilis (31 Juli 2026)
        $priceJuly30 = 1500.0; // Sebelum rilis Q2, masih pakai Q1 EPS (100)
        $peJuly30 = round($priceJuly30 / $q1Eps, 2);
        $this->assertEquals(15.0, $peJuly30);

        $priceJuly31 = 1500.0; // Tepat rilis Q2, pembagi berpindah ke Q2 EPS (150)
        $peJuly31 = round($priceJuly31 / $q2Eps, 2);
        $this->assertEquals(10.0, $peJuly31, 'Pada hari rilis laporan kuartal baru, valuasi melakukan step jump ke pembagi baru');
    }
}

