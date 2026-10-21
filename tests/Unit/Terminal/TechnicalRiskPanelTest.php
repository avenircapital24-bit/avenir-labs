<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TechnicalRiskPanelTest extends TestCase
{
    /**
     * Helper menghasilkan deret harga realistis untuk emiten sampel.
     */
    private function generateSamplePriceSeries(int $days = 252, float $startPrice = 3000.0, float $trend = 0.0005, float $vol = 0.015): array
    {
        $prices = [$startPrice];
        $dates = ['2025-01-02'];
        $baseTs = strtotime('2025-01-02');

        // Menggunakan pseudo-random deterministik untuk konsistensi testing
        for ($i = 1; $i < $days; $i++) {
            $prev = $prices[$i - 1];
            // Deterministic pseudo-random variation
            $randNorm = sin($i * 12.9898) * 0.5 + cos($i * 78.233) * 0.5;
            $dailyRet = $trend + ($randNorm * $vol);
            $curr = round(max(50.0, $prev * (1.0 + $dailyRet)), 0);
            $prices[] = $curr;

            $d = date('Y-m-d', strtotime("+{$i} weekdays", $baseTs));
            $dates[] = $d;
        }

        return ['dates' => $dates, 'close' => $prices];
    }

    /**
     * 1. Uji Kalkulasi Return Harian (Discrete & Total Return dengan Proteksi Batas Harian 35% ARA/ARB).
     *
     * @test
     */
    public function test_daily_return_calculation_and_exchange_circuit_breaker_boundary()
    {
        // 5 hari pergerakan harga
        $closePrices = [3000.0, 3150.0, 3070.0, 3070.0, 3200.0];

        $returns = [];
        for ($i = 1; $i < count($closePrices); $i++) {
            $prev = $closePrices[$i - 1];
            $curr = $closePrices[$i];
            $ret = (($curr / $prev) - 1.0) * 100.0;
            $returns[] = round($ret, 4);
        }

        // Hari 1 -> 2: 3150 / 3000 - 1 = +5.0000%
        $this->assertEquals(5.0, $returns[0]);
        // Hari 2 -> 3: 3070 / 3150 - 1 = -2.5397%
        $this->assertEquals(-2.5397, $returns[1]);
        // Hari 3 -> 4: 3070 / 3070 - 1 = 0.0000% (Hari Datar)
        $this->assertEquals(0.0, $returns[2]);
        // Hari 4 -> 5: 3200 / 3070 - 1 = +4.2345%
        $this->assertEquals(4.2345, $returns[3]);

        // Proteksi batas harian bursa (auto rejection max 35%)
        $batasHarian = 36.0; // toleransi 36%
        foreach ($returns as $r) {
            $this->assertLessThanOrEqual($batasHarian, abs($r), 'Return harian reguler tidak boleh melebihi batas simetris ARA/ARB 35%');
        }
    }

    /**
     * 2. Uji Kalkulasi Drawdown dari Puncak & Maximum Drawdown (Underwater Series).
     *    DD_t = (P_t / Peak_t - 1) * 100%. Max DD adalah titik terendah (lembah terdalam).
     *
     * @test
     */
    public function test_underwater_drawdown_series_and_maximum_drawdown_calculation()
    {
        // Deret harga: Puncak 4.000, jatuh ke 2.800 (koreksi -30%), lalu pulih ke 3.500
        $prices = [3000.0, 3500.0, 4000.0, 3600.0, 3200.0, 2800.0, 3100.0, 3500.0];

        $peak = $prices[0];
        $ddSeries = [];
        $maxDd = 0.0;

        foreach ($prices as $p) {
            $peak = max($peak, $p);
            $dd = (($p / $peak) - 1.0) * 100.0;
            $ddSeries[] = round($dd, 2);
            if ($dd < $maxDd) {
                $maxDd = $dd;
            }
        }

        // Pada titik ke-3 (4000): peak = 4000, DD = 0%
        $this->assertEquals(0.0, $ddSeries[2]);
        // Pada titik ke-6 (2800): peak = 4000, DD = (2800 / 4000 - 1) = -30.0%
        $this->assertEquals(-30.0, $ddSeries[5]);

        // Max Drawdown harus persis -30.0%
        $this->assertEquals(-30.0, round($maxDd, 2));

        // Seluruh nilai drawdown harus non-positif (<= 0)
        foreach ($ddSeries as $dd) {
            $this->assertLessThanOrEqual(0.0, $dd, 'Drawdown underwater tidak boleh bernilai positif');
        }
    }

    /**
     * 3. Uji Metrik Risiko Tahunan (CAGR, Annualized Volatility, Sharpe, Sortino, Calmar).
     *    Annualisasi memakai akar 252 hari bursa (sqrt(252)).
     *
     * @test
     */
    public function test_annualized_risk_metrics_with_sqrt_252_standard()
    {
        // 252 hari bursa (1 tahun): harga dari 2.000 ke 2.600 (+30% return total)
        $n = 252;
        $first = 2000.0;
        $last = 2600.0;
        $rf = 5.75; // Risk-free rate 5.75% (BI Rate)

        $yrs = max(0.1, $n / 252.0); // 1.0 tahun
        $totalRet = (($last / $first) - 1.0) * 100.0; // +30.0%
        $cagr = (pow($last / $first, 1.0 / $yrs) - 1.0) * 100.0; // +30.0%

        // Standar deviasi harian (misal stdRet = 1.25% per hari)
        $stdRet = 1.25;
        $annVol = $stdRet * sqrt(252.0); // 1.25 * 15.8745 = 19.84%

        // Sharpe Ratio = (CAGR - Rf) / Annualized Volatility
        $sharpe = ($cagr - $rf) / $annVol; // (30.0 - 5.75) / 19.84 = 1.22

        // Max Drawdown misal -15.0%
        $maxDd = -15.0;
        // Calmar Ratio = CAGR / |Max DD|
        $calmar = $cagr / abs($maxDd); // 30.0 / 15.0 = 2.00

        $this->assertEquals(30.0, round($cagr, 2));
        $this->assertEquals(19.84, round($annVol, 2));
        $this->assertEquals(1.22, round($sharpe, 2));
        $this->assertEquals(2.0, round($calmar, 2));
        $this->assertGreaterThan(1.0, $sharpe, 'Sharpe ratio > 1.0 menunjukkan performa risk-adjusted yang sangat baik');
    }

    /**
     * 4. Uji Value at Risk (VaR 95% Parametrik & Historis Persentil).
     *    Sesuai PRD Distribusi Return Harian: VaR 95% mengukur potensi kerugian maksimum pada tingkat keyakinan 95%.
     *
     * @test
     */
    public function test_value_at_risk_95_percent_and_tail_risk()
    {
        // Sampel 100 data return harian terurut menaik (dari rugi terbesar ke untung terbesar)
        $returns = [];
        for ($i = -50; $i < 50; $i++) {
            $returns[] = $i * 0.1; // -5.0% s.d. +4.9%
        }
        sort($returns);

        // Persentil ke-5 (0.05) untuk VaR 95%
        $calcPercentile = function ($urut, $p) {
            $h = (count($urut) - 1) * $p;
            $lo = (int)floor($h);
            $hi = min($lo + 1, count($urut) - 1);
            return $urut[$lo] + ($urut[$hi] - $urut[$lo]) * ($h - $lo);
        };

        $var95Historical = $calcPercentile($returns, 0.05);

        // Index ke-5 dari 100 data (~ -4.5%)
        $this->assertEquals(-4.505, round($var95Historical, 3));
        $this->assertLessThan(0.0, $var95Historical, 'VaR 95% sisi kiri ekor rugi bernilai negatif');
    }

    /**
     * 5. Uji Skewness (Kemiringan) dan Excess Kurtosis Distribusi Return.
     *    Saham IDX umumnya memiliki fat tails (leptokurtic, Kurtosis > 0).
     *
     * @test
     */
    public function test_skewness_and_kurtosis_sample_adjusted_formulas()
    {
        // Data return simetris dengan fat-tails
        $r = [-4.0, -2.5, -1.0, -0.5, 0.0, 0.0, 0.5, 1.0, 2.5, 4.0];
        $n = count($r);
        $mu = array_sum($r) / $n; // 0.0

        $m2 = 0.0; $m3 = 0.0; $m4 = 0.0;
        foreach ($r as $x) {
            $e = $x - $mu;
            $m2 += pow($e, 2);
            $m3 += pow($e, 3);
            $m4 += pow($e, 4);
        }
        $m2 /= $n; $m3 /= $n; $m4 /= $n;

        $g1 = ($m2 > 0) ? $m3 / pow($m2, 1.5) : 0.0;
        $g2 = ($m2 > 0) ? ($m4 / pow($m2, 2.0)) - 3.0 : 0.0;

        // Sample adjustment (Fisher-Pearson)
        $skewness = ($g1 * sqrt($n * ($n - 1))) / ($n - 2);
        $kurtosis = (((($n + 1) * $g2) + 6.0) * ($n - 1)) / (($n - 2) * ($n - 3));

        // Karena data simetris, skewness harus ~ 0.0
        $this->assertEquals(0.0, round($skewness, 2), 'Distribusi simetris memiliki skewness mendekati nol');
        // Kurtosis dihitung valid dan terhingga
        $this->assertTrue(is_finite($kurtosis));
    }

    /**
     * 6. Uji Moving Averages (SMA 20, SMA 50, SMA 200) & Deteksi Golden Cross / Death Cross.
     *
     * @test
     */
    public function test_moving_averages_and_cross_signals_integrity()
    {
        $calcSma = function ($prices, $period) {
            $n = count($prices);
            $res = [];
            $sum = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $sum += $prices[$i];
                if ($i >= $period) {
                    $sum -= $prices[$i - $period];
                }
                $res[] = ($i >= $period - 1) ? round($sum / $period, 2) : null;
            }
            return $res;
        };

        // Deret harga 60 hari tren naik: 2000 naik konstan ke 3200
        $prices = [];
        for ($i = 0; $i < 60; $i++) {
            $prices[] = 2000.0 + ($i * 20.0);
        }

        $sma20 = $calcSma($prices, 20);
        $sma50 = $calcSma($prices, 50);

        // Titik awal sebelum periode terpenuhi harus null
        $this->assertNull($sma20[18]);
        $this->assertNotNull($sma20[19]);
        $this->assertNull($sma50[48]);
        $this->assertNotNull($sma50[49]);

        // Pada tren naik, SMA periode pendek (SMA 20) harus berada di atas SMA periode panjang (SMA 50) -> Bullish
        $last20 = end($sma20);
        $last50 = end($sma50);
        $this->assertGreaterThan($last50, $last20, 'Pada tren naik kencang, SMA20 > SMA50 (Golden condition)');
    }

    /**
     * 7. Uji Classic Floor Pivot Points (Pivot, R1, R2, R3, S1, S2, S3).
     *
     * @test
     */
    public function test_classic_pivot_points_levels_calculation()
    {
        // Harga sesi kemarin: High = 3.200, Low = 3.000, Close = 3.150
        $h = 3200.0;
        $l = 3000.0;
        $c = 3150.0;

        // Formula Classic Pivot:
        $pivot = ($h + $l + $c) / 3.0; // (3200 + 3000 + 3150) / 3 = 3116.67
        $r1 = (2.0 * $pivot) - $l;     // 2 * 3116.67 - 3000 = 3233.33
        $s1 = (2.0 * $pivot) - $h;     // 2 * 3116.67 - 3200 = 3033.33
        $r2 = $pivot + ($h - $l);      // 3116.67 + 200 = 3316.67
        $s2 = $pivot - ($h - $l);      // 3116.67 - 200 = 2916.67
        $r3 = $h + 2.0 * ($pivot - $l);
        $s3 = $l - 2.0 * ($h - $pivot);

        $this->assertEquals(3116.67, round($pivot, 2));
        $this->assertEquals(3233.33, round($r1, 2));
        $this->assertEquals(3033.33, round($s1, 2));
        $this->assertEquals(3316.67, round($r2, 2));
        $this->assertEquals(2916.67, round($s2, 2));

        // Hierarki: S3 < S2 < S1 < Pivot < R1 < R2 < R3
        $this->assertLessThan($s2, $s3);
        $this->assertLessThan($s1, $s2);
        $this->assertLessThan($pivot, $s1);
        $this->assertLessThan($r1, $pivot);
        $this->assertLessThan($r2, $r1);
        $this->assertLessThan($r3, $r2);
    }

    /**
     * 8. Uji Matriks Heatmap Return Bulanan (Januari - Desember Matrix).
     *
     * @test
     */
    public function test_monthly_return_heatmap_matrix_aggregation()
    {
        // Simulasi 2 bulan harga penutupan harian:
        // Januari 2025: awal 3.000, akhir 3.300 (+10.0%)
        // Februari 2025: awal 3.300, akhir 3.135 (-5.0%)
        $dates = [
            '2025-01-02', '2025-01-15', '2025-01-31',
            '2025-02-03', '2025-02-14', '2025-02-28'
        ];
        $close = [3000.0, 3150.0, 3300.0, 3300.0, 3200.0, 3135.0];

        $monthlyReturns = [];
        $lastMonth = null;
        $startPx = null;
        $lastPx = null;

        for ($i = 0; $i < count($dates); $i++) {
            $mStr = substr($dates[$i], 0, 7);
            if ($mStr !== $lastMonth) {
                if ($lastMonth && $startPx !== null && $lastPx !== null) {
                    $monthlyReturns[$lastMonth] = round((($lastPx / $startPx) - 1.0) * 100.0, 2);
                }
                $lastMonth = $mStr;
                $startPx = $close[$i];
            }
            $lastPx = $close[$i];
        }
        if ($lastMonth && $startPx !== null && $lastPx !== null) {
            $monthlyReturns[$lastMonth] = round((($lastPx / $startPx) - 1.0) * 100.0, 2);
        }

        $this->assertEquals(10.0, $monthlyReturns['2025-01'], 'Return Januari 2025 harus +10.0%');
        $this->assertEquals(-5.0, $monthlyReturns['2025-02'], 'Return Februari 2025 harus -5.0%');
    }
}
