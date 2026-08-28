<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\MasterStock;
use App\Models\OwnershipManualInput;
use App\Jobs\ProcessOwnershipCsvJob;

class OwnershipController extends Controller
{
    public function index()
    {
        $issuers = MasterStock::select('code', 'name')->orderBy('code')->get();
        $manualInputs = OwnershipManualInput::orderBy('updated_at', 'desc')->get();

        return Inertia::render('Admin/Ownership/Index', [
            'recentSnapshots' => DB::table('ownership_snapshots')
                                    ->orderBy('period_date', 'desc')
                                    ->take(10)
                                    ->get(),
            'issuers' => $issuers,
            'manualInputs' => $manualInputs,
        ]);
    }

    public function upload(Request $request)
    {
        set_time_limit(600);
        ini_set('memory_limit', '1024M');

        $fileRule = [
            'nullable',
            'file',
            'max:102400',
            function ($attribute, $value, $fail) {
                if ($value) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
                        $fail("File '{$value->getClientOriginalName()}' harus berformat .xlsx, .xls, atau .csv.");
                    }
                }
            }
        ];

        $request->validate([
            'date_current' => 'nullable|date',
            'file_daily_5pct' => 'nullable',
            'files_daily_5pct' => 'nullable|array|max:10',
            'files_daily_5pct.*' => $fileRule,
            'file_monthly_type' => $fileRule,
            'file_monthly_classification' => $fileRule,
            'file_monthly_1pct' => $fileRule,
        ]);

        $dailyFiles = [];
        if ($request->hasFile('files_daily_5pct')) {
            $dailyFiles = $request->file('files_daily_5pct');
        } elseif ($request->hasFile('file_daily_5pct')) {
            $dailyFiles = is_array($request->file('file_daily_5pct')) ? $request->file('file_daily_5pct') : [$request->file('file_daily_5pct')];
        }

        if (count($dailyFiles) > 10) {
            return back()->withErrors(['message' => 'Maksimal 10 file Harian (≥5%) yang dapat diunggah sekaligus.']);
        }

        $hasDaily = count($dailyFiles) > 0;
        $hasMonthlyType = $request->hasFile('file_monthly_type');
        $hasMonthlyClass = $request->hasFile('file_monthly_classification');
        $hasMonthly1pct = $request->hasFile('file_monthly_1pct');

        if (!$hasDaily && !$hasMonthlyType && !$hasMonthlyClass && !$hasMonthly1pct) {
            return back()->withErrors(['message' => 'Silakan unggah minimal satu file Excel.']);
        }

        try {
            $uploadedFileNames = [];
            $daily5pctPaths = [];

            if ($hasDaily) {
                foreach ($dailyFiles as $idx => $file) {
                    $timePrefix = time() . '_' . $idx;
                    $path = $file->storeAs('ownership_excel', 'daily_5pct_' . $timePrefix . '_' . $file->getClientOriginalName(), 'local');
                    $daily5pctPaths[] = $path;
                    $uploadedFileNames[] = 'Harian 5%: ' . $file->getClientOriginalName();
                }
            }

            $monthlyTypePath = $hasMonthlyType
                ? $request->file('file_monthly_type')->storeAs('ownership_excel', 'monthly_type_' . time() . '_' . $request->file('file_monthly_type')->getClientOriginalName(), 'local')
                : null;
            if ($hasMonthlyType) $uploadedFileNames[] = 'Tipe: ' . $request->file('file_monthly_type')->getClientOriginalName();

            $monthlyClassificationPath = $hasMonthlyClass
                ? $request->file('file_monthly_classification')->storeAs('ownership_excel', 'monthly_class_' . time() . '_' . $request->file('file_monthly_classification')->getClientOriginalName(), 'local')
                : null;
            if ($hasMonthlyClass) $uploadedFileNames[] = 'Klasifikasi: ' . $request->file('file_monthly_classification')->getClientOriginalName();

            $monthly1pctPath = $hasMonthly1pct
                ? $request->file('file_monthly_1pct')->storeAs('ownership_excel', 'monthly_1pct_' . time() . '_' . $request->file('file_monthly_1pct')->getClientOriginalName(), 'local')
                : null;
            if ($hasMonthly1pct) $uploadedFileNames[] = '1%: ' . $request->file('file_monthly_1pct')->getClientOriginalName();

            $hasMonthly = $hasMonthlyType || $hasMonthlyClass || $hasMonthly1pct;
            $snapshotType = ($hasDaily && $hasMonthly) ? 'Kombinasi' : ($hasMonthly ? 'Bulanan' : 'Harian (≥5%)');
            $filesSummary = implode(', ', $uploadedFileNames);

            $periodDate = $request->date_current ?: date('Y-m-d');

            // Store snapshot
            $snapshotId = DB::table('ownership_snapshots')->insertGetId([
                'period_date' => $periodDate,
                'snapshot_type' => $snapshotType,
                'files_summary' => $filesSummary,
                'file_path' => null, // Will be updated by the Job to point to JSON
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Dispatch job to process the Excel files in background
            $primaryDailyPath = count($daily5pctPaths) > 0 ? implode('|', $daily5pctPaths) : null;
            ProcessOwnershipCsvJob::dispatch($snapshotId, $primaryDailyPath, $monthlyTypePath, $monthlyClassificationPath, $monthly1pctPath);
            Log::info("ProcessOwnershipCsvJob Dispatched to Queue. Snapshot ID: $snapshotId, Daily files count: " . count($daily5pctPaths));

            return back()->with('success', ($hasDaily ? count($daily5pctPaths) . ' ' : '') . 'File Excel KSEI berhasil diunggah. Sistem sedang memproses data di latar belakang. Silakan refresh halaman dalam 1 menit.');
            
        } catch (\Exception $e) {
            Log::error("Error uploading ownership files: " . $e->getMessage());
            return back()->withErrors(['message' => 'Terjadi kesalahan saat mengunggah file: ' . $e->getMessage()]);
        }
    }

    public function destroy($id)
    {
        $snapshot = DB::table('ownership_snapshots')->find($id);
        if (!$snapshot) {
            return back()->withErrors(['message' => 'Snapshot tidak ditemukan.']);
        }
        
        DB::beginTransaction();
        try {
            DB::table('ownership_edges')->where('snapshot_id', $id)->delete();
            DB::table('ownership_changes')->where('snapshot_id', $id)->delete();
            DB::table('ownership_audits')->where('snapshot_id', $id)->delete();
            DB::table('ownership_snapshots')->where('id', $id)->delete();
            DB::commit();
            
            // Delete file
            if ($snapshot->file_path && file_exists(storage_path('app/' . $snapshot->file_path))) {
                @unlink(storage_path('app/' . $snapshot->file_path));
            } elseif ($snapshot->file_path && file_exists(storage_path('app/private/' . $snapshot->file_path))) {
                @unlink(storage_path('app/private/' . $snapshot->file_path));
            }
            
            return back()->with('success', 'Snapshot berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error deleting snapshot: " . $e->getMessage());
            return back()->withErrors(['message' => 'Gagal menghapus snapshot.']);
        }
    }

    public function storeManualInput(Request $request)
    {
        $request->validate([
            'ticker' => 'required|string|max:20',
            'ubo' => 'nullable|string|max:255',
            'ubo_pct' => 'nullable|numeric|min:0|max:100',
            'group_override' => 'nullable|string|max:255',
            'ubo_source' => 'nullable|string',
            'note' => 'nullable|string',
            'ubo_image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            'pdf_file' => 'nullable|file|mimes:pdf|max:20480',
        ]);

        $ticker = strtoupper(trim($request->ticker));
        $input = OwnershipManualInput::firstOrNew(['ticker' => $ticker]);

        $input->ubo = $request->ubo;
        $input->ubo_pct = $request->ubo_pct;
        $input->group_override = $request->group_override;
        $input->ubo_source = $request->ubo_source;
        $input->note = $request->note;

        if ($request->hasFile('ubo_image')) {
            if ($input->ubo_image_path) {
                Storage::disk('public')->delete($input->ubo_image_path);
            }
            $input->ubo_image_path = $request->file('ubo_image')->store('ownership_manual_inputs', 'public');
        }

        if ($request->hasFile('pdf_file')) {
            if ($input->pdf_path) {
                Storage::disk('public')->delete($input->pdf_path);
            }
            $input->pdf_path = $request->file('pdf_file')->store('ownership_manual_inputs/pdf', 'public');
            $input->pdf_name = $request->file('pdf_file')->getClientOriginalName();
        }

        $input->save();

        return back()->with('success', "Manual input override untuk {$ticker} berhasil disimpan.");
    }

    public function deleteManualInput($id)
    {
        $input = OwnershipManualInput::find($id);
        if (!$input) {
            return back()->withErrors(['message' => 'Data manual input tidak ditemukan.']);
        }

        if ($input->ubo_image_path) {
            Storage::disk('public')->delete($input->ubo_image_path);
        }
        if ($input->shareholder_image_path) {
            Storage::disk('public')->delete($input->shareholder_image_path);
        }
        if ($input->pdf_path) {
            Storage::disk('public')->delete($input->pdf_path);
        }

        $input->delete();

        return back()->with('success', 'Data manual override berhasil dihapus.');
    }

    public function importManualInputs(Request $request)
    {
        $request->validate([
            'json_file' => 'required|file|mimes:json,txt|max:5120',
        ]);

        try {
            $content = file_get_contents($request->file('json_file')->getRealPath());
            $data = json_decode($content, true);

            if (!is_array($data)) {
                return back()->withErrors(['message' => 'Format file JSON tidak valid.']);
            }

            $count = 0;
            foreach ($data as $key => $item) {
                $ticker = is_string($key) && str_starts_with($key, 'E:') ? substr($key, 2) : ($item['ticker'] ?? $key);
                if (!$ticker) continue;

                $ticker = strtoupper(trim($ticker));
                $input = OwnershipManualInput::firstOrNew(['ticker' => $ticker]);

                $input->ubo = $item['ubo'] ?? $input->ubo;
                $input->ubo_pct = isset($item['uboPct']) ? $item['uboPct'] : (isset($item['ubo_pct']) ? $item['ubo_pct'] : $input->ubo_pct);
                $input->group_override = $item['group'] ?? ($item['group_override'] ?? $input->group_override);
                $input->ubo_source = $item['uboSource'] ?? ($item['ubo_source'] ?? $input->ubo_source);
                $input->note = $item['note'] ?? $input->note;
                $input->save();

                $count++;
            }

            return back()->with('success', "Berhasil mengimpor {$count} data override manual.");
        } catch (\Exception $e) {
            return back()->withErrors(['message' => 'Gagal mengimpor file JSON: ' . $e->getMessage()]);
        }
    }

    public function getOwnershipData()
    {
        // Find latest valid snapshot whose file actually exists on disk
        $snapshots = DB::table('ownership_snapshots')
                        ->whereNotNull('file_path')
                        ->orderBy('period_date', 'desc')
                        ->orderBy('id', 'desc')
                        ->get();

        $latestSnapshot = null;
        foreach ($snapshots as $snap) {
            if ($snap->file_path && Storage::disk('public')->exists($snap->file_path)) {
                $latestSnapshot = $snap;
                break;
            }
        }

        if (!$latestSnapshot) {
            return response()->json([
                'stats' => [],
                'entities' => new \stdClass(),
                'edges' => [],
                'changes' => [],
                'audits' => new \stdClass(),
                'groups' => new \stdClass(),
                'shadow' => new \stdClass(),
                'institutions' => new \stdClass(),
                'govHoldings' => [],
                'investorSummaries' => new \stdClass(),
                'insiderData' => ['snapshots' => []],
                'monthlyData' => ['satu' => [], 'klas' => [], 'tipe' => []],
                'dbOverrides' => [],
            ]);
        }

        $snapshotId = $latestSnapshot->id;
        $cacheKey = "ownership_json_payload_{$snapshotId}";

        $payloadData = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($latestSnapshot) {
            $jsonContent = Storage::disk('public')->get($latestSnapshot->file_path);
            $data = json_decode($jsonContent, true) ?: [];

            if (!isset($data['insiderData'])) {
                $data['insiderData'] = ['snapshots' => []];
            }
            if (!isset($data['monthlyData'])) {
                $data['monthlyData'] = ['satu' => [], 'klas' => [], 'tipe' => []];
            }

            // Fetch DB Manual Inputs and map to dbOverrides for frontend sync
            $manualInputs = OwnershipManualInput::all();
            $dbOverrides = [];
            foreach ($manualInputs as $mi) {
                $key = 'E:' . $mi->ticker;
                $dbOverrides[$key] = [
                    'ticker' => $mi->ticker,
                    'ubo' => $mi->ubo,
                    'uboPct' => $mi->ubo_pct ? floatval($mi->ubo_pct) : null,
                    'group' => $mi->group_override,
                    'uboSource' => $mi->ubo_source,
                    'note' => $mi->note,
                    'chartImage' => $mi->ubo_image_path ? Storage::url($mi->ubo_image_path) : null,
                    'pdfFile' => $mi->pdf_path ? Storage::url($mi->pdf_path) : null,
                    'pdfName' => $mi->pdf_name,
                    'updatedAt' => $mi->updated_at ? $mi->updated_at->toISOString() : null,
                ];
            }

            $data['dbOverrides'] = $dbOverrides;
            $jsonString = json_encode($data);

            return [
                'raw' => $jsonString,
                'gzipped' => function_exists('gzencode') ? gzencode($jsonString, 6) : null
            ];
        });

        $acceptEncoding = request()->header('Accept-Encoding', '');

        if (str_contains($acceptEncoding, 'gzip') && !empty($payloadData['gzipped'])) {
            return response($payloadData['gzipped'], 200, [
                'Content-Type' => 'application/json',
                'Content-Encoding' => 'gzip',
                'Content-Length' => strlen($payloadData['gzipped']),
                'Cache-Control' => 'public, max-age=3600, stale-while-revalidate=86400',
            ]);
        }

        return response($payloadData['raw'], 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=3600, stale-while-revalidate=86400',
        ]);
    }
}
