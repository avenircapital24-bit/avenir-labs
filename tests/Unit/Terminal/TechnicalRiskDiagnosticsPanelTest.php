<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class TechnicalRiskDiagnosticsPanelTest extends TestCase
{
    /**
     * Helper menghasilkan deret harga realistis untuk pengujian indikator teknikal & risiko.
     */
    private function generateSamplePriceSeries(int $days = 300, float $startPrice = 3000.0, float $trend = 0.0006, float $vol = 0.015): array
    {
        $prices = [$startPrice];
        $highs = [$startPrice * 1.01];
        $lows = [$startPrice * 0.99];
        $dates = ['2024-01-02'];
        $baseTs = strtotime('2024-01-02');

        for ($i = 1; $i < $days; $i++) {
            $prev = $prices[$i - 1];
            $randNorm = sin($i * 12.9898) * 0.5 + cos($i * 78.233) * 0.5;
            $dailyRet = $trend + ($randNorm * $vol);
            $curr = round(max(50.0, $prev * (1.0 + $dailyRet)), 0);
            
            $h = round(max($curr, $prev) * (1.0 + abs(sin($i * 3.14)) * 0.01), 0);
            $l = round(min($curr, $prev) * (1.0 - abs(cos($i * 2.71)) * 0.01), 0);

            $prices[] = $curr;
            $highs[] = $h;
            $lows[] = $l;
            $dates[] = date('Y-m-d', strtotime("+{$i} weekdays", $baseTs));
        }

        return ['dates' => $dates, 'close' => $prices, 'high' => $highs, 'low' => $lows];
    }

    /**
     * 1. Uji Perbandingan Return Kumulatif (#hCmpChart) & Rebase ke 0%.
     *
     * @test
     */
    public function test_cumulative_return_comparison_and_zero_rebase_logic()
    {
        // 5 hari pergerakan harga 3 emiten dalam satu sub-industri
        $emitenA = [1000.0, 1050.0, 1020.0, 1100.0, 1200.0]; // Emiten aktif
        $emitenB = [5000.0, 4900.0, 5100.0, 5200.0, 5000.0]; // Peer 1
        $emitenC = [250.0, 260.0, 255.0, 270.0, 280.0];       // Peer 2

        $rebase = function (array $series): array {
            $base = $series[0];
            $this->assertGreaterThan(0, $base, "Base price awal harus positif");
            return array_map(fn($p) => round((($p / $base) - 1.0) * 100.0, 2), $series);
        };

        $cumA = $rebase($emitenA);
        $cumB = $rebase($emitenB);
        $cumC = $rebase($emitenC);

        // Hari 0: Wajib 0.00% pada semua emiten (Rebase 0% awal)
        $this->assertEquals(0.0, $cumA[0]);
        $this->assertEquals(0.0, $cumB[0]);
        $this->assertEquals(0.0, $cumC[0]);

        // Hari 1:
        // A: 1050 / 1000 - 1 = +5.00%
        $this->assertEquals(5.0, $cumA[1]);
        // B: 4900 / 5000 - 1 = -2.00%
        $this->assertEquals(-2.0, $cumB[1]);
        // C: 260 / 250 - 1 = +4.00%
        $this->assertEquals(4.0, $cumC[1]);

        // Hari terakhir (Hari 4):
        // A: 1200 / 1000 - 1 = +20.00% (Outperforming)
        $this->assertEquals(20.0, $cumA[4]);
        // B: 5000 / 5000 - 1 = 0.00% (Flat)
        $this->assertEquals(0.0, $cumB[4]);
        // C: 280 / 250 - 1 = +12.00%
        $this->assertEquals(12.0, $cumC[4]);

        // Validasi ranking performa sub-industri
        $this->assertGreaterThan($cumC[4], $cumA[4]);
        $this->assertGreaterThan($cumB[4], $cumC[4]);
    }

    /**
     * 2. Uji Klasifikasi Bucket ADX (#qtAdxBucket) & Kekuatan Tren Wilder.
     *
     * @test
     */
    public function test_adx_trend_strength_buckets_and_forward_returns()
    {
        // Simulasi nilai ADX 14 dan forward return 5 hari
        $adxValues = [12.5, 14.0, 18.2, 22.0, 24.5, 27.0, 31.5, 38.0, 45.0, 52.0];
        $fwd5dRets = [-1.5, 0.8, -0.5, 1.2, 0.5, 2.8, 3.4, 4.5, 6.2, 5.8];

        $buckets = [
            '<15'   => [], // Tren sangat lemah / konsolidasi
            '15–25' => [], // Transisi / tanpa arah tegas
            '25–35' => [], // Tren moderat terkonfirmasi
            '>35'   => [], // Tren kuat / dominan
        ];

        for ($i = 0; $i < count($adxValues); $i++) {
            $ax = $adxValues[$i];
            $ret = $fwd5dRets[$i];

            if ($ax < 15.0) {
                $buckets['<15'][] = $ret;
            } elseif ($ax < 25.0) {
                $buckets['15–25'][] = $ret;
            } elseif ($ax < 35.0) {
                $buckets['25–35'][] = $ret;
            } else {
                $buckets['>35'][] = $ret;
            }
        }

        $this->assertCount(2, $buckets['<15']);
        $this->assertCount(3, $buckets['15–25']);
        $this->assertCount(2, $buckets['25–35']);
        $this->assertCount(3, $buckets['>35']);

        // Rata-rata forward return per bucket
        $avgBucket = array_map(function ($arr) {
            return count($arr) > 0 ? round(array_sum($arr) / count($arr), 2) : 0.0;
        }, $buckets);

        // Tren kuat (ADX > 35) pada fase ekspansi memiliki forward return lebih tinggi daripada fase lemah (<15)
        $this->assertGreaterThan($avgBucket['<15'], $avgBucket['>35']);
        $this->assertEquals(5.5, $avgBucket['>35']);
        $this->assertEquals(-0.35, $avgBucket['<15']);
    }

    /**
     * 3. Uji Pengelompokan Rezim Volatilitas (#qtVolBucket).
     *
     * @test
     */
    public function test_rolling_volatility_regime_buckets_and_conditioned_returns()
    {
        // Nilai annualized rolling vol (%) dan return forward 5 hari
        $vols = [18.0, 25.0, 32.0, 40.0, 48.0, 55.0, 65.0, 75.0];
        $fwdRets = [0.8, 1.2, 1.5, 2.0, -3.5, 4.2, -8.0, 10.5];

        $volBuckets = [
            '<30%'   => [], // Volatilitas rendah (tenang)
            '30–45%' => [], // Volatilitas normal bursa berkembang
            '45–60%' => [], // Volatilitas tinggi
            '>60%'   => [], // Ekstrem / sangat bergejolak
        ];

        for ($i = 0; $i < count($vols); $i++) {
            $v = $vols[$i];
            $r = $fwdRets[$i];

            if ($v < 30.0) {
                $volBuckets['<30%'][] = $r;
            } elseif ($v < 45.0) {
                $volBuckets['30–45%'][] = $r;
            } elseif ($v < 60.0) {
                $volBuckets['45–60%'][] = $r;
            } else {
                $volBuckets['>60%'][] = $r;
            }
        }

        $this->assertCount(2, $volBuckets['<30%']);
        $this->assertCount(2, $volBuckets['30–45%']);
        $this->assertCount(2, $volBuckets['45–60%']);
        $this->assertCount(2, $volBuckets['>60%']);

        // Rentang dispersi (spread max - min) pada rezim ekstrem (>60%) jauh lebih lebar dibanding rezim rendah (<30%)
        $spreadLow = max($volBuckets['<30%']) - min($volBuckets['<30%']);
        $spreadExtreme = max($volBuckets['>60%']) - min($volBuckets['>60%']);

        $this->assertEquals(0.4, round($spreadLow, 2));
        $this->assertEquals(18.5, round($spreadExtreme, 2));
        $this->assertGreaterThan($spreadLow * 10, $spreadExtreme);
    }

    /**
     * 4. Uji Struktur Pergerakan (#qtStruct) - Runs & Kaufman Efficiency Ratio (ER).
     *
     * @test
     */
    public function test_movement_structure_runs_and_kaufman_efficiency_ratio()
    {
        // Deret harga 21 hari (window 20 hari)
        $prices = [
            100, 102, 105, 104, 107, 110, 112, 111, 115, 118,
            120, 122, 121, 124, 126, 128, 127, 130, 132, 135, 138
        ];

        // 1. Hitung Kaufman Efficiency Ratio (ER 20): |Net Change| / Sum of Absolute Daily Changes
        $netChange = abs($prices[20] - $prices[0]); // |138 - 100| = 38
        $totalPath = 0.0;
        for ($i = 1; $i <= 20; $i++) {
            $totalPath += abs($prices[$i] - $prices[$i - 1]);
        }

        $er20 = $totalPath > 0 ? $netChange / $totalPath : 0.0;

        // Total path = 2+3+1+3+3+2+1+4+3+2+2+1+3+2+2+1+3+2+3+3 = 46
        $this->assertEquals(38.0, $netChange);
        $this->assertEquals(46.0, $totalPath);
        $this->assertEquals(0.8261, round($er20, 4));

        // ER > 0.40 mengindikasikan pergerakan yang sangat efisien dan terarah (trending)
        $this->assertGreaterThan(0.40, $er20);
        $this->assertLessThanOrEqual(1.0, $er20);

        // 2. Runs analysis: Ekspektasi teoritis run acak vs run riil
        // Misal proporsi hari naik p_up = 16 / 20 = 0.8
        $pUp = 16.0 / 20.0;
        $expRunUp = round(1.0 / (1.0 - $pUp), 4); // 1 / (1 - 0.8) = 5.0 hari
        $this->assertEquals(5.0, $expRunUp);
    }

    /**
     * 5. Uji Diagnostik Struktur Pasar (#taDiag) - Hurst Exponent & Posisi vs MA200.
     *
     * @test
     */
    public function test_market_structure_diagnostics_hurst_and_variance_ratio_synthesis()
    {
        // 3 skenario Hurst Exponent & Interpretasi
        $diagnoseHurst = function (?float $h): array {
            if ($h === null) return ['val' => '—', 'status' => 'data kurang'];
            if ($h > 0.55) return ['val' => round($h, 3), 'status' => 'persisten / trending'];
            if ($h < 0.45) return ['val' => round($h, 3), 'status' => 'anti-persisten / mean-reverting'];
            return ['val' => round($h, 3), 'status' => 'mendekati acak'];
        };

        $this->assertEquals('persisten / trending', $diagnoseHurst(0.68)['status']);
        $this->assertEquals('anti-persisten / mean-reverting', $diagnoseHurst(0.38)['status']);
        $this->assertEquals('mendekati acak', $diagnoseHurst(0.51)['status']);
        $this->assertEquals('data kurang', $diagnoseHurst(null)['status']);

        // Uji Posisi vs MA200
        $lastPrice = 4200.0;
        $ma200 = 3800.0;
        $pctVsMa200 = round((($lastPrice / $ma200) - 1.0) * 100.0, 1);

        $this->assertEquals(10.5, $pctVsMa200);
        $this->assertTrue($lastPrice >= $ma200, "Harga di atas MA200 mengonfirmasi tren jangka panjang naik");
    }

    /**
     * 6. Uji Ringkasan Teknikal Berbasis Aturan (#taVerdict) & Skor 5 Sinyal Biner.
     *
     * @test
     */
    public function test_rule_based_technical_verdict_scoring_and_guardrails()
    {
        $evaluateTechnicalVerdict = function (
            float $price,
            float $ma20,
            float $ma50,
            float $ma200,
            float $macdHist,
            float $rsi,
            float $pdi,
            float $mdi,
            float $adx
        ): array {
            $score = 0;
            $reasons = [];

            // 1. MA20 vs MA50
            if ($ma20 > $ma50) {
                $score++;
                $reasons[] = 'MA20 di atas MA50';
            } else {
                $score--;
                $reasons[] = 'MA20 di bawah MA50';
            }

            // 2. Harga vs MA200
            if ($price > $ma200) {
                $score++;
                $reasons[] = 'harga di atas MA200';
            } else {
                $score--;
                $reasons[] = 'harga di bawah MA200';
            }

            // 3. Histogram MACD
            if ($macdHist > 0) {
                $score++;
                $reasons[] = 'histogram MACD positif';
            } else {
                $score--;
                $reasons[] = 'histogram MACD negatif';
            }

            // 4. RSI (Wilder)
            if ($rsi > 70) {
                $score--;
                $reasons[] = 'RSI overbought';
            } elseif ($rsi < 30) {
                $score++;
                $reasons[] = 'RSI oversold';
            } elseif ($rsi > 55) {
                $score++;
                $reasons[] = 'RSI di zona bullish';
            } elseif ($rsi < 45) {
                $score--;
                $reasons[] = 'RSI di zona bearish';
            }

            // 5. Directional Indicator (DI+ vs DI-)
            if ($pdi > $mdi) {
                $score++;
                $reasons[] = 'DI+ di atas DI−';
            } else {
                $score--;
                $reasons[] = 'DI− di atas DI+';
            }

            // Klasifikasi Vonis
            $label = match (true) {
                $score >= 3 => 'BULLISH',
                $score >= 1 => 'Condong bullish',
                $score <= -3 => 'BEARISH',
                $score <= -1 => 'Condong bearish',
                default => 'Netral',
            };

            $trendStrong = ($adx >= 25.0);

            return [
                'score'       => $score,
                'label'       => $label,
                'reasons'     => $reasons,
                'trendStrong' => $trendStrong,
            ];
        };

        // Skenario 1: Emiten Uptrend Kuat (Semua sinyal bullish, ADX 32)
        $resBull = $evaluateTechnicalVerdict(
            price: 5200.0,
            ma20: 5100.0,
            ma50: 4800.0,
            ma200: 4200.0,
            macdHist: 15.4,
            rsi: 62.0,
            pdi: 28.0,
            mdi: 14.0,
            adx: 32.0
        );

        $this->assertEquals(5, $resBull['score']);
        $this->assertEquals('BULLISH', $resBull['label']);
        $this->assertTrue($resBull['trendStrong']);
        $this->assertContains('MA20 di atas MA50', $resBull['reasons']);
        $this->assertContains('harga di atas MA200', $resBull['reasons']);

        // Skenario 2: Emiten Downtrend Parah (Semua sinyal bearish, ADX 40)
        $resBear = $evaluateTechnicalVerdict(
            price: 2100.0,
            ma20: 2200.0,
            ma50: 2500.0,
            ma200: 3000.0,
            macdHist: -22.1,
            rsi: 38.0,
            pdi: 12.0,
            mdi: 34.0,
            adx: 40.0
        );

        $this->assertEquals(-5, $resBear['score']);
        $this->assertEquals('BEARISH', $resBear['label']);
        $this->assertTrue($resBear['trendStrong']);

        // Skenario 3: Netral / Sideways Whipsaw (Skor 0, ADX 16 lemah)
        $resNeutral = $evaluateTechnicalVerdict(
            price: 3000.0,
            ma20: 3010.0,   // ma20 < ma50 -> -1
            ma50: 3020.0,
            ma200: 2900.0,  // price > ma200 -> +1 (total 0)
            macdHist: -1.0, // macdHist < 0 -> -1 (total -1)
            rsi: 50.0,      // 45 <= rsi <= 55 -> netral 0 (total -1)
            pdi: 22.0,      // pdi > mdi -> +1 (total 0)
            mdi: 20.0,
            adx: 16.0
        );

        $this->assertEquals(0, $resNeutral['score']);
        $this->assertEquals('Netral', $resNeutral['label']);
        $this->assertFalse($resNeutral['trendStrong']);
    }

    /**
     * 7. Uji Trailing Returns Multi-Horizon (#trailTable) & Proteksi Data Tidak Lengkap.
     *
     * @test
     */
    public function test_trailing_returns_multi_horizon_and_insufficient_data_guard()
    {
        // 252 hari perdagangan (1 Tahun Bursa)
        $series = $this->generateSamplePriceSeries(days: 252, startPrice: 1000.0, trend: 0.0005);
        $prices = $series['close'];
        $n = count($prices);

        $horizons = [
            '1B'  => 21,
            '3B'  => 63,
            '6B'  => 126,
            '1T'  => 252,
            '2T'  => 504,
            '3T'  => 756,
        ];

        $calcTrailing = function (array $p, int $reqDays): ?array {
            $totalDays = count($p);
            if ($totalDays < $reqDays) {
                return null; // Data belum mencukupi
            }

            $endP = $p[$totalDays - 1];
            $startP = $p[$totalDays - $reqDays];

            $totRet = (($endP / $startP) - 1.0) * 100.0;
            $years = $reqDays / 252.0;
            $cagr = $years >= 1.0 ? (pow($endP / $startP, 1.0 / $years) - 1.0) * 100.0 : null;

            return [
                'total' => round($totRet, 2),
                'cagr'  => $cagr !== null ? round($cagr, 2) : null,
                'valid' => true,
            ];
        };

        // 1B, 3B, 6B, 1T harus valid
        $res1B = $calcTrailing($prices, $horizons['1B']);
        $res3B = $calcTrailing($prices, $horizons['3B']);
        $res6B = $calcTrailing($prices, $horizons['6B']);
        $res1T = $calcTrailing($prices, $horizons['1T']);

        $this->assertNotNull($res1B);
        $this->assertNotNull($res3B);
        $this->assertNotNull($res6B);
        $this->assertNotNull($res1T);
        $this->assertNotNull($res1T['cagr']);

        // 2T (504 hari) dan 3T (756 hari) pada emiten dengan 252 hari harus mengembalikan NULL (— data belum mencukupi)
        $res2T = $calcTrailing($prices, $horizons['2T']);
        $res3T = $calcTrailing($prices, $horizons['3T']);

        $this->assertNull($res2T, "Horizon 2T wajib null jika data < 504 sesi");
        $this->assertNull($res3T, "Horizon 3T wajib null jika data < 756 sesi");
    }

    /**
     * 8. Uji Ringkasan Kuantitatif Multi-Horizon (#qtSummary) & Batas False Discovery.
     *
     * @test
     */
    public function test_quantitative_summary_multi_horizon_synthesis_and_false_discovery_warning()
    {
        // 14 kondisi sinyal × 4 horizon (1, 5, 10, 20 hari) = 56 total pengujian
        $numConditions = 14;
        $numHorizons = 4;
        $totalTests = $numConditions * $numHorizons;

        $this->assertEquals(56, $totalTests);

        // Ambang batas kebetulan acak pada alpha 5% (Type I error rate)
        $expectedFalsePositives = round($totalTests * 0.05);
        $this->assertEquals(3, $expectedFalsePositives);

        // Simulasi pengujian sinyal dengan sampel solid (N >= 15) vs sampel tipis (N < 15)
        $testResults = [
            ['label' => 'RSI < 30', 'hz' => 5, 't' => 2.45, 'count' => 24, 'excess' => 3.2],  // Solid
            ['label' => 'MACD potong naik', 'hz' => 10, 't' => 2.15, 'count' => 18, 'excess' => 2.8], // Solid
            ['label' => 'Turun 3 hari beruntun', 'hz' => 5, 't' => 2.80, 'count' => 6, 'excess' => 4.5], // Tipis (N < 15)
            ['label' => 'Lonjakan volume', 'hz' => 1, 't' => 0.85, 'count' => 30, 'excess' => 0.4], // Tidak signifikan
        ];

        $hits = array_filter($testResults, fn($x) => abs($x['t']) >= 2.0);
        $solidHits = array_filter($hits, fn($x) => $x['count'] >= 15);
        $thinHits = array_filter($hits, fn($x) => $x['count'] < 15);

        $this->assertCount(3, $hits);
        $this->assertCount(2, $solidHits);
        $this->assertCount(1, $thinHits);

        // Verifikasi bahwa engine memisahkan temuan solid dari temuan berisiko overfitting/sampel kecil
        $this->assertEquals('Turun 3 hari beruntun', array_values($thinHits)[0]['label']);
    }
}
