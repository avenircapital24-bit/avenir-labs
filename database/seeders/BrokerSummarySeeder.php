<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\BrokerSummary;

class BrokerSummarySeeder extends Seeder
{
    public function run(): void
    {
        $ticker = 'ACES';
        $date = '2026-09-15';

        $records = [
            // Buyers
            ['broker_code' => 'KZ', 'buy_value' => 1500000000, 'buy_lot' => 43800, 'buy_freq' => 365, 'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'BR', 'buy_value' => 1400000000, 'buy_lot' => 40000, 'buy_freq' => 195, 'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'ZP', 'buy_value' => 585500000,  'buy_lot' => 16600, 'buy_freq' => 258, 'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'AK', 'buy_value' => 503000000,  'buy_lot' => 14300, 'buy_freq' => 29,  'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'TP', 'buy_value' => 475500000,  'buy_lot' => 13400, 'buy_freq' => 82,  'buy_avg' => 354, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'CC', 'buy_value' => 323700000,  'buy_lot' => 9200,  'buy_freq' => 112, 'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'YB', 'buy_value' => 132600000,  'buy_lot' => 3800,  'buy_freq' => 15,  'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'NI', 'buy_value' => 94300000,   'buy_lot' => 2700,  'buy_freq' => 36,  'buy_avg' => 353, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'YU', 'buy_value' => 70300000,   'buy_lot' => 2000,  'buy_freq' => 2,   'buy_avg' => 352, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],
            ['broker_code' => 'PD', 'buy_value' => 53400000,   'buy_lot' => 1500,  'buy_freq' => 47,  'buy_avg' => 352, 'sell_value' => 0, 'sell_lot' => 0, 'sell_freq' => 0, 'sell_avg' => null],

            // Sellers
            ['broker_code' => 'BK', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 2200000000, 'sell_lot' => 62000, 'sell_freq' => 300, 'sell_avg' => 355],
            ['broker_code' => 'BB', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 2000000000, 'sell_lot' => 57600, 'sell_freq' => 250, 'sell_avg' => 354],
            ['broker_code' => 'YP', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 477600000,  'sell_lot' => 13400, 'sell_freq' => 150, 'sell_avg' => 354],
            ['broker_code' => 'DH', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 174900000,  'sell_lot' => 4900,  'sell_freq' => 60,  'sell_avg' => 354],
            ['broker_code' => 'XL', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 130800000,  'sell_lot' => 3700,  'sell_freq' => 50,  'sell_avg' => 354],
            ['broker_code' => 'CP', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 92800000,   'sell_lot' => 2600,  'sell_freq' => 40,  'sell_avg' => 354],
            ['broker_code' => 'XA', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 70400000,   'sell_lot' => 2000,  'sell_freq' => 30,  'sell_avg' => 354],
            ['broker_code' => 'KK', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 23900000,   'sell_lot' => 684,   'sell_freq' => 20,  'sell_avg' => 354],
            ['broker_code' => 'RO', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 17700000,   'sell_lot' => 497,   'sell_freq' => 15,  'sell_avg' => 354],
            ['broker_code' => 'DR', 'buy_value' => 0, 'buy_lot' => 0, 'buy_freq' => 0, 'buy_avg' => null, 'sell_value' => 14400000,   'sell_lot' => 409,   'sell_freq' => 10,  'sell_avg' => 354],
        ];

        foreach ($records as $r) {
            BrokerSummary::updateOrCreate(
                [
                    'kode' => $ticker,
                    'date' => $date,
                    'broker_code' => $r['broker_code'],
                ],
                $r
            );
        }
    }
}
