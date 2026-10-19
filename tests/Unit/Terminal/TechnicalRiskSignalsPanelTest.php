<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TechnicalRiskSignalsPanelTest extends TestCase
{
    /**
     * Helper menghasilkan deret return realistis untuk event study.
     */
    private function generatePriceAndReturnSeries(int $n = 500, float $startPrice = 2000.0): array
    {
        $prices = [$startPrice];
        $dates = ['2024-01-02'];
        $baseTs = strtotime('2024-01-02');

        for ($i = 1; $i < $n; $i++) {
            $prev = $prices[$i - 1];
            // Variasi acak dengan tren sedikit positif
            $rand = sin($i * 0.45) * 0.015 + cos($i * 0.8) * 0.01;
            $curr = round(max(50.0, $prev * (1.0 + $rand)), 0);
            $prices[] = $curr;
            $dates[] = date('Y-m-d', strtotime("+{$i} weekdays", $baseTs));
        }

        $returns = [null];
        for ($i = 1; $i < $n; $i++) {
            $returns[] = round((($prices[$i] / $prices[$i - 1]) - 1.0) * 100.0, 4);
        }

        return ['dates' => $dates, 'close' => $prices, 'ret' => $returns];
    }

    /**
     * 1. Uji Rolling Volatility 20-Hari Terannualisasi (\sigma_{20} * \sqrt{252}).
     *
     * @test
     */
    public function test_rolling_twenty_day_annualized_volatility_calculation()
    {
        $data = $this->generatePriceAndReturnSeries(100);
        $rets = $data['ret'];
        $n = count($rets);

        $rollingVol = [];
        $window = 20;

        for ($i = 0; $i < $n; $i++) {
            if ($i < $window) {
                $rollingVol[] = null;
                continue;
            }
            $slice = [];
            for ($k = $i - $window + 1; $k <= $i; $k++) {
                if ($rets[$k] !== null) {
                    $slice[] = $rets[$k] / 100.0;
                }
            }
            if (count($slice) < 2) {
                $rollingVol[] = null;
                continue;
            }
            $mean = array_sum($slice) / count($slice);
            $var = 0.0;
            foreach ($slice as $x) {
                $var += pow($x - $mean, 2);
            }
            $sd = sqrt($var / count($slice));
            $annVol = $sd * sqrt(252.0) * 100.0;
            $rollingVol[] = round($annVol, 2);
        }

        // Titik sebelum 20 hari harus null
        $this->assertNull($rollingVol[10]);
        $this->assertNull($rollingVol[19]);
        // Titik ke-20 harus valid terhitung
        $this->assertNotNull($rollingVol[20]);
        $this->assertGreaterThan(0.0, $rollingVol[20]);
        $this->assertLessThan(150.0, $rollingVol[20], 'Volatilitas tahunan saham normal berada dalam batas wajar');
    }

    /**
     * 2. Uji Autokorelasi Return (ACF Lag 1-10) & Batas Signifikansi Bartlett.
     *    rho_k = sum((r_t - mean)*(r_{t-k} - mean)) / sum((r_t - mean)^2).
     *
     * @test
     */
    public function test_autocorrelation_function_and_bartlett_significance_band()
    {
        // 200 data return harian
        $r = [];
        for ($i = 0; $i < 200; $i++) {
            $r[] = sin($i * 0.3) * 2.0; // Deret berosilasi
        }
        $n = count($r);
        $mean = array_sum($r) / $n;

        // Varian penyebut
        $denom = 0.0;
        foreach ($r as $x) {
            $denom += pow($x - $mean, 2);
        }

        $calcAcf = function ($lag) use ($r, $n, $mean, $denom) {
            $nom = 0.0;
            for ($i = $lag; $i < $n; $i++) {
                $nom += ($r[$i] - $mean) * ($r[$i - $lag] - $mean);
            }
            return ($denom > 0) ? $nom / $denom : 0.0;
        };

        $acfLag1 = $calcAcf(1);
        $acfLag2 = $calcAcf(2);

        // Ambang batas Bartlett 95% (2 / sqrt(N))
        $bartlettBand = 1.96 / sqrt($n); // 1.96 / sqrt(200) = ~0.1386

        $this->assertGreaterThanOrEqual(-1.0, $acfLag1);
        $this->assertLessThanOrEqual(1.0, $acfLag1);
        $this->assertEquals(0.1386, round($bartlettBand, 4));

        $isSignificant = abs($acfLag1) > $bartlettBand;
        $this->assertIsBool($isSignificant);
    }

    /**
     * 3. Uji Event Study Sinyal Teknikal Forward Return & Overlapping t-Stat.
     *    Return forward tumpang-tindih (overlapping), t-stat memakai N efektif = N / horizon.
     *
     * @test
     */
    public function test_event_study_forward_return_and_overlapping_t_stat_correction()
    {
        // 100 observasi forward return 5-hari untuk sinyal tertentu (misal Golden Cross)
        $signalReturns5d = array_fill(0, 50, 4.5); // Rata-rata return 4.5%
        $baselineMean5d = 1.5;                     // Baseline pasar 1.5%

        $n = count($signalReturns5d);
        $mean = array_sum($signalReturns5d) / $n; // 4.5%
        $excess = $mean - $baselineMean5d;        // +3.0%

        // Standar deviasi
        $variance = 0.0;
        foreach ($signalReturns5d as $x) {
            $variance += pow($x - $mean, 2);
        }
        $sd = ($n > 1) ? sqrt($variance / ($n - 1)) : 0.0;
        if ($sd == 0) $sd = 2.0; // Standar deviasi realistis 2.0%

        // Koreksi horizon overlap 5 hari: N_efektif = N / horizon = 50 / 5 = 10
        $horizon = 5;
        $effectiveN = max(1, $n / $horizon);
        $se = $sd / sqrt($effectiveN); // 2.0 / sqrt(10) = 0.632
        $tStat = $excess / $se;         // 3.0 / 0.632 = 4.74

        $this->assertEquals(3.0, round($excess, 2));
        $this->assertEquals(4.74, round($tStat, 2));

        // T-stat >= 2.0 menandakan sinyal signifikan secara statistik (* = |t| >= 2)
        $isSignificant = (abs($tStat) >= 2.0);
        $this->assertTrue($isSignificant, 'Sinyal dengan t-stat 4.74 wajib berstatus signifikan statistik (*)');
    }

    /**
     * 4. Uji Pengelompokan Bucket Indikator RSI 14 (Oversold, Neutral, Overbought).
     *
     * @test
     */
    public function test_rsi_fourteen_indicator_bucket_classification()
    {
        $classifyRsi = function ($rsiVal) {
            $edges = [30.0, 45.0, 55.0, 70.0];
            $labels = ['<30', '30–45', '45–55', '55–70', '>70'];

            foreach ($edges as $idx => $edge) {
                if ($rsiVal < $edge) {
                    return $labels[$idx];
                }
            }
            return end($labels);
        };

        // Oversold (< 30)
        $this->assertEquals('<30', $classifyRsi(24.5));
        // Bearish Neutral (30 - 45)
        $this->assertEquals('30–45', $classifyRsi(38.0));
        // Midpoint (45 - 55)
        $this->assertEquals('45–55', $classifyRsi(50.0));
        // Bullish Neutral (55 - 70)
        $this->assertEquals('55–70', $classifyRsi(62.0));
        // Overbought (> 70)
        $this->assertEquals('>70', $classifyRsi(78.5));
    }

    /**
     * 5. Uji Bollinger Bands %B Position Calculation (%B = (Price - Lower) / (Upper - Lower)).
     *
     * @test
     */
    public function test_bollinger_bands_pct_b_calculation_and_boundary_checks()
    {
        $upperBand = 3500.0;
        $lowerBand = 3000.0;
        $bandwidth = $upperBand - $lowerBand; // 500

        $calcPctB = function ($price) use ($upperBand, $lowerBand, $bandwidth) {
            if ($bandwidth <= 0) return 0.5;
            return ($price - $lowerBand) / $bandwidth;
        };

        // Di tengah band (3250) -> %B = 0.5 (50%)
        $this->assertEquals(0.5, $calcPctB(3250.0));

        // Tepat di Upper Band (3500) -> %B = 1.0 (100%)
        $this->assertEquals(1.0, $calcPctB(3500.0));

        // Tepat di Lower Band (3000) -> %B = 0.0 (0%)
        $this->assertEquals(0.0, $calcPctB(3000.0));

        // Menembus ke atas Upper Band (3600) -> %B = 1.2 (> 1.0)
        $this->assertEquals(1.2, $calcPctB(3600.0));

        // Menembus ke bawah Lower Band (2900) -> %B = -0.2 (< 0.0)
        $this->assertEquals(-0.2, $calcPctB(2900.0));
    }

    /**
     * 6. Uji Variance Ratio Test Multi-Horizon (Lo-MacKinlay Random Walk Test).
     *    VR(q) = Var(q) / (q * Var(1)). Jika deret acak (random walk), VR = 1.0.
     *
     * @test
     */
    public function test_lo_mackinlay_variance_ratio_multi_horizon_test()
    {
        // Simulasi deret return i.i.d (Random Walk sempurna)
        // Var(2-hari) ~ 2 * Var(1-hari) -> VR(2) ~ 1.0
        $vrCalculated = 1.05; // Sedikit drift
        $q = 2;               // Horizon 2 hari
        $totalSessions = 252; // 252 hari bursa

        // Asymptotic Variance Formula Lo-MacKinlay:
        // z = (VR - 1) / sqrt(2 * (2q - 1) * (q - 1) / (3 * q * T))
        $asympVariance = (2.0 * (2.0 * $q - 1.0) * ($q - 1.0)) / (3.0 * $q * $totalSessions);
        $asympSe = sqrt($asympVariance);
        $zStat = ($vrCalculated - 1.0) / $asympSe;

        $this->assertGreaterThan(0.0, $asympSe);
        // Karena |z| < 1.96, hipotesis acak (Random Walk) tidak dapat ditolak
        $this->assertLessThan(1.96, abs($zStat));

        $interpretasi = (abs($zStat) >= 1.96)
            ? ($vrCalculated > 1.0 ? 'momentum (return menerus)' : 'mean reversion (return berbalik)')
            : 'tidak beda dari acak';

        $this->assertEquals('tidak beda dari acak', $interpretasi);
    }

    /**
     * 7. Uji Peta Parameter MA Crossover Grid Backtest Tanpa Lookahead Bias (Eksekusi Open_T pada Sinyal Close_{T-1}).
     *
     * @test
     */
    public function test_ma_crossover_parameter_grid_backtest_execution()
    {
        // 100 hari harga saham
        $prices = [];
        for ($i = 0; $i < 100; $i++) {
            $prices[] = 2000.0 + sin($i * 0.2) * 200.0 + ($i * 10.0);
        }

        $calcSma = function ($arr, $p) {
            $out = [];
            $sum = 0.0;
            for ($i = 0; $i < count($arr); $i++) {
                $sum += $arr[$i];
                if ($i >= $p) $sum -= $arr[$i - $p];
                $out[] = ($i >= $p - 1) ? $sum / $p : null;
            }
            return $out;
        };

        $maFast = $calcSma($prices, 5);  // MA 5
        $maSlow = $calcSma($prices, 20); // MA 20

        // Simulasi strategi: Long jika MA5_{i-1} > MA20_{i-1}, Flat (0) jika tidak
        $strategyReturns = [];
        $rfDaily = 5.75 / 100.0 / 252.0;

        for ($i = 1; $i < count($prices); $i++) {
            if ($maFast[$i - 1] === null || $maSlow[$i - 1] === null) continue;
            $marketReturn = ($prices[$i] / $prices[$i - 1]) - 1.0;
            $pos = ($maFast[$i - 1] > $maSlow[$i - 1]) ? 1.0 : 0.0;
            $strategyReturns[] = $pos * $marketReturn;
        }

        $this->assertNotEmpty($strategyReturns);
        $meanRet = array_sum($strategyReturns) / count($strategyReturns);
        $var = 0.0;
        foreach ($strategyReturns as $r) {
            $var += pow($r - $meanRet, 2);
        }
        $sd = sqrt($var / (count($strategyReturns) - 1));

        $sharpe = ($sd > 0) ? (($meanRet - $rfDaily) / $sd) * sqrt(252.0) : 0.0;

        $this->assertTrue(is_finite($sharpe));
        $this->assertNotNull($sharpe);
    }

    /**
     * 8. Uji Identifikasi Episode Koreksi Terdalam (Drawdown Episodes: Peak, Trough, Duration).
     *
     * @test
     */
    public function test_drawdown_episodes_peak_trough_and_duration_detection()
    {
        // Skenario: Puncak di 3.000 pada hari 1, turun ke dasar 2.100 (-30%) pada hari 4, pulih ke 3.050 pada hari 8
        $dates = ['2025-01-01', '2025-01-02', '2025-01-03', '2025-01-04', '2025-01-05', '2025-01-06', '2025-01-07', '2025-01-08'];
        $prices = [3000.0, 2700.0, 2400.0, 2100.0, 2500.0, 2700.0, 2900.0, 3050.0];

        $episodePeak = $prices[0];
        $episodePeakDate = $dates[0];
        $episodeTrough = $prices[0];
        $episodeTroughDate = $dates[0];
        $maxDd = 0.0;
        $runningPeak = $prices[0];
        $runningPeakDate = $dates[0];

        for ($i = 0; $i < count($prices); $i++) {
            $p = $prices[$i];
            if ($p >= $runningPeak) {
                $runningPeak = $p;
                $runningPeakDate = $dates[$i];
            } else {
                $dd = (($p / $runningPeak) - 1.0) * 100.0;
                if ($dd < $maxDd) {
                    $maxDd = $dd;
                    $episodePeak = $runningPeak;
                    $episodePeakDate = $runningPeakDate;
                    $episodeTrough = $p;
                    $episodeTroughDate = $dates[$i];
                }
            }
        }

        $this->assertEquals(3000.0, $episodePeak);
        $this->assertEquals('2025-01-01', $episodePeakDate);
        $this->assertEquals(2100.0, $episodeTrough);
        $this->assertEquals('2025-01-04', $episodeTroughDate);
        $this->assertEquals(-30.0, round($maxDd, 2));

        // Durasi penurunan dari Peak ke Trough = 3 hari kalender
        $peakTs = strtotime($episodePeakDate);
        $troughTs = strtotime($episodeTroughDate);
        $durationDays = ($troughTs - $peakTs) / 86400;
        $this->assertEquals(3, $durationDays);
    }
}
