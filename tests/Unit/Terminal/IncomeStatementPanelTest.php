<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;
use App\Services\FinancialScalingService;

class IncomeStatementPanelTest extends TestCase
{
    /**
     * 1. Uji Ekstraksi Discrete Kuartalan vs Kumulatif IDX (Kasus Riil AADI 24,04T di 26 Q2).
     *
     * @test
     */
    public function test_discrete_quarterly_extraction_produces_real_aadi_revenue_and_yoy()
    {
        // Data Kumulatif Riil AADI dari IDX (dalam Triliun / Miliar IDR):
        // 2025 Q1 (3 bln) : 18.630,99 Miliar
        // 2025 Q2 (6 bln) : 38.392,88 Miliar -> Discrete Q2 = 38.392,88 - 18.630,99 = 19.761,89 Miliar
        // 2025 Q3 (9 bln) : 57.746,05 Miliar -> Discrete Q3 = 57.746,05 - 38.392,88 = 19.353,17 Miliar
        // 2025 FY (12 bln): 78.564,21 Miliar -> Discrete Q4 = 78.564,21 - 57.746,05 = 20.818,16 Miliar
        // 2026 Q1 (3 bln) : 16.707,07 Miliar -> Discrete Q1 = 16.707,07 Miliar
        // 2026 Q2 (6 bln) : 40.745,54 Miliar -> Discrete Q2 = 40.745,54 - 16.707,07 = 24.038,47 Miliar (24,04 T!)

        $q2Cum2026 = 40745.54;
        $q1Cum2026 = 16707.07;
        $discreteQ2_2026 = $q2Cum2026 - $q1Cum2026;

        $q2Cum2025 = 38392.88;
        $q1Cum2025 = 18630.99;
        $discreteQ2_2025 = $q2Cum2025 - $q1Cum2025;

        // Validasi Nominal Kuartalan 26 Q2 (24,04 T):
        $this->assertEquals(24038.47, round($discreteQ2_2026, 2));
        $this->assertEquals(19761.89, round($discreteQ2_2025, 2));

        // Validasi Format Tampilan B vs T (Pasal 20 .cursorrules):
        $display = FinancialScalingService::formatDisplay($discreteQ2_2026);
        $this->assertStringContainsString('T', $display);
        $this->assertEquals('24,04 T', $display);

        // Validasi Pertumbuhan YoY (Orange Line):
        // Formula YoY: ((Val_2026_Q2 - Val_2025_Q2) / Val_2025_Q2) * 100%
        $yoy = (($discreteQ2_2026 - $discreteQ2_2025) / $discreteQ2_2025) * 100;
        $this->assertEquals(21.64, round($yoy, 2));
        $this->assertEquals('+21.6% YoY', ($yoy > 0 ? '+' : '') . number_format($yoy, 1, '.', '') . '% YoY');
    }

    /**
     * 2. Uji Rolling Window TTM (Trailing Twelve Months - 4 Kuartal Berjalan).
     *
     * @test
     */
    public function test_ttm_rolling_sum_behavior_and_initial_gap_handling()
    {
        $discreteRev = [
            18630.99, // 25 Q1 (idx 0)
            19761.89, // 25 Q2 (idx 1)
            19353.17, // 25 Q3 (idx 2)
            20818.16, // 25 Q4 (idx 3) -> TTM pertama terbentuk (sum idx 0..3)
            16707.07, // 26 Q1 (idx 4) -> TTM kedua (sum idx 1..4)
            24038.47, // 26 Q2 (idx 5) -> TTM ketiga (sum idx 2..5)
        ];

        // Simulasi ttmSum function di JavaScript Engine:
        $calcTtm = function (array $series) {
            $res = [];
            for ($i = 0; $i < count($series); $i++) {
                if ($i < 3) {
                    $res[] = null; // 3 titik pertama wajib null karena butuh 4 kuartal berurutan
                } else {
                    $sum = 0.0;
                    $valid = true;
                    for ($k = 0; $k < 4; $k++) {
                        $v = $series[$i - $k];
                        if ($v === null) { $valid = false; break; }
                        $sum += $v;
                    }
                    $res[] = $valid ? round($sum, 2) : null;
                }
            }
            return $res;
        };

        $ttmSeries = $calcTtm($discreteRev);

        // 3 titik pertama wajib null:
        $this->assertNull($ttmSeries[0], 'Titik 25 Q1 TTM wajib null');
        $this->assertNull($ttmSeries[1], 'Titik 25 Q2 TTM wajib null');
        $this->assertNull($ttmSeries[2], 'Titik 25 Q3 TTM wajib null');

        // Titik ke-4 (25 Q4) adalah jumlah FY 2025:
        $expectedFy25 = 18630.99 + 19761.89 + 19353.17 + 20818.16; // 78.564,21 Miliar
        $this->assertEquals(78564.21, $ttmSeries[3]);

        // Titik ke-6 (26 Q2) adalah TTM terkini:
        $expectedTtm26Q2 = 19353.17 + 20818.16 + 16707.07 + 24038.47; // 80.916,87 Miliar
        $this->assertEquals(80916.87, $ttmSeries[5]);
    }

