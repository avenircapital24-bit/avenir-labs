<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FixMaterialFinancialAnomaliesCommand extends Command
{
    protected $signature = 'financials:fix-anomalies {--dry-run : Simulasi tanpa menyimpan perubahan ke database}';
    protected $description = 'Memperbaiki skala data keuangan pada 8 emiten anomali material (GTBO, BOAT, TAMU, BBRM, PTIS, PTBA, ELSA, AKRA)';

    private array $numericColumns = [
        'revenue', 'gross_profit', 'operating_profit', 'selling_expenses',
        'general_admin_expenses', 'other_operating_income', 'other_operating_expenses',
        'ebitda', 'ebitda_reported', 'profit_before_tax', 'interest_expense',
        'finance_income', 'finance_cost', 'share_profit_associate', 'share_profit_jv',
        'final_tax_expense', 'other_non_operating_income', 'other_non_operating_expense',
        'depreciation', 'depreciation_ppe', 'depreciation_rou', 'amortization_intangible',
        'depletion', 'da_total', 'net_profit', 'net_profit_parent', 'total_assets',
        'cash_and_equivalents', 'receivables', 'inventory', 'current_assets',
        'non_current_assets', 'total_liabilities', 'short_term_liabilities',
        'long_term_liabilities', 'interest_bearing_debt', 'total_equity',
        'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow',
        'capex', 'free_cash_flow'
    ];

    public function handle(): int
    {
        $dryRun = (bool)$this->option('dry-run');
        $this->info($dryRun ? "=== SIMULASI PERBAIKAN ANOMALI (DRY-RUN) ===" : "=== MENJALANKAN PERBAIKAN ANOMALI MATERIAL ===");

        $targets = [
            [
                'ticker' => 'GTBO',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 1e13; // > 10 Triliun terkalikan 1.000.000x
                },
                'multiplier' => 1e-6,
                'desc' => 'Bagi 1.000.000 (Triliun -> Miliar)'
            ],
            [
                'ticker' => 'BOAT',
                'condition' => function ($row) {
                    return (float)$row->net_profit > 1e12; // > 1 Triliun terkalikan 1.000x
                },
                'multiplier' => 1e-3,
                'desc' => 'Bagi 1.000 (Triliun -> Miliar)'
            ],
            [
                'ticker' => 'TAMU',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 1e12; // > 1 Triliun terkalikan 1.000x
                },
                'multiplier' => 1e-3,
                'desc' => 'Bagi 1.000 (Triliun -> Miliar)'
            ],
            [
                'ticker' => 'BBRM',
                'condition' => function ($row) {
                    return (float)$row->net_profit > 1e13; // > 10 Triliun terkalikan 1.000x
                },
                'multiplier' => 1e-3,
                'desc' => 'Bagi 1.000 (Triliun -> Miliar)'
            ],
            [
                'ticker' => 'PTIS',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 1e11; // > 100 Miliar terkalikan 1.000x
                },
                'multiplier' => 1e-3,
                'desc' => 'Bagi 1.000 (Miliar -> Juta)'
            ],
            [
                'ticker' => 'PTBA',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 0 && abs((float)$row->net_profit) < 5e7; // Mentah jutaan IDR
                },
                'multiplier' => 1e6,
                'desc' => 'Kali 1.000.000 (Jutaan IDR -> Satuan Penuh Rupiah)'
            ],
            [
                'ticker' => 'ELSA',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 0 && abs((float)$row->net_profit) < 1e7; // Mentah jutaan IDR
                },
                'multiplier' => 1e6,
                'desc' => 'Kali 1.000.000 (Jutaan IDR -> Satuan Penuh Rupiah)'
            ],
            [
                'ticker' => 'AKRA',
                'condition' => function ($row) {
                    return abs((float)$row->net_profit) > 0 && abs((float)$row->net_profit) < 1e10; // Mentah ribuan IDR
                },
                'multiplier' => 1e3,
                'desc' => 'Kali 1.000 (Ribuan IDR -> Satuan Penuh Rupiah)'
            ],
        ];

        $totalFixed = 0;

        foreach ($targets as $cfg) {
            $ticker = $cfg['ticker'];
            $rows = DB::table('emiten_financials')
                ->where('kode', $ticker)
                ->orderBy('year', 'desc')
                ->orderBy('quarter', 'desc')
                ->get();

            $this->line("Memeriksa {$ticker} ({$rows->count()} baris)...");

            foreach ($rows as $row) {
                if ($cfg['condition']($row)) {
                    $mult = $cfg['multiplier'];
                    $oldProfit = (float)$row->net_profit;
                    $newProfit = $oldProfit * $mult;

                    $this->info(" -> [{$ticker} {$row->year} {$row->quarter}] ID {$row->id}: {$oldProfit} => {$newProfit} ({$cfg['desc']})");

                    $updates = [];
                    foreach ($this->numericColumns as $col) {
                        if ($row->$col !== null) {
                            $updates[$col] = round((float)$row->$col * $mult, 2);
                        }
                    }
                    $updates['updated_at'] = now();

                    if (!$dryRun) {
                        DB::table('emiten_financials')
                            ->where('id', $row->id)
                            ->update($updates);
                    }
                    $totalFixed++;
                }
            }
        }

        $this->info("Selesai! Total baris disesuaikan: {$totalFixed}");
        return self::SUCCESS;
    }
}

