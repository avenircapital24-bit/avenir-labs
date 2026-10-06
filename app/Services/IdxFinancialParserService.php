<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\MasterStock;
use App\Models\EmitenFinancial;

class IdxFinancialParserService
{
    /**
     * Parse an IDX XBRL Excel file (FinancialStatement-YYYY-Q-TICKER.xlsx)
     * and persist to emiten_financials database table.
     *
     * @param string $filePath Absolute path to the .xlsx file
     * @return array Resul status & metadata
     */
    public function parseAndStore(string $filePath, ?string $originalFilename = null): array
    {
        if (!file_exists($filePath)) {
            return ['status' => 'error', 'message' => "File not found: {$filePath}"];
        }

        $size = filesize($filePath);
        if ($size < 1024) {
            return [
                'status' => 'error',
                'message' => "File Excel corrupt / terpotong (ukuran file hanya {$size} bytes). Silakan download ulang file resmi dari website IDX."
            ];
        }

        $scriptPath = base_path('scripts/parse_idx_xbrl.py');
        if (!file_exists($scriptPath)) {
            return ['status' => 'error', 'message' => "Parser script not found: {$scriptPath}"];
        }

        $cmd = "python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($filePath) . ($originalFilename ? " " . escapeshellarg($originalFilename) : "");
        $output = shell_exec($cmd);

        if (empty($output)) {
            return ['status' => 'error', 'message' => 'Python script returned empty output.'];
        }

        $data = json_decode($output, true);
        if (!$data || isset($data['error'])) {
            return ['status' => 'error', 'message' => $data['error'] ?? 'Invalid JSON response from parser script.'];
        }

        $ticker = strtoupper(trim($data['ticker'] ?? ''));
        $year = (int)($data['year'] ?? 0);
        $quarter = strtoupper(trim($data['quarter'] ?? 'Q1'));

        if (empty($ticker) || $year <= 0) {
            return ['status' => 'error', 'message' => 'Missing valid ticker or year in parsed data.'];
        }

        // Map Quarter to last day date string YYYY-MM-DD
        $month = '03';
        if ($quarter === 'Q2') $month = '06';
        elseif ($quarter === 'Q3') $month = '09';
        elseif ($quarter === 'Q4') $month = '12';
        $day = ($month === '03' || $month === '12') ? '31' : '30';
        $periodDate = "{$year}-{$month}-{$day}";

        // Check if MasterStock exists, if not auto-create
        $stock = MasterStock::where('code', $ticker)->first();
        if (!$stock) {
            MasterStock::create([
                'code' => $ticker,
                'name' => "PT {$ticker} Tbk",
                'sector' => 'General',
                'sub_industry' => 'General',
            ]);
        }

        // Check if parser returned all null values (sheet prefix mismatch or unreadable format)
        if ($data['revenue'] === null && $data['total_assets'] === null && $data['total_equity'] === null && $data['net_profit'] === null) {
            return [
                'status' => 'error',
                'message' => "Gagal membaca data keuangan XBRL untuk emiten {$ticker} ({$year} {$quarter}): Tidak ada angka nominal yang berhasil terbaca dari sheet laporan."
            ];
        }

        $currencyRaw = strtolower((string)($data['currency'] ?? 'IDR'));
        $isUsd = str_contains($currencyRaw, 'usd') || str_contains($currencyRaw, 'dollar');
        $getUsdRate = function ($year) {
            $y = (int)$year;
            if ($y >= 2025) return 16000.0;
            if ($y === 2024) return 15800.0;
            if ($y === 2023) return 15400.0;
            if ($y === 2022) return 15000.0;
            return 14500.0;
        };
        $rate = $isUsd ? $getUsdRate($year) : 1.0;

        $toFullIdr = function ($val, $isAssetsOrRev = false) use ($isUsd, $rate, $data) {
            if ($val === null) return null;
            $f = (float)$val;
            if ($f == 0) return 0;
            if ($isUsd) {
                // Jika total_assets / revenue USD bernilai < 50.000.000, kemungkinan disajikan dalam Ribuan USD
                $refAssets = isset($data['total_assets']) ? abs((float)$data['total_assets']) : 0;
                if ($refAssets > 0 && $refAssets < 50000000) {
                    $f = $f * 1000.0;
                }
                return round($f * $rate);
            }
            return round($f);
        };

        $now = now();
        $recordData = [
            'kode' => $ticker,
            'period_type' => 'Quarterly',
            'period' => $periodDate,
            'year' => $year,
            'quarter' => $quarter,
            'currency' => 'IDR',
            'unit' => 'full',
            'revenue' => $toFullIdr($data['revenue']),
            'gross_profit' => $toFullIdr($data['gross_profit']),
            'operating_profit' => $toFullIdr($data['operating_profit']),
            'selling_expenses' => $toFullIdr($data['selling_expenses'] ?? null),
            'general_admin_expenses' => $toFullIdr($data['general_admin_expenses'] ?? null),
            'other_operating_income' => $toFullIdr($data['other_operating_income'] ?? null),
            'other_operating_expenses' => $toFullIdr($data['other_operating_expenses'] ?? null),
            'interest_expense' => $toFullIdr($data['interest_expense'] ?? null),
            'finance_income' => $toFullIdr($data['finance_income'] ?? null),
            'finance_cost' => $toFullIdr($data['finance_cost'] ?? null),
            'share_profit_associate' => $toFullIdr($data['share_profit_associate'] ?? null),
            'share_profit_jv' => $toFullIdr($data['share_profit_jv'] ?? null),
            'final_tax_expense' => $toFullIdr($data['final_tax_expense'] ?? null),
            'other_non_operating_income' => $toFullIdr($data['other_non_operating_income'] ?? null),
            'other_non_operating_expense' => $toFullIdr($data['other_non_operating_expense'] ?? null),
            'depreciation' => $toFullIdr($data['depreciation'] ?? null),
            'depreciation_ppe' => $toFullIdr($data['depreciation_ppe'] ?? null),
            'depreciation_rou' => $toFullIdr($data['depreciation_rou'] ?? null),
            'amortization_intangible' => $toFullIdr($data['amortization_intangible'] ?? null),
            'da_total' => $toFullIdr($data['da_total'] ?? null),
            'ebitda' => $toFullIdr($data['ebitda'] ?? null),
            'ebitda_reported' => $toFullIdr($data['ebitda_reported'] ?? null),
            'profit_before_tax' => $toFullIdr($data['profit_before_tax'] ?? $data['operating_profit']),
            'net_profit' => $toFullIdr($data['net_profit']),
            'net_profit_parent' => $toFullIdr($data['net_profit_parent']),
            'eps' => isset($data['eps']) && $data['eps'] !== null ? round((float)$data['eps'] * ($isUsd ? $rate : 1.0), 2) : null,
            'total_assets' => $toFullIdr($data['total_assets']),
            'total_liabilities' => $toFullIdr($data['total_liabilities']),
            'total_equity' => $toFullIdr($data['total_equity']),
            'operating_cash_flow' => $toFullIdr($data['operating_cash_flow']),
            'investing_cash_flow' => $toFullIdr($data['investing_cash_flow']),
            'financing_cash_flow' => $toFullIdr($data['financing_cash_flow']),
            'rev_segments' => isset($data['rev_segments']) ? json_encode($data['rev_segments']) : null,
            'validation_status' => 'Validated',
            'data_source'       => 'excel',
            'updated_at' => $now,
        ];

        DB::table('emiten_financials')->updateOrInsert(
            [
                'kode' => $ticker,
                'period_type' => 'Quarterly',
                'year' => $year,
                'quarter' => $quarter,
            ],
            $recordData
        );

        Log::info("IdxFinancialParserService: Successfully stored financial statement for {$ticker} {$year} {$quarter}");

        return [
            'status' => 'success',
            'ticker' => $ticker,
            'year' => $year,
            'quarter' => $quarter,
            'data' => $data,
        ];
    }
}
