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

        // Nama berkas dan sampulnya beda emiten: tidak ada yang bisa memastikan angkanya milik siapa, jadi tidak disimpan ke salah satunya.
        $sampul = strtoupper(trim((string) ($data['ticker_sampul'] ?? '')));
        if ($sampul !== '' && $sampul !== $ticker) {
            return ['status' => 'error', 'message' => "Nama berkasnya {$ticker}, tapi sampul di dalamnya {$sampul}. Tidak disimpan, cek lagi berkasnya."];
        }

        // Update sankey_data.json dinamis per PRD setiap upload XBRL FinancialStatement-*.xlsx
        $sankeyScript = base_path('scripts/sankey_data.py');
        if (file_exists($sankeyScript)) {
            $sankeyOut = public_path('js/sankey_data.json');
            $sankeyCmd = "python3 " . escapeshellarg($sankeyScript) . " " . escapeshellarg($sankeyOut) . " " . escapeshellarg($filePath) . " 2>/dev/null";
            @shell_exec($sankeyCmd);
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
        $targetCurrency = (str_contains($currencyRaw, 'usd') || str_contains($currencyRaw, 'dollar')) ? 'USD' : 'IDR';

        // Simpan nilai apa adanya sesuai mata uang pelaporan asli tanpa konversi kurs
        // Pembulatan filenya sudah dikalikan pembacanya. Dulu dolar di bawah 50 juta dikalikan seribu lagi, sehingga emiten kecil (KARW, SULI) kebesaran seribu kali.
        $cleanNominal = fn ($val) => $val === null ? null : round((float) $val, 2);

        $cfoClean = $cleanNominal($data['operating_cash_flow'] ?? null);
        $capexRawClean = $cleanNominal($data['capex'] ?? null);
        $capexClean = $capexRawClean !== null ? abs($capexRawClean) : null;
        $fcfClean = ($cfoClean !== null && $capexClean !== null) ? round($cfoClean - $capexClean, 2) : null;

        $now = now();
        $recordData = [
            'kode' => $ticker,
            'period_type' => 'Quarterly',
            'period' => $periodDate,
            'year' => $year,
            'quarter' => $quarter,
            'currency' => $targetCurrency,
            'unit' => 'full',
            'revenue' => $cleanNominal($data['revenue']),
            'gross_profit' => $cleanNominal($data['gross_profit']),
            'operating_profit' => $cleanNominal($data['operating_profit']),
            'selling_expenses' => $cleanNominal($data['selling_expenses'] ?? null),
            'general_admin_expenses' => $cleanNominal($data['general_admin_expenses'] ?? null),
            'other_operating_income' => $cleanNominal($data['other_operating_income'] ?? null),
            'other_operating_expenses' => $cleanNominal($data['other_operating_expenses'] ?? null),
            'interest_expense' => $cleanNominal($data['interest_expense'] ?? null),
            'finance_income' => $cleanNominal($data['finance_income'] ?? null),
            'finance_cost' => $cleanNominal($data['finance_cost'] ?? null),
            'share_profit_associate' => $cleanNominal($data['share_profit_associate'] ?? null),
            'share_profit_jv' => $cleanNominal($data['share_profit_jv'] ?? null),
            'final_tax_expense' => $cleanNominal($data['final_tax_expense'] ?? null),
            'other_non_operating_income' => $cleanNominal($data['other_non_operating_income'] ?? null),
            'other_non_operating_expense' => $cleanNominal($data['other_non_operating_expense'] ?? null),
            'depreciation' => $cleanNominal($data['depreciation'] ?? null),
            'depreciation_ppe' => $cleanNominal($data['depreciation_ppe'] ?? null),
            'depreciation_rou' => $cleanNominal($data['depreciation_rou'] ?? null),
            'amortization_intangible' => $cleanNominal($data['amortization_intangible'] ?? null),
            'da_total' => $cleanNominal($data['da_total'] ?? null),
            'ebitda' => $cleanNominal($data['ebitda'] ?? null),
            'ebitda_reported' => $cleanNominal($data['ebitda_reported'] ?? null),
            'profit_before_tax' => $cleanNominal($data['profit_before_tax'] ?? $data['operating_profit']),
            'net_profit' => $cleanNominal($data['net_profit']),
            'net_profit_parent' => $cleanNominal($data['net_profit_parent']),
            'eps' => isset($data['eps']) && $data['eps'] !== null ? (float)$data['eps'] : null,
            'total_assets' => $cleanNominal($data['total_assets']),
            'total_liabilities' => $cleanNominal($data['total_liabilities']),
            'total_equity' => $cleanNominal($data['total_equity']),
            'operating_cash_flow' => $cfoClean,
            'investing_cash_flow' => $cleanNominal($data['investing_cash_flow']),
            'financing_cash_flow' => $cleanNominal($data['financing_cash_flow']),
            'capex' => $capexClean,
            'free_cash_flow' => $fcfClean,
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