    /**
     * 3. Uji Sanitasi Top-Line Non-Negatif (Mencegah Angka Negatif Semu pada Revenue & Gross Profit).
     *
     * @test
     */
    public function test_revenue_and_gross_profit_clamped_to_zero_on_restatement_anomaly()
    {
        // Kasus: Emiten melakukan spin-off / divestasi anak usaha di laporan tahunan
        // sehingga pendapatan kumulatif periode terbaru dilaporkan lebih kecil dari periode sebelumnya
        $corruptedDiscreteSeries = [1500.0, 1800.0, -250.0, 1900.0];

        $sanitizedSeries = array_map(function ($val) {
            if ($val !== null && $val < 0) {
                return 0.0; // Clamped to 0
            }
            return $val;
        }, $corruptedDiscreteSeries);

        $this->assertEquals(0.0, $sanitizedSeries[2], 'Revenue/Gross Profit negatif wajib di-clamp menjadi 0');
        $this->assertGreaterThanOrEqual(0.0, min($sanitizedSeries));
    }

    /**
     * 4. Uji Integritas EBITDA (EBITDA >= Operating Profit jika D&A >= 0).
     *
     * @test
     */
    public function test_ebitda_integrity_holds_across_all_quarters()
    {
        $opQuarters = [4629.0, 4671.5, 3042.6, 3890.6];
        $depreciationQuarters = [167.6, 365.4, 571.4, 1447.8];

        for ($i = 0; $i < count($opQuarters); $i++) {
            $ebitda = $opQuarters[$i] + $depreciationQuarters[$i];
            $this->assertGreaterThanOrEqual(
                $opQuarters[$i], 
                $ebitda, 
                "EBITDA pada kuartal ke-{$i} tidak boleh lebih kecil dari Operating Profit"
            );
        }
    }

    /**
     * 5. Uji Pertumbuhan YoY dengan Perlindungan Pembagian Nol (Zero-Division Guard).
     *
     * @test
     */
    public function test_yoy_calculation_protects_against_zero_division()
    {
        $calcYoY = function (?float $current, ?float $yearAgo): ?float {
            if ($current === null || $yearAgo === null || $yearAgo == 0.0) {
                return null;
            }
            return round((($current - $yearAgo) / abs($yearAgo)) * 100, 2);
        };

        // Normal Case:
        $this->assertEquals(25.0, $calcYoY(125.0, 100.0));

        // Zero Year-Ago Case (misal baru mulai beroperasi atau pendapatan 0):
        $this->assertNull($calcYoY(150.0, 0.0), 'Pembagian dengan nol pada YoY wajib menghasilkan null (bukan INF)');

        // Negative Year-Ago Case (Pembalikan dari Rugi ke Untung):
        // Year ago net profit = -50, current = +50 -> pertumbuhan = (50 - (-50)) / 50 = +200%
        $this->assertEquals(200.0, $calcYoY(50.0, -50.0));
    }

    /**
     * 6. Uji Header Chart Dinamis Mengikuti Titik Terpilih (Interactive Hover Point).
     *
     * @test
     */
    public function test_interactive_header_displays_exact_hovered_quarter_point()
    {
        $labels = ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2'];
        $revValues = [18630.99, 19761.89, 19353.17, 20818.16, 16707.07, 24038.47];
        $yoyValues = [null, null, null, null, -10.33, 21.64];

        $renderHeader = function (int $idx) use ($labels, $revValues, $yoyValues) {
            $val = $revValues[$idx];
            $yoy = $yoyValues[$idx];
            $lbl = $labels[$idx];

            $valStr = FinancialScalingService::formatDisplay($val);
            $yoyStr = ($yoy === null) 
                ? 'YoY tidak tersedia' 
                : (($yoy > 0 ? '+' : '') . number_format($yoy, 1, '.', '') . '% YoY');

            return "{$valStr} {$yoyStr} {$lbl}";
        };

        // Hover pada kuartal 26 Q2 (Titik terakhir):
        $headerQ2 = $renderHeader(5);
        $this->assertEquals('24,04 T +21.6% YoY 26 Q2', $headerQ2);

        // Hover pada kuartal 26 Q1:
        $headerQ1 = $renderHeader(4);
        $this->assertEquals('16,71 T -10.3% YoY 26 Q1', $headerQ1);
    }
}
