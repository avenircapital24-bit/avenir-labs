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

        $now = now();
        $recordData = [
            'kode' => $ticker,
            'period_type' => 'Quarterly',
            'period' => $periodDate,
            'year' => $year,
            'quarter' => $quarter,
            'currency' => $data['currency'] ?? 'IDR',
            'unit' => 'full',
            'revenue' => $data['revenue'],
            'gross_profit' => $data['gross_profit'],
            'operating_profit' => $data['operating_profit'],
            'profit_before_tax' => $data['operating_profit'],
            'net_profit' => $data['net_profit'],
            'net_profit_parent' => $data['net_profit_parent'],
            'total_assets' => $data['total_assets'],
            'total_liabilities' => $data['total_liabilities'],
            'total_equity' => $data['total_equity'],
            'operating_cash_flow' => $data['operating_cash_flow'],
            'investing_cash_flow' => $data['investing_cash_flow'],
            'financing_cash_flow' => $data['financing_cash_flow'],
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
