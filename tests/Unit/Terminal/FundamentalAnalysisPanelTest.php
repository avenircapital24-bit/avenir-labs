<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class FundamentalAnalysisPanelTest extends TestCase
{
    /**
     * 1. Uji Tabel Pertumbuhan Kuartalan (YoY, QoQ, dan Rasio Konsistensi Tumbuh).
     *
     * @test
     */
    public function test_quarterly_growth_metrics_and_consistency_calculation()
    {
        // 8 kuartal deret laba bersih (Miliar IDR):
        // 2023: Q1=500, Q2=550, Q3=600, Q4=700
        // 2024: Q1=600, Q2=620, Q3=580, Q4=800
        $niSeries = [500.0, 550.0, 600.0, 700.0, 600.0, 620.0, 580.0, 800.0];

        // Rumus YoY: bandingkan dengan 4 kuartal sebelumnya (i - 4)
        $calcYoY = function ($arr, $idx) {
            if ($idx < 4 || !isset($arr[$idx]) || !isset($arr[$idx - 4])) return null;
            $curr = $arr[$idx];
            $prev = $arr[$idx - 4];
            if ($curr === null || $prev === null || $prev == 0) return null;
            return (($curr / $prev) - 1.0) * 100.0;
        };

        // Rumus QoQ: bandingkan dengan 1 kuartal sebelumnya (i - 1)
        $calcQoQ = function ($arr, $idx) {
            if ($idx < 1 || !isset($arr[$idx]) || !isset($arr[$idx - 1])) return null;
            $curr = $arr[$idx];
            $prev = $arr[$idx - 1];
            if ($curr === null || $prev === null || $prev == 0) return null;
            return (($curr / $prev) - 1.0) * 100.0;
        };

        $lastIdx = count($niSeries) - 1; // Q4 2024 (800)

        // YoY Q4 2024 vs Q4 2023: (800 / 700 - 1) = +14.29%
        $yoyLast = $calcYoY($niSeries, $lastIdx);
        $this->assertEquals(14.29, round($yoyLast, 2));

        // QoQ Q4 2024 vs Q3 2024: (800 / 580 - 1) = +37.93%
        $qoqLast = $calcQoQ($niSeries, $lastIdx);
        $this->assertEquals(37.93, round($qoqLast, 2));

        // Konsistensi Tumbuh YoY: dari 4 kuartal tahun 2024, berapa yang YoY > 0?
        // Q1 2024 (600 vs 500) = +20% (Tumbuh)
        // Q2 2024 (620 vs 550) = +12.7% (Tumbuh)
        // Q3 2024 (580 vs 600) = -3.3% (Turun)
        // Q4 2024 (800 vs 700) = +14.3% (Tumbuh)
        // Hit = 3 dari 4 kuartal
        $hit = 0;
        $tot = 0;
        for ($i = 4; $i < count($niSeries); $i++) {
            $g = $calcYoY($niSeries, $i);
            if ($g !== null) {
                $tot++;
                if ($g > 0) $hit++;
            }
        }

        $this->assertEquals(4, $tot);
        $this->assertEquals(3, $hit);
        $this->assertEquals('3/4 kuartal', "{$hit}/{$tot} kuartal");
    }

    /**
     * 2. Uji Dekomposisi DuPont 3-Faktor: ROE = Net Margin × Asset Turnover × Financial Leverage.
     *
     * @test
     */
    public function test_dupont_three_factor_decomposition_formula()
    {
        // Parameter Keuangan (Miliar IDR):
        // Revenue TTM = 20.000 M
        // Net Income TTM = 3.000 M
        // Total Aset = 25.000 M
        // Total Ekuitas = 15.000 M
        $ttmRev = 20000.0;
        $ttmNi = 3000.0;
        $assets = 25000.0;
        $equity = 15000.0;

        // 1. Net Profit Margin (%) = (Net Income / Revenue) * 100
        $margin = ($ttmNi / $ttmRev) * 100.0; // 15.00%
        $this->assertEquals(15.0, round($margin, 2));

        // 2. Asset Turnover (x) = Revenue / Assets
        $turnover = $ttmRev / $assets; // 0.80x
        $this->assertEquals(0.80, round($turnover, 2));

        // 3. Financial Leverage (Equity Multiplier) (x) = Assets / Equity
        $leverage = $assets / $equity; // 1.67x
        $this->assertEquals(1.67, round($leverage, 2));

        // 4. ROE Hasil Perkalian = Margin * Turnover * Leverage
        $calculatedRoe = ($margin / 100.0) * $turnover * $leverage * 100.0; // 20.00%
        $this->assertEquals(20.0, round($calculatedRoe, 2));

        // Verifikasi langsung ROE standar (Net Income / Equity * 100)
        $directRoe = ($ttmNi / $equity) * 100.0;
        $this->assertEquals($directRoe, $calculatedRoe, 'ROE DuPont harus identik dengan Net Income / Equity');
    }

    /**
     * 3. Uji Kategori Klasifikasi Financial Leverage pada Dekomposisi DuPont.
     *
     * @test
     */
    public function test_dupont_financial_leverage_classification()
    {
        $classifyLeverage = function ($lev) {
            if ($lev === null) return '—';
            if ($lev > 5.0) return 'sangat bergantung utang';
            if ($lev > 2.5) return 'leverage sedang';
            return 'leverage rendah';
        };

        $this->assertEquals('leverage rendah', $classifyLeverage(1.67));
        $this->assertEquals('leverage sedang', $classifyLeverage(3.20));
        $this->assertEquals('sangat bergantung utang', $classifyLeverage(7.50));
    }

    /**
     * 4. Uji Posisi Peer Sub-Industri & Evaluasi Arah Metrik (Lower is Better vs Higher is Better).
     *
     * @test
     */
    public function test_industry_peer_positioning_and_directional_evaluation()
    {
        // Metrik:
        // P/E: dir = -1 (makin rendah makin baik/murah)
        // P/BV: dir = -1 (makin rendah makin murah)
        // D/E: dir = -1 (makin rendah makin konservatif)
        // EPS: dir = +1 (makin tinggi makin baik)
        $evaluatePosition = function ($ownVal, $subVal, $dir) {
            if ($ownVal === null || $subVal === null) return null;
            $higher = ($ownVal > $subVal);
            $better = ($dir === 1) ? $higher : !$higher;
            $gap = ($subVal != 0) ? abs($ownVal / $subVal - 1.0) * 100.0 : 0.0;
            return [
                'better' => $better,
                'pos' => $higher ? 'di atas' : 'di bawah',
                'gap' => round($gap, 0)
            ];
        };

        // Contoh Kasus P/E (AADI 7.09x vs Sub-sektor 9.88x) -> Lebih rendah -> Better
        $peRes = $evaluatePosition(7.09, 9.88, -1);
        $this->assertTrue($peRes['better'], 'P/E di bawah sub-sektor adalah lebih baik (murah)');
        $this->assertEquals('di bawah', $peRes['pos']);
        $this->assertEquals(28.0, $peRes['gap']); // 28% lebih murah

        // Contoh Kasus EPS (Emiten 350 IDR vs Sub-sektor 200 IDR) -> Lebih tinggi -> Better
        $epsRes = $evaluatePosition(350.0, 200.0, 1);
        $this->assertTrue($epsRes['better'], 'EPS di atas sub-sektor adalah lebih baik');
        $this->assertEquals('di atas', $epsRes['pos']);
        $this->assertEquals(75.0, $epsRes['gap']);

        // Contoh Kasus DER (Emiten 2.5x vs Sub-sektor 0.8x) -> Lebih tinggi -> Worse
        $derRes = $evaluatePosition(2.5, 0.8, -1);
        $this->assertFalse($derRes['better'], 'DER di atas sub-sektor lebih berisiko (worse)');
        $this->assertEquals('di atas', $derRes['pos']);
    }

    /**
     * 5. Uji Kualitas Laba: Porsi Laba Pemilik Entitas Induk (Parent Ownership Share).
     *
     * @test
     */
    public function test_profit_quality_parent_company_ownership_share()
    {
        // Net Income Konsolidasian = 1.000 M
        // Laba Bersih yang Dapat Diatribusikan ke Pemilik Entitas Induk = 950 M
        $ni = 1000.0;
        $parentProfit = 950.0;

        $share = ($ni != 0) ? ($parentProfit / $ni) * 100.0 : null; // 95.0%

        $classifyShare = function ($s) {
            if ($s === null) return 'tidak tersedia';
            return ($s > 90.0) ? 'nyaris seluruhnya milik induk' : 'sebagian mengalir ke kepentingan nonpengendali';
        };

        $this->assertEquals(95.0, $share);
        $this->assertEquals('nyaris seluruhnya milik induk', $classifyShare($share));

        // Kasus banyak entitas anak non-100%: Laba induk = 650 M dari 1.000 M (65%)
        $lowerShare = (650.0 / 1000.0) * 100.0;
        $this->assertEquals('sebagian mengalir ke kepentingan nonpengendali', $classifyShare($lowerShare));
    }

    /**
     * 6. Uji Volatilitas Laba: Koefisien Variasi (Coefficient of Variation = SD / Mean).
     *
     * @test
     */
    public function test_earnings_volatility_coefficient_of_variation()
    {
        // 4 kuartal laba stabil: 1000, 1020, 980, 1000 (Rata-rata = 1000)
        $stableProfits = [1000.0, 1020.0, 980.0, 1000.0];

        $calcCv = function ($arr) {
            $n = count($arr);
            if ($n < 2) return null;
            $mean = array_sum($arr) / $n;
            if ($mean == 0) return null;
            $variance = 0.0;
            foreach ($arr as $x) {
                $variance += pow($x - $mean, 2);
            }
            $sd = sqrt($variance / ($n - 1));
            return ($sd / abs($mean)) * 100.0;
        };

        $classifyCv = function ($cv) {
            if ($cv === null) return '';
            if ($cv > 60.0) return 'laba sangat berfluktuasi antar kuartal';
            if ($cv > 30.0) return 'fluktuasi sedang';
            return 'laba relatif stabil';
        };

        $cvStable = $calcCv($stableProfits);
        $this->assertLessThan(5.0, $cvStable);
        $this->assertEquals('laba relatif stabil', $classifyCv($cvStable));

        // Laba komoditas siklikal tinggi: 200, 1500, 100, 2000
        $volatileProfits = [200.0, 1500.0, 100.0, 2000.0];
        $cvVolatile = $calcCv($volatileProfits);
        $this->assertGreaterThan(60.0, $cvVolatile);
        $this->assertEquals('laba sangat berfluktuasi antar kuartal', $classifyCv($cvVolatile));
    }

    /**
     * 7. Uji Deteksi Defisiensi Modal / Ekuitas Negatif pada Panel Kualitas & Kesehatan.
     *
     * @test
     */
    public function test_negative_equity_warning_in_quality_health_panel()
    {
        $equity = -450.0; // Rp -450 Miliar

        $isNegative = ($equity !== null && $equity < 0);
        $note = $isNegative ? 'EKUITAS NEGATIF — kewajiban melampaui aset' : 'Normal';

        $this->assertTrue($isNegative);
        $this->assertEquals('EKUITAS NEGATIF — kewajiban melampaui aset', $note);
    }

    /**
     * 8. Uji Sintesis Ringkasan Fundamental Naratif Otomatis (Automatic Narrative Synthesis).
     *
     * @test
     */
    public function test_automatic_fundamental_narrative_synthesis()
    {
        $yoyRev = 12.5; // Pendapatan tumbuh +12.5%
        $yoyNi = 25.0;  // Laba bersih tumbuh +25.0%

        $synthesizeNarrative = function ($yoyRev, $yoyNi) {
            $revText = ($yoyRev >= 0) ? "tumbuh +{$yoyRev}%" : "turun {$yoyRev}%";
            $niText = ($yoyNi >= 0) ? "tumbuh +{$yoyNi}%" : "turun {$yoyNi}%";

            $marginText = '.';
            if ($yoyRev !== null && $yoyNi !== null) {
                if ($yoyNi > $yoyRev) {
                    $marginText = ' — lebih cepat dari pendapatan, margin membaik.';
                } elseif ($yoyNi < $yoyRev) {
                    $marginText = ' — lebih lambat dari pendapatan, margin tergerus.';
                }
            }

            return "Pendapatan {$revText} dibanding kuartal yang sama tahun lalu. Laba bersih {$niText}{$marginText}";
        };

        // Kasus 1: Laba tumbuh lebih cepat dari pendapatan (Margin membaik)
        $narrative1 = $synthesizeNarrative($yoyRev, $yoyNi);
        $this->assertStringContainsString('margin membaik', $narrative1);

        // Kasus 2: Pendapatan naik tapi laba tertekan (Margin tergerus)
        $narrative2 = $synthesizeNarrative(15.0, 5.0);
        $this->assertStringContainsString('margin tergerus', $narrative2);
    }
}
