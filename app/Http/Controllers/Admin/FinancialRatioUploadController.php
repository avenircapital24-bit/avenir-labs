<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinancialRatioUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class FinancialRatioUploadController extends Controller
{
    public function index(Request $request)
    {
        $query = FinancialRatioUpload::with('user')->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('filename', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhere('upload_type', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $uploads = $query->paginate(10)->withQueryString();

        $stats = [
            'total_uploads'  => FinancialRatioUpload::count(),
            'total_records'  => FinancialRatioUpload::where('status', 'completed')->sum('total_records'),
            'total_emitens'  => DB::table('emiten_financials')->distinct('kode')->count('kode'),
        ];

        return Inertia::render('Admin/FinancialRatios/Index', [
            'uploads' => $uploads,
            'stats'   => $stats,
            'filters' => $request->only('search', 'status'),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'files'       => 'required|array',
            'files.*'     => [
                'required',
                'file',
                'max:51200',
                function ($attribute, $value, $fail) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
                        $fail("File '{$value->getClientOriginalName()}' harus berformat .xlsx, .xls, atau .csv.");
                    }
                }
            ],
            'upload_type' => 'nullable|string|in:financial_ratios,industry_ratios',
        ]);

        $files = $request->file('files');
        $uploadTypeInput = $request->input('upload_type', 'financial_ratios');
        $processedCount = 0;
        $failedFiles = [];

        foreach ($files as $file) {
            $filename = $file->getClientOriginalName();
            $path = $file->store('financial-ratios-uploads', 'local');
            $fullPath = Storage::disk('local')->path($path);

            $upload = FinancialRatioUpload::create([
                'user_id'     => auth()->id(),
                'filename'    => $filename,
                'file_path'   => $path,
                'upload_type' => $uploadTypeInput,
                'status'      => 'processing',
            ]);

            try {
                $scriptPath = base_path('scripts/import_financial_ratios.py');
                $cmd = "python3 -W ignore " . escapeshellarg($scriptPath) . " " . escapeshellarg($fullPath) . " " . escapeshellarg($uploadTypeInput);
                $output = shell_exec($cmd . ' 2>&1');

                if (!$output) {
                    throw new \Exception('Python script returned empty output.');
                }

                $jsonStart = strpos($output, '{');
                $jsonEnd = strrpos($output, '}');
                if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd >= $jsonStart) {
                    $cleanJson = substr($output, $jsonStart, $jsonEnd - $jsonStart + 1);
                    $res = json_decode($cleanJson, true);
                } else {
                    $res = json_decode($output, true);
                }

                if (!$res || ($res['status'] ?? '') !== 'success') {
                    throw new \Exception('Parse error: ' . ($res['message'] ?? substr($output, 0, 300)));
                }

                $records = $res['records'] ?? [];
                $actualType = $res['upload_type'] ?? $uploadTypeInput;
                $now = now();
                $upserted = 0;

                if ($actualType === 'industry_ratios') {
                    foreach ($records as $r) {
                        if (!empty($r['sector'])) {
                            DB::table('industry_financial_ratios')->updateOrInsert(
                                ['sector' => $r['sector']],
                                [
                                    'avg_eps'    => $r['avg_eps'],
                                    'avg_bvps'   => $r['avg_bvps'],
                                    'avg_per'    => $r['avg_per'],
                                    'avg_pbv'    => $r['avg_pbv'],
                                    'avg_der'    => $r['avg_der'],
                                    'updated_at' => $now,
                                ]
                            );
                            DB::table('master_stocks')
                                ->where('sector', $r['sector'])
                                ->orWhere('sub_industry', $r['sector'])
                                ->update([
                                    'avg_eps'    => $r['avg_eps'],
                                    'avg_bvps'   => $r['avg_bvps'],
                                    'avg_per'    => $r['avg_per'],
                                    'avg_pbv'    => $r['avg_pbv'],
                                    'avg_der'    => $r['avg_der'],
                                    'updated_at' => $now,
                                ]);
                            $upserted++;
                        }
                    }
                } else {
                    $chunks = array_chunk($records, 150);
                    foreach ($chunks as $chunk) {
                        foreach ($chunk as $r) {
                            // 1. Update master_stocks
                            $masterUpdate = [
                                'name'              => $r['name'],
                                'sector'            => $r['sector'],
                                'sub_industry_code' => $r['sub_industry_code'],
                                'sub_industry'      => $r['sub_industry'],
                                'is_sharia'         => $r['is_sharia'],
                                'fs_date'           => $r['fs_date'],
                                'fiscal_year_end'   => $r['fiscal_year_end'],
                                'updated_at'        => $now,
                            ];
                            if (isset($r['eps']) && $r['eps'] !== null) $masterUpdate['eps'] = $r['eps'];
                            if (isset($r['bvps']) && $r['bvps'] !== null) $masterUpdate['book_value'] = $r['bvps'];
                            if (isset($r['roe']) && $r['roe'] !== null) $masterUpdate['roe'] = $r['roe'];

                            DB::table('master_stocks')->updateOrInsert(
                                ['code' => $r['code']],
                                $masterUpdate
                            );

                            // 2. Upsert into emiten_financials
                            DB::table('emiten_financials')->updateOrInsert(
                                [
                                    'kode'        => $r['code'],
                                    'year'        => 2026,
                                    'period_type' => 'Quarterly',
                                    'period'      => 'Q1',
                                ],
                                [
                                    'quarter'           => 'Q1',
                                    'total_assets'      => $r['total_assets'],
                                    'total_liabilities' => $r['total_liabilities'],
                                    'total_equity'      => $r['total_equity'],
                                    'revenue'           => $r['revenue'],
                                    'operating_profit'  => $r['ebt'] ?? null,
                                    'net_profit'        => $r['net_profit'],
                                    'net_profit_parent' => $r['net_profit_parent'],
                                    'eps'               => $r['eps'],
                                    'bvps'              => $r['bvps'],
                                    'payout_ratio'      => null,
                                    'validation_status' => 'Validated',
                                    'updated_at'        => $now,
                                ]
                            );
                            $upserted++;
                        }
                    }
                }

                $upload->update([
                    'status'        => 'completed',
                    'upload_type'   => $actualType,
                    'total_records' => $upserted,
                    'log_message'   => "Berhasil memproses {$upserted} record data rasio keuangan.",
                ]);

                $processedCount++;
            } catch (\Exception $e) {
                Log::error("Financial ratios upload error for {$filename}: " . $e->getMessage());
                $upload->update([
                    'status'      => 'failed',
                    'log_message' => $e->getMessage(),
                ]);
                $failedFiles[] = $filename . ' (' . $e->getMessage() . ')';
            }
        }

        // Rebuild Avenir Terminal dataset automatically if uploads succeeded
        if ($processedCount > 0) {
            try {
                \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
            } catch (\Exception $ex) {
                Log::warning("Failed to automatically rebuild terminal data: " . $ex->getMessage());
            }
        }

        if (count($failedFiles) > 0) {
            return back()->with('success', "{$processedCount} file berhasil diproses. " . count($failedFiles) . " file gagal: " . implode('; ', $failedFiles));
        }

        return back()->with('success', "{$processedCount} file rasio keuangan berhasil diunggah dan di-import ke database.");
    }

    public function destroy($id)
    {
        $upload = FinancialRatioUpload::findOrFail($id);

        if (Storage::disk('local')->exists($upload->file_path)) {
            Storage::disk('local')->delete($upload->file_path);
        }

        $upload->delete();

        return back()->with('success', 'Riwayat upload rasio keuangan berhasil dihapus.');
    }
}
