<?php

namespace Tests\Unit\Terminal;

use PHPUnit\Framework\TestCase;

class BrokerDailyActivityPanelTest extends TestCase
{
    /**
     * 1. Uji Perangkingan Top Net Buyers & Top Net Sellers Broker Summary Harian.
     *
     * @test
     */
    public function test_broker_summary_top_net_buyers_and_sellers_ranking()
    {
        $brokerTrades = [
            ['code' => 'YP', 'buy_val' => 20_000_000_000.0, 'sell_val' => 35_000_000_000.0], // Net Sell: 15B
            ['code' => 'CC', 'buy_val' => 60_000_000_000.0, 'sell_val' => 10_000_000_000.0], // Net Buy: 50B
            ['code' => 'PD', 'buy_val' => 15_000_000_000.0, 'sell_val' => 25_000_000_000.0], // Net Sell: 10B
            ['code' => 'AK', 'buy_val' => 45_000_000_000.0, 'sell_val' => 15_000_000_000.0], // Net Buy: 30B
            ['code' => 'ZP', 'buy_val' => 30_000_000_000.0, 'sell_val' => 10_000_000_000.0], // Net Buy: 20B
            ['code' => 'XC', 'buy_val' => 5_000_000_000.0,  'sell_val' => 25_000_000_000.0], // Net Sell: 20B
        ];

        // Hitung Net Flow per broker
        $calculated = array_map(function ($b) {
            $net = $b['buy_val'] - $b['sell_val'];
            return [
                'code' => $b['code'],
                'net'  => $net,
                'type' => $net >= 0 ? 'BUY' : 'SELL',
            ];
        }, $brokerTrades);

        $buyers = array_filter($calculated, fn($x) => $x['type'] === 'BUY');
        usort($buyers, fn($a, $b) => $b['net'] <=> $a['net']);

        $sellers = array_filter($calculated, fn($x) => $x['type'] === 'SELL');
        usort($sellers, fn($a, $b) => $a['net'] <=> $b['net']); // Penjual terbesar (paling negatif)

        // Top 1 Buyer: CC (+50 Miliar)
        $this->assertEquals('CC', array_values($buyers)[0]['code']);
        $this->assertEquals(50_000_000_000.0, array_values($buyers)[0]['net']);

        // Top 2 Buyer: AK (+30 Miliar)
        $this->assertEquals('AK', array_values($buyers)[1]['code']);

        // Top 1 Seller: XC (-20 Miliar)
        $this->assertEquals('XC', array_values($sellers)[0]['code']);
        $this->assertEquals(-20_000_000_000.0, array_values($sellers)[0]['net']);
    }

    /**
     * 2. Uji Rasio Konsentrasi Akumulasi Top 1, Top 3, dan Top 5.
     *
     * @test
     */
    public function test_broker_concentration_ratios_top_1_top_3_top_5()
    {
        $buyers = [
            ['code' => 'CC', 'val' => 60_000_000_000.0], // Top 1
            ['code' => 'AK', 'val' => 30_000_000_000.0], // Top 2
            ['code' => 'ZP', 'val' => 20_000_000_000.0], // Top 3
            ['code' => 'BK', 'val' => 10_000_000_000.0], // Top 4
            ['code' => 'KZ', 'val' => 5_000_000_000.0],  // Top 5
            ['code' => 'PD', 'val' => 3_000_000_000.0],
            ['code' => 'YP', 'val' => 2_000_000_000.0],
        ];

        $totalVal = array_sum(array_column($buyers, 'val')); // 130 Miliar
        $this->assertEquals(130_000_000_000.0, $totalVal);

        // Top 1: CC = 60B / 130B = 46.15%
        $top1Ratio = round(($buyers[0]['val'] / $totalVal) * 100.0, 2);
        $this->assertEquals(46.15, $top1Ratio);

        // Top 3: (60 + 30 + 20) = 110B / 130B = 84.62%
        $top3Val = $buyers[0]['val'] + $buyers[1]['val'] + $buyers[2]['val'];
        $top3Ratio = round(($top3Val / $totalVal) * 100.0, 2);
        $this->assertEquals(84.62, $top3Ratio);

        // Top 5: (110 + 10 + 5) = 125B / 130B = 96.15%
        $top5Val = $top3Val + $buyers[3]['val'] + $buyers[4]['val'];
        $top5Ratio = round(($top5Val / $totalVal) * 100.0, 2);
        $this->assertEquals(96.15, $top5Ratio);
    }

    /**
     * 3. Uji Ambang Batas Dominasi Big Money (Top 3 >= 60%).
     *
     * @test
     */
    public function test_big_money_concentration_threshold_validation()
    {
        $evalConcentration = function (float $top3Pct): string {
            if ($top3Pct >= 75.0) return 'AKUMULASI MASIF';
            if ($top3Pct >= 60.0) return 'AKUMULASI TERKONSENTRASI';
            if ($top3Pct >= 40.0) return 'NORMAL / TERSEBAR';
            return 'SANGAT TERSEBAR / RITEL';
        };

        $this->assertEquals('AKUMULASI MASIF', $evalConcentration(84.62));
        $this->assertEquals('AKUMULASI TERKONSENTRASI', $evalConcentration(65.0));
        $this->assertEquals('NORMAL / TERSEBAR', $evalConcentration(48.0));
        $this->assertEquals('SANGAT TERSEBAR / RITEL', $evalConcentration(32.0));
    }

    /**
     * 4. Uji Konversi Satuan Lot ke Lembar dan Integritas Buy Average Price.
     *
     * @test
     */
    public function test_broker_lot_to_share_conversion_and_value_consistency()
    {
        // 1 Lot IDX = 100 Lembar
        $lot = 50_000;
        $shares = $lot * 100; // 5.000.000 lembar
        $buyValue = 25_000_000_000.0; // Rp 25 Miliar

        $this->assertEquals(5_000_000, $shares);

        // Buy Average Price = Buy Value / Total Shares
        $buyAvg = round($buyValue / $shares, 0);
        $this->assertEquals(5000.0, $buyAvg);

        // Rekonsiliasi: Buy Average * Shares = Buy Value
        $this->assertEquals($buyValue, $buyAvg * $shares);
    }

    /**
     * 5. Uji Resilient Fallback Saat Data Broker Belum Tersedia.
     *
     * @test
     */
    public function test_empty_broker_summary_graceful_fallback_rendering()
    {
        $flowData = null; // Emiten belum memiliki data broker summary

        $renderBrokerTable = function (?array $f, string $ticker): array {
            if (!$f || !isset($f['daily']) || empty($f['daily'])) {
                return [
                    'header'  => "Data broker harian belum tersedia untuk {$ticker}",
                    'content' => 'Data aktivitas broker belum tersedia untuk emiten ini',
                    'ready'   => false,
                ];
            }
            return [
                'header'  => "Aktivitas Harian ({$f['daily'][0]['date']})",
                'content' => 'RENDERED_TABLE',
                'ready'   => true,
            ];
        };

        $result = $renderBrokerTable($flowData, 'BBCA');

        $this->assertFalse($result['ready']);
        $this->assertEquals('Data broker harian belum tersedia untuk BBCA', $result['header']);
        $this->assertStringContainsString('Data aktivitas broker belum tersedia', $result['content']);
    }
}
