<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class EarningsVsPricePanelTest extends TestCase
{
    /**
     * 1. Uji Parsing Periode Kuartalan ke Unix Timestamp.
     *    Memastikan format kuartalan seperti "Q1 2024", "Q2 2024", "Q3 2024", "Q4 2024"
     *    dikonversi tepat ke akhir bulan kuartal bersangkutan.
     *
     * @test
     */
    public function test_quarterly_period_string_parsing_to_timestamp()
    {
        $parsePeriodTs = function ($pStr) {
            if (!$pStr) return null;
            $clean = trim((string)$pStr);
            $parts = preg_split('/\s+/', $clean);
            if (count($parts) === 2) {
                $q = str_contains($parts[0], 'Q') ? preg_replace('/\D/', '', $parts[0]) : preg_replace('/\D/', '', $parts[1]);
                $y = str_contains($parts[0], 'Q') ? preg_replace('/\D/', '', $parts[1]) : preg_replace('/\D/', '', $parts[0]);
                if ($q && $y) {
                    $fullYear = (strlen($y) === 2) ? '20' . $y : $y;
                    $month = ($q === '1') ? '03' : (($q === '2') ? '06' : (($q === '3') ? '09' : '12'));
                    $day = ($month === '03' || $month === '12') ? '31' : '30';
                    return strtotime("{$fullYear}-{$month}-{$day}");
                }
            }
            $ts = strtotime($pStr);
            return ($ts !== false) ? $ts : null;
        };

        // Q1 -> 31 Maret
        $tsQ1 = $parsePeriodTs('Q1 2024');
        $this->assertEquals('2024-03-31', date('Y-m-d', $tsQ1));

        // Q2 -> 30 Juni
        $tsQ2 = $parsePeriodTs('Q2 2024');
        $this->assertEquals('2024-06-30', date('Y-m-d', $tsQ2));

        // Q3 -> 30 September
        $tsQ3 = $parsePeriodTs('Q3 2024');
        $this->assertEquals('2024-09-30', date('Y-m-d', $tsQ3));

        // Q4 -> 31 Desember
        $tsQ4 = $parsePeriodTs('Q4 2024');
        $this->assertEquals('2024-12-31', date('Y-m-d', $tsQ4));
    }

    /**
     * 2. Uji Penerapan Publication Lag Days (45 Hari) untuk Mencegah Lookahead Bias.
     *    Laporan keuangan Q1 (31 Maret) baru dirilis ke publik ~45 hari kemudian (pertengahan Mei).
     *
     * @test
     */
    public function test_publication_lag_prevents_lookahead_bias()
    {
        $lagDays = 45;
        $periodDateStr = '2024-03-31'; // Akhir Q1
        $periodTs = strtotime($periodDateStr);

        $effectiveMarketTs = $periodTs + ($lagDays * 86400);
        $effectiveMarketDate = date('Y-m-d', $effectiveMarketTs);

        // 31 Maret + 45 hari = 15 Mei
        $this->assertEquals('2024-05-15', $effectiveMarketDate);
        $this->assertGreaterThan($periodTs, $effectiveMarketTs);
    }

    /**
     * 3. Uji Perhitungan Multiplier Pertumbuhan Laba (eMul) dan Harga (pMul).
     *
     * @test
     */
    public function test_earnings_and_price_growth_multipliers_calculation()
    {
        // Simulasi emiten bertumbuh pesat (misal PTBA/ADRO di era komoditas boom):
        // Periode awal: EPS TTM = 150 IDR, Harga Saham = 1.200 IDR
        // Periode akhir: EPS TTM = 450 IDR, Harga Saham = 2.400 IDR
        $basePoint = ['eps' => 150.0, 'px' => 1200.0];
        $lastPoint = ['eps' => 450.0, 'px' => 2400.0];

        $eMul = $lastPoint['eps'] / $basePoint['eps']; // 450 / 150 = 3.0x (+300% alias 3x lipat)
        $pMul = $lastPoint['px'] / $basePoint['px'];   // 2400 / 1200 = 2.0x (2x lipat)

        $this->assertEquals(3.0, round($eMul, 2));
        $this->assertEquals(2.0, round($pMul, 2));

        $formatMultiplier = function ($mul) {
            $prefix = ($mul >= 1.0) ? '+' : '';
            return $prefix . number_format($mul, 2, ',', '.') . '×';
        };

        $this->assertEquals('+3,00×', $formatMultiplier($eMul));
        $this->assertEquals('+2,00×', $formatMultiplier($pMul));
    }

    /**
     * 4. Uji Naratif Divergensi Valuasi:
     *    - Kasus A: Laba Tumbuh Lebih Cepat daripada Harga (Undervaluation / Rerating Room).
     *
     * @test
     */
    public function test_valuation_divergence_when_earnings_grow_faster_than_price()
    {
        $eMul = 2.50; // Laba naik 2.5x
        $pMul = 1.40; // Harga hanya naik 1.4x

        $evaluateDivergence = function ($eMul, $pMul) {
            if ($eMul > $pMul * 1.05) {
                return 'Laba tumbuh lebih cepat daripada harga. Bila laba bertahan, ada ruang penilaian ulang ke atas.';
            } elseif ($pMul > $eMul * 1.05) {
                return 'Harga naik lebih cepat daripada laba — kenaikannya berasal dari perluasan valuasi, bukan dari laba.';
            } else {
                return 'Harga dan laba bergerak seiring; valuasi relatif tidak berubah.';
            }
        };

        $msg = $evaluateDivergence($eMul, $pMul);
        $this->assertEquals('Laba tumbuh lebih cepat daripada harga. Bila laba bertahan, ada ruang penilaian ulang ke atas.', $msg);
    }

    /**
     * 5. Uji Naratif Divergensi Valuasi:
     *    - Kasus B: Harga Naik Lebih Cepat daripada Laba (Multiple Expansion).
     *
     * @test
     */
    public function test_valuation_divergence_when_price_rises_faster_than_earnings()
    {
        $eMul = 1.10; // Laba hanya naik 1.1x
        $pMul = 2.20; // Harga melonjak 2.2x (spekulasi / euforia pasar)

        $evaluateDivergence = function ($eMul, $pMul) {
            if ($eMul > $pMul * 1.05) {
                return 'Laba tumbuh lebih cepat daripada harga. Bila laba bertahan, ada ruang penilaian ulang ke atas.';
            } elseif ($pMul > $eMul * 1.05) {
                return 'Harga naik lebih cepat daripada laba — kenaikannya berasal dari perluasan valuasi, bukan dari laba.';
            } else {
                return 'Harga dan laba bergerak seiring; valuasi relatif tidak berubah.';
            }
        };

        $msg = $evaluateDivergence($eMul, $pMul);
        $this->assertEquals('Harga naik lebih cepat daripada laba — kenaikannya berasal dari perluasan valuasi, bukan dari laba.', $msg);
    }

    /**
     * 6. Uji Naratif Divergensi Valuasi:
     *    - Kasus C: Harga dan Laba Bergerak Seiring (In-Line).
     *
     * @test
     */
    public function test_valuation_divergence_when_price_and_earnings_move_in_line()
    {
        $eMul = 1.50;
        $pMul = 1.52; // Selisih di bawah 5%

        $evaluateDivergence = function ($eMul, $pMul) {
            if ($eMul > $pMul * 1.05) {
                return 'Laba tumbuh lebih cepat daripada harga. Bila laba bertahan, ada ruang penilaian ulang ke atas.';
            } elseif ($pMul > $eMul * 1.05) {
                return 'Harga naik lebih cepat daripada laba — kenaikannya berasal dari perluasan valuasi, bukan dari laba.';
            } else {
                return 'Harga dan laba bergerak seiring; valuasi relatif tidak berubah.';
            }
        };

        $msg = $evaluateDivergence($eMul, $pMul);
        $this->assertEquals('Harga dan laba bergerak seiring; valuasi relatif tidak berubah.', $msg);
    }

    /**
     * 7. Uji Minimal Periode Data (Guardrail Proteksi Data Kurang).
     *
     * @test
     */
    public function test_minimum_two_periods_required_for_growth_comparison()
    {
        $singlePeriodData = [
            ['lbl' => 'Q1 2024', 'eps' => 100.0, 'px' => 1500.0]
        ];

        $hasEnoughData = (count($singlePeriodData) >= 2);
        $emptyMessage = !$hasEnoughData ? 'Butuh minimal 2 periode laba untuk membandingkan.' : null;

        $this->assertFalse($hasEnoughData);
        $this->assertEquals('Butuh minimal 2 periode laba untuk membandingkan.', $emptyMessage);
    }

    /**
     * 8. Uji Filter Rentang Waktu (1Y, 3Y, 5Y, All).
     *
     * @test
     */
    public function test_growth_period_filtering_logic()
    {
        // 5 tahun deret kuartalan (20 kuartal)
        $timeline = [];
        $baseTs = strtotime('2020-03-31');
        for ($i = 0; $i < 20; $i++) {
            $months = $i * 3;
            $d = date('Y-m-d', strtotime("+{$months} months", $baseTs));
            $timeline[] = ['date' => $d, 'ts' => strtotime($d)];
        }

        $lastItem = end($timeline);
        $lastTs = $lastItem['ts'];

        $filterByYears = function ($data, $years, $lastTs) {
            if ($years === 0) return $data; // 'all'
            $limitTs = $lastTs - ($years * 365 * 86400);
            return array_values(array_filter($data, fn($x) => $x['ts'] >= $limitTs));
        };

        $allData = $filterByYears($timeline, 0, $lastTs);
        $oneYearData = $filterByYears($timeline, 1, $lastTs);
        $threeYearData = $filterByYears($timeline, 3, $lastTs);
        $fiveYearData = $filterByYears($timeline, 5, $lastTs);

        $this->assertCount(20, $allData);
        $this->assertCount(4, $oneYearData, '1Y harus memuat 4 kuartal');
        $this->assertCount(12, $threeYearData, '3Y harus memuat 12 kuartal');
        $this->assertCount(20, $fiveYearData, '5Y harus memuat 20 kuartal');
    }
}
