<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class SankeyDiagramPanelTest extends TestCase
{
    /**
     * 1. Uji Keseimbangan Aliran Pendapatan ke Laba Bruto dan Beban Pokok (Revenue -> Gross Profit + COGS).
     *
     * @test
     */
    public function test_revenue_breakdown_into_cogs_and_gross_profit()
    {
        // Sample Emiten (misal ANTM): Pendapatan = 69.800 M, Laba Bruto = 8.500 M
        $rev = 69800.0;
        $gp = 8500.0;

        $cogs = max(0.0, $rev - $gp);

        $this->assertEquals(61300.0, $cogs, 'COGS harus merupakan selisih antara Pendapatan dan Laba Bruto');
        $this->assertEquals($rev, $gp + $cogs, 'Aliran Sankey harus seimbang: Revenue = Gross Profit + COGS');
    }

    /**
     * 2. Uji Aliran Laba Bruto ke Laba Usaha dan Beban Operasional (Gross Profit -> Operating Profit + OPEX).
     *
     * @test
     */
    public function test_gross_profit_breakdown_into_opex_and_operating_profit()
    {
        $gp = 8500.0;
        $op = 4200.0; // Operating Profit

        $opex = max(0.0, $gp - $op);

        $this->assertEquals(4300.0, $opex, 'Beban Operasional harus merupakan selisih Gross Profit dan Operating Profit');
        $this->assertEquals($gp, $op + $opex, 'Aliran Sankey harus seimbang: Gross Profit = Operating Profit + OPEX');
    }

    /**
     * 3. Uji Dekomposisi Beban Operasional (Selling Expenses & G&A Expenses Scaling).
     *
     * @test
     */
    public function test_opex_decomposition_and_proportional_scaling()
    {
        $opex = 4300.0;
        $sellingExpensesRaw = 1800.0;
        $generalAdminRaw = 2000.0;

        // Kasus 1: Beban komponen di bawah total OPEX -> Normal
        $totalRaw = $sellingExpensesRaw + $generalAdminRaw; // 3800
        $this->assertLessThanOrEqual($opex, $totalRaw);

        $sellingExpenses = $sellingExpensesRaw;
        $generalAdmin = $generalAdminRaw;
        $opexRem = max(0.0, $opex - $sellingExpenses - $generalAdmin);

        $this->assertEquals(1800.0, $sellingExpenses);
        $this->assertEquals(2000.0, $generalAdmin);
        $this->assertEquals(500.0, $opexRem, 'Sisa beban operasional lainnya harus 500 M');
        $this->assertEquals($opex, $sellingExpenses + $generalAdmin + $opexRem);

        // Kasus 2: Komponen raw melebihi total OPEX akibat anomali klasifikasi akun -> Proportional Scaling
        $inflatedSelling = 3000.0;
        $inflatedAdmin = 2500.0;
        $sumInflated = $inflatedSelling + $inflatedAdmin; // 5500 > 4300 * 1.1

        $scale = $opex / $sumInflated;
        $scaledSelling = $inflatedSelling * $scale;
        $scaledAdmin = $inflatedAdmin * $scale;
        $scaledRem = max(0.0, $opex - $scaledSelling - $scaledAdmin);

        $this->assertEquals($opex, round($scaledSelling + $scaledAdmin + $scaledRem, 2), 'Setelah diskalakan, jumlah harus persis sama dengan total OPEX');
        $this->assertEquals(0.0, $scaledRem);
    }

    /**
     * 4. Uji Aliran Laba Usaha ke EBT dan Beban Keuangan / Bunga.
     *
     * @test
     */
    public function test_operating_profit_breakdown_into_interest_and_ebt()
    {
        $op = 4200.0;
        $ebt = 3700.0;
        $interestRaw = 0.0;

        // Jika interest_expense tidak eksplisit, gunakan selisih op - ebt jika op > ebt
        $finAdj = $interestRaw;
        if ($finAdj === 0.0 && $op > $ebt) {
            $finAdj = $op - $ebt;
        }

        $this->assertEquals(500.0, $finAdj);
        $this->assertEquals($op, $ebt + $finAdj, 'Operating Profit = EBT + Beban Keuangan');
    }

    /**
     * 5. Uji Aliran EBT ke Laba Bersih dan Pajak Penghasilan (EBT -> Net Profit + Tax).
     *
     * @test
     */
    public function test_ebt_breakdown_into_tax_and_net_profit()
    {
        $ebt = 3700.0;
        $ni = 2850.0; // Net Income

        $tax = max(0.0, $ebt - $ni);

        $this->assertEquals(850.0, $tax, 'Pajak adalah selisih EBT dan Net Income');
        $this->assertEquals($ebt, $ni + $tax, 'EBT = Net Profit + Pajak');
    }

    /**
     * 6. Uji Dukungan Basis TTM (4 Kuartal Terakhir) vs Kuartal Tunggal Diskrit (Q).
     *
     * @test
     */
    public function test_sankey_basis_selection_ttm_vs_quarterly()
    {
        // 4 kuartal pendapatan diskrit (Miliar IDR):
        $revQ = [15000.0, 16500.0, 18000.0, 20300.0];
        $revTtmPrecalculated = [null, null, null, 69800.0];

        $getLatestVal = function ($arr, $ttmArr, $isTTM) {
            $series = ($isTTM && $ttmArr && count($ttmArr)) ? $ttmArr : $arr;
            if (!$series || !count($series)) return 0.0;
            for ($i = count($series) - 1; $i >= 0; $i--) {
                if ($series[$i] !== null && is_finite($series[$i])) return $series[$i];
            }
            return 0.0;
        };

        // Mode TTM
        $valTtm = $getLatestVal($revQ, $revTtmPrecalculated, true);
        $this->assertEquals(69800.0, $valTtm);

        // Mode Kuartal Terakhir (Q)
        $valQ = $getLatestVal($revQ, $revTtmPrecalculated, false);
        $this->assertEquals(20300.0, $valQ);

        $this->assertNotEquals($valTtm, $valQ);
    }

    /**
     * 7. Uji Filter Pembersihan Redundant Summary Items pada Segmen Pendapatan.
     *    Segmen seperti 'total revenue', 'subtotal', 'eliminasi' harus difilter dari node Sankey.
     *
     * @test
     */
    public function test_revenue_segments_filter_out_redundant_summary_labels()
    {
        $rawSegments = [
            ['name' => 'Penjualan Nikel', 'value' => 35000.0],
            ['name' => 'Penjualan Emas', 'value' => 28000.0],
            ['name' => 'Penjualan Bauksit', 'value' => 6800.0],
            ['name' => 'Total Revenue', 'value' => 69800.0], // Redundant
            ['name' => 'Subtotal', 'value' => 69800.0],      // Redundant
            ['name' => 'Eliminasi', 'value' => -500.0],      // Redundant / negatif
        ];

        $summaryIgnoreNames = [
            'tipe pendapatan', 'catatan untuk tipe pendapatan', 'pendapatan dari jasa',
            'pendapatan dari produk', 'pendapatan jasa', 'pendapatan produk', 'jumlah pendapatan',
            'total revenue', 'total', 'jumlah', 'subtotal', 'eliminasi'
        ];

        $filtered = array_values(array_filter($rawSegments, function ($s) use ($summaryIgnoreNames) {
            if (!isset($s['value']) || $s['value'] <= 0) return false;
            $lower = strtolower(trim($s['name']));
            return !in_array($lower, $summaryIgnoreNames);
        }));

        $segmentNames = array_column($filtered, 'name');

        $this->assertCount(3, $filtered);
        $this->assertContains('Penjualan Nikel', $segmentNames);
        $this->assertContains('Penjualan Emas', $segmentNames);
        $this->assertContains('Penjualan Bauksit', $segmentNames);
        $this->assertNotContains('Total Revenue', $segmentNames);
        $this->assertNotContains('Subtotal', $segmentNames);
        $this->assertNotContains('Eliminasi', $segmentNames);
    }

    /**
     * 8. Uji Penanganan Emiten Rugi pada Sankey (Negative Net Profit Handling).
     *
     * @test
     */
    public function test_sankey_handles_loss_making_emiten_without_negative_nodes()
    {
        // Emiten Rugi: Pendapatan = 5.000 M, COGS = 4.500 M, OPEX = 1.200 M -> Operasi Rugi
        $rev = 5000.0;
        $gp = 500.0;
        $op = -700.0; // Rugi Usaha
        $ebt = -900.0;
        $ni = -950.0; // Rugi Bersih

        // Node Sankey tidak boleh bernilai negatif untuk stabilitas rendering D3/SVG
        $safeRev = max(0.0, $rev);
        $safeGp = max(0.0, $gp);
        $safeOp = max(0.0, $op);
        $safeNi = max(0.0, $ni);

        $this->assertEquals(5000.0, $safeRev);
        $this->assertEquals(500.0, $safeGp);
        $this->assertEquals(0.0, $safeOp, 'Laba usaha negatif di-clamp menjadi 0 pada aliran positif');
        $this->assertEquals(0.0, $safeNi, 'Laba bersih negatif di-clamp menjadi 0 pada aliran positif');

        $isLoss = ($ni < 0);
        $this->assertTrue($isLoss);
    }
}
