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
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $type = trim((string) $request->query('type', 'all'));

        $countsRaw = DB::table('ownership_snapshots')
            ->select('snapshot_type', DB::raw('COUNT(*) as total'))
            ->groupBy('snapshot_type')
            ->pluck('total', 'snapshot_type')
            ->toArray();

        $count1Pct = (int) DB::table('ownership_snapshots')
            ->where(function ($q) {
                $q->where('snapshot_type', 'Bulanan (1%)')
                  ->orWhere('files_summary', 'LIKE', '%1%:%')
                  ->orWhere('files_summary', 'LIKE', '%satu-persen%');
            })
            ->count();

        $countRegistrasi = (int) DB::table('ownership_snapshots')
            ->where(function ($q) {
                $q->where('snapshot_type', 'Registrasi')
                  ->orWhere('snapshot_type', 'Laporan Registrasi')
                  ->orWhere('files_summary', 'LIKE', '%registrasi%')
                  ->orWhere('files_summary', 'LIKE', '%LBRE%')
                  ->orWhere('files_summary', 'LIKE', '%d5cd4b194a%')
                  ->orWhere('files_summary', 'LIKE', '%Perubahan_Struktur%');
            })
            ->count();

        $countKonglo = (int) DB::table('ownership_snapshots')
            ->where('snapshot_type', 'Master Konglo')
            ->count();

        $snapshotCounts = [
            'all' => array_sum($countsRaw),
            'Harian (≥5%)' => (int) ($countsRaw['Harian (≥5%)'] ?? 0),
            'Bulanan (1%)' => $count1Pct,
            'Bulanan' => (int) ($countsRaw['Bulanan'] ?? 0),
            'Registrasi' => $countRegistrasi,
            'Laporan IDX (PDF)' => (int) ($countsRaw['Laporan IDX (PDF)'] ?? 0),
            'Master Konglo' => $countKonglo,
            'Kombinasi' => (int) ($countsRaw['Kombinasi'] ?? 0),
        ];

        $query = DB::table('ownership_snapshots');
        if ($type === 'Bulanan (1%)') {
            $query->where(function ($q) {
                $q->where('snapshot_type', 'Bulanan (1%)')
                  ->orWhere('files_summary', 'LIKE', '%1%:%')
                  ->orWhere('files_summary', 'LIKE', '%satu-persen%');
            });
        } elseif ($type === 'Registrasi') {
            $query->where(function ($q) {
                $q->where('snapshot_type', 'Registrasi')
                  ->orWhere('snapshot_type', 'Laporan Registrasi')
                  ->orWhere('files_summary', 'LIKE', '%registrasi%')
                  ->orWhere('files_summary', 'LIKE', '%LBRE%')
                  ->orWhere('files_summary', 'LIKE', '%d5cd4b194a%')
                  ->orWhere('files_summary', 'LIKE', '%Perubahan_Struktur%');
            });
        } elseif ($type !== '' && $type !== 'all') {
            $query->where('snapshot_type', $type);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('files_summary', 'LIKE', "%{$search}%")
                  ->orWhere('period_date', 'LIKE', "%{$search}%");
            });
        }

        $recentSnapshots = $query
            ->orderBy('period_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        $issuers = MasterStock::select('code', 'name')->orderBy('code')->get();
        $manualInputs = OwnershipManualInput::orderBy('updated_at', 'desc')->get();

        $kongloExcelPath = storage_path('app/private/ownership_excel/Master_Konglomerasi.xlsx');
        $kongloJsonPath = storage_path('app/public/ownership_data/avenir_konglo.json');
        $kongloMeta = null;
        if (is_file($kongloJsonPath)) {
            $kj = @json_decode((string) @file_get_contents($kongloJsonPath), true);
            $kongloMeta = [
                'hasExcel' => is_file($kongloExcelPath),
                'updatedAt' => $kj['updatedAt'] ?? date('Y-m-d H:i:s', (int) @filemtime($kongloJsonPath)),
                'groupCount' => (int) ($kj['groupCount'] ?? 0),
                'rowCount' => (int) ($kj['rowCount'] ?? 0),
                'sourceFile' => $kj['sourceFile'] ?? 'Master_Konglomerasi.xlsx',
            ];
        } elseif (is_file($kongloExcelPath)) {
            $kongloMeta = [
                'hasExcel' => true,
                'updatedAt' => date('Y-m-d H:i:s', (int) @filemtime($kongloExcelPath)),
                'groupCount' => 0,
                'rowCount' => 0,
                'sourceFile' => 'Master_Konglomerasi.xlsx',
            ];
        }

        $lbreMonths = [];
        $lbreYears = ['2025', '2026'];
        $lbrePath = Storage::disk('public')->path('ownership_data/lbre_data.json');
        if (file_exists($lbrePath)) {
            $decodedLbre = json_decode((string) file_get_contents($lbrePath), true);
            if (is_array($decodedLbre)) {
                foreach ($decodedLbre as $ym => $tickersMap) {
                    if (!preg_match('/^(\d{4})-(\d{2})$/', (string) $ym, $m) || !is_array($tickersMap)) {
                        continue;
                    }
                    foreach ($tickersMap as $ticker => $rec) {
                        $targetYms = [];
                        if (is_array($rec) && !empty($rec['sent_months']) && is_array($rec['sent_months'])) {
                            foreach ($rec['sent_months'] as $smItem) {
                                if (preg_match('/^(\d{4})-(\d{2})$/', (string) $smItem)) {
                                    $targetYms[] = (string) $smItem;
                                }
                            }
                        }
                        if (empty($targetYms)) {
                            $targetYm = (string) $ym;
                            $sent = is_array($rec) ? trim((string) ($rec['sent'] ?? '')) : '';
                            if ($sent !== '') {
                                if (preg_match('/^\d{2}[-\/](\d{2})[-\/](\d{4})/', $sent, $sm)) {
                                    $targetYm = "{$sm[2]}-{$sm[1]}";
                                } elseif (preg_match('/^(\d{4})[-\/](\d{2})[-\/]\d{2}/', $sent, $sm)) {
                                    $targetYm = "{$sm[1]}-{$sm[2]}";
                                }
                            }
                            $targetYms[] = $targetYm;
                        }
                        foreach ($targetYms as $targetYm) {
                            if (preg_match('/^(\d{4})-(\d{2})$/', $targetYm, $tm)) {
                                if (!in_array($tm[1], $lbreYears, true)) {
                                    $lbreYears[] = $tm[1];
                                }
                                $lbreMonths[$targetYm][$ticker] = true;
                            }
                        }
                    }
                }
                foreach ($lbreMonths as $k => $map) {
                    $lbreMonths[$k] = array_keys($map);
                }
            }
        }
        sort($lbreYears);

        return Inertia::render('Admin/Ownership/Index', [
            'recentSnapshots' => $recentSnapshots,
            'snapshotCounts' => $snapshotCounts,
            'filters' => [
                'search' => $search,
                'type' => $type ?: 'all',
            ],
            'issuers' => $issuers,
            'manualInputs' => $manualInputs,
            'kongloMeta' => $kongloMeta,
            'lbreMatrix' => [
                'years' => $lbreYears,
                'months' => $lbreMonths,
            ],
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

        $pdfRule = [
            'nullable',
            'file',
            'max:20480',
            function ($attribute, $value, $fail) {
                if ($value) {
                    $ext = strtolower($value->getClientOriginalExtension());
                    if ($ext !== 'pdf') {
                        $fail("File '{$value->getClientOriginalName()}' harus berformat .pdf.");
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
            'file_master_konglo' => $fileRule,
            'files_idx_pdf' => 'nullable|array|max:20',
            'files_idx_pdf.*' => $pdfRule,
            'file_idx_pdf' => $pdfRule,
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

        $pdfFiles = [];
        if ($request->hasFile('files_idx_pdf')) {
            $pdfFiles = $request->file('files_idx_pdf');
        } elseif ($request->hasFile('file_idx_pdf')) {
            $pdfFiles = is_array($request->file('file_idx_pdf')) ? $request->file('file_idx_pdf') : [$request->file('file_idx_pdf')];
        }

        $hasDaily = count($dailyFiles) > 0;
        $hasMonthlyType = $request->hasFile('file_monthly_type');
        $hasMonthlyClass = $request->hasFile('file_monthly_classification');
        $hasMonthly1pct = $request->hasFile('file_monthly_1pct');
        $hasMasterKonglo = $request->hasFile('file_master_konglo');
        $hasPdf = count($pdfFiles) > 0;

        if (!$hasDaily && !$hasMonthlyType && !$hasMonthlyClass && !$hasMonthly1pct && !$hasMasterKonglo && !$hasPdf) {
            return back()->withErrors(['message' => 'Silakan unggah minimal satu file Excel atau berkas PDF Keterbukaan IDX.']);
        }

        try {
            $uploadedFileNames = [];
            $daily5pctPaths = [];

            $lbreDetectedCount = 0;
            if ($hasPdf) {
                $idxDir = storage_path('app/public/idx_pdfs');
                if (!is_dir($idxDir)) {
                    @mkdir($idxDir, 0775, true);
                }
                $pdfArgs = [];
                $lbrePdfPaths = [];

                foreach ($pdfFiles as $idx => $file) {
                    $timePrefix = time() . '_' . $idx;
                    $cleanName = preg_replace('/[^a-zA-Z0-9\._-]/', '_', $file->getClientOriginalName());
                    $storedName = $timePrefix . '_' . $cleanName;
                    $file->storeAs('idx_pdfs', $storedName, 'public');
                    $fullPath = storage_path('app/public/idx_pdfs/' . $storedName);
                    $publicUrl = '/storage/idx_pdfs/' . $storedName;
                    $pdfArgs[] = escapeshellarg($fullPath . '::' . $publicUrl);
                    $lbrePdfPaths[] = escapeshellarg($fullPath);
                    $uploadedFileNames[] = 'PDF IDX: ' . $file->getClientOriginalName();
                }

                // 1. Ekstrak keterbukaan transaksi insider / material fact
                $scriptPath = base_path('scripts/parse_idx_pdf.py');
                $command = "python3 " . escapeshellarg($scriptPath) . " " . implode(' ', $pdfArgs);
                $parsedOutput = shell_exec($command);
                $parsedResult = json_decode($parsedOutput, true);
                if ($parsedResult && isset($parsedResult['status']) && $parsedResult['status'] === 'success') {
                    $this->ingestIdxDisclosures($parsedResult['items'] ?? []);
                }

                // 2. Ekstrak LBRE (Laporan Bulanan Registrasi Pemegang Efek & Lampiran BAE) secara batch (1x proses & 1x tulis JSON)
                if (count($lbrePdfPaths) > 0) {
                    $lbreScript = base_path('scripts/parse_lbre_pdf.py');
                    $lbreOutPath = storage_path('app/public/ownership_data/lbre_data.json');
                    $demoOutPath = base_path('../public_html/storage/app/public/ownership_data/lbre_data.json');
                    $lbreCmd = "python3 " . escapeshellarg($lbreScript) . " " . implode(' ', $lbrePdfPaths) . " --output=" . escapeshellarg($lbreOutPath);
                    $lbreOutput = [];
                    exec($lbreCmd . ' 2>&1', $lbreOutput, $lbreExitCode);
                    $outputStr = implode("\n", $lbreOutput);
                    if ($lbreExitCode !== 0 || str_contains($outputStr, 'LBRE skipped ')) {
                        Log::warning('Ownership LBRE import reported issues', [
                            'exit_code' => $lbreExitCode,
                            'output' => substr($outputStr, 0, 4000),
                        ]);
                    }
                    if ($lbreExitCode === 0 && preg_match('/^Parsed\s+(\d+)\s+LBRE\s*&\s*(\d+)\s+BAE/im', $outputStr, $m)) {
                        $lbreDetectedCount += (int) $m[1] + (int) $m[2];
                    }
                    if ($lbreDetectedCount > 0 && file_exists($lbreOutPath) && is_dir(dirname($demoOutPath))) {
                        @copy($lbreOutPath, $demoOutPath);
                    }
                }
            }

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

            $kongloSummaryMsg = '';
            if ($hasMasterKonglo) {
                $kongloFile = $request->file('file_master_konglo');
                $privateExcelDir = storage_path('app/private/ownership_excel');
                if (!is_dir($privateExcelDir)) {
                    @mkdir($privateExcelDir, 0775, true);
                }
                $kongloTarget = $privateExcelDir . '/Master_Konglomerasi.xlsx';
                @copy($kongloFile->getRealPath(), $kongloTarget);
                @chmod($kongloTarget, 0664);

                // Simpan arsip ber-timestamp juga untuk histori
                $archiveName = 'master_konglo_' . date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '_', $kongloFile->getClientOriginalName());
                @copy($kongloTarget, $privateExcelDir . '/' . $archiveName);

                $kongloScript = base_path('scripts/build_konglo_data.py');
                $dataDir = storage_path('app/public/ownership_data');
                $cmd = 'python3 ' . escapeshellarg($kongloScript) . ' ' . escapeshellarg($kongloTarget) . ' --data-dir=' . escapeshellarg($dataDir);
                $kOut = shell_exec($cmd);
                $kRes = json_decode((string) $kOut, true);
                if (!$kRes || ($kRes['status'] ?? '') !== 'success') {
                    $errMsg = $kRes['message'] ?? trim((string) $kOut) ?: 'Gagal memproses Master Konglomerasi.';
                    return back()->withErrors(['message' => 'Gagal memproses Master Konglomerasi: ' . $errMsg]);
                }
                $uploadedFileNames[] = 'Master Konglo: ' . $kongloFile->getClientOriginalName();
                $kongloSummaryMsg = sprintf(
                    'Master Konglomerasi berhasil diperbarui (%d grup · %d baris kepemilikan).',
                    (int) ($kRes['groupCount'] ?? 0),
                    (int) ($kRes['rowCount'] ?? 0)
                );
            }

            $hasMonthly = $hasMonthlyType || $hasMonthlyClass || $hasMonthly1pct;
            if ($hasMasterKonglo && !$hasDaily && !$hasMonthly && !$hasPdf) {
                $snapshotType = 'Master Konglo';
            } elseif ($hasDaily && ($hasMonthly || $hasPdf)) {
                $snapshotType = 'Kombinasi';
            } elseif ($hasMonthly1pct && !$hasMonthlyType && !$hasMonthlyClass && !$hasDaily && !$hasPdf) {
                $snapshotType = 'Bulanan (1%)';
            } elseif ($hasMonthly) {
                $snapshotType = 'Bulanan';
            } elseif ($hasDaily) {
                $snapshotType = 'Harian (≥5%)';
            } elseif ($hasPdf && $lbreDetectedCount > 0) {
                $snapshotType = 'Registrasi';
            } else {
                $snapshotType = 'Laporan IDX (PDF)';
            }
            $filesSummary = implode(', ', $uploadedFileNames);

            $periodDate = $request->date_current ?: date('Y-m-d');

            // Store snapshot record
            $snapshotId = DB::table('ownership_snapshots')->insertGetId([
                'period_date' => $periodDate,
                'snapshot_type' => $snapshotType,
                'files_summary' => $filesSummary,
                'file_path' => null, // Will be updated by the Job or retained
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Dispatch job to process the Excel files in background if Excel is present
            if ($hasDaily || $hasMonthly) {
                $primaryDailyPath = count($daily5pctPaths) > 0 ? implode('|', $daily5pctPaths) : null;
                ProcessOwnershipCsvJob::dispatch($snapshotId, $primaryDailyPath, $monthlyTypePath, $monthlyClassificationPath, $monthly1pctPath);
                Log::info("ProcessOwnershipCsvJob Dispatched to Queue. Snapshot ID: $snapshotId, Daily files count: " . count($daily5pctPaths));
                return back()->with('success', ($hasDaily ? count($daily5pctPaths) . ' File Harian ' : '') . ($hasPdf ? count($pdfFiles) . ' PDF IDX ' : '') . ($kongloSummaryMsg ? $kongloSummaryMsg . ' ' : '') . 'berhasil diunggah. Sistem sedang memproses data di latar belakang.');
            }

            if ($hasMasterKonglo && !$hasPdf) {
                return back()->with('success', $kongloSummaryMsg);
            }

            return back()->with('success', count($pdfFiles) . ' Berkas Laporan Keterbukaan Informasi IDX (PDF) berhasil diunggah dan diekstrak.' . ($kongloSummaryMsg ? ' ' . $kongloSummaryMsg : ''));
            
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
        // Find latest valid snapshot whose file actually exists on disk and is a complete JSON
        $snapshots = DB::table('ownership_snapshots')
                        ->whereNotNull('file_path')
                        ->orderBy('period_date', 'desc')
                        ->orderBy('id', 'desc')
                        ->get();

        $latestSnapshot = null;
        foreach ($snapshots as $snap) {
            if ($snap->file_path && Storage::disk('public')->exists($snap->file_path)) {
                $fullPath = Storage::disk('public')->path($snap->file_path);
                if (@filesize($fullPath) > 100) {
                    $handle = @fopen($fullPath, 'rb');
                    if ($handle) {
                        fseek($handle, -50, SEEK_END);
                        $tail = fread($handle, 50);
                        fclose($handle);
                        if (str_contains($tail, '}')) {
                            $latestSnapshot = $snap;
                            break;
                        }
                    }
                }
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

        $filePath = Storage::disk('public')->path($latestSnapshot->file_path);

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600, stale-while-revalidate=86400',
        ]);
    }

    public function getOwnershipHistoryData()
    {
        $snapshots = DB::table('ownership_snapshots')
                        ->whereNotNull('file_path')
                        ->orderBy('period_date', 'desc')
                        ->orderBy('id', 'desc')
                        ->get();

        $latestSnapshot = null;
        foreach ($snapshots as $snap) {
            $histPath = str_replace('ownership_data_', 'ownership_history_', $snap->file_path);
            if ($histPath && Storage::disk('public')->exists($histPath)) {
                $latestSnapshot = $snap;
                break;
            }
        }

        if (!$latestSnapshot) {
            return response()->json([
                'insiderData' => ['snapshots' => []],
                'monthlyData' => ['satu' => [], 'klas' => [], 'tipe' => []],
            ]);
        }

        $filePath = Storage::disk('public')->path(str_replace('ownership_data_', 'ownership_history_', $latestSnapshot->file_path));

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600, stale-while-revalidate=86400',
        ]);
    }

    public function getLbreData()
    {
        $filePath = Storage::disk('public')->path('ownership_data/lbre_data.json');
        if (!file_exists($filePath)) {
            return response()->json(new \stdClass());
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public static function syncEodJsonFromDatabase(?string $forceDate = null): string
    {
        $dir = Storage::disk('public')->path('ownership_data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $filePath = $dir . '/avenir_eod.json';
        $metaPath = $dir . '/avenir_eod.meta';

        try {
            $latestDbDate = DB::table('stock_prices')
                ->where('close', '>', 0)
                ->max('date');

            if (!$latestDbDate) {
                return $filePath;
            }

            $latestDbDate = substr((string) $latestDbDate, 0, 10);
            $ytdFloor = substr($latestDbDate, 0, 4) . '-01-06';

            $latestIhsgDate = DB::table('market_snapshots')
                ->where('symbol_or_metric', 'IHSG')
                ->where('value', '>', 0)
                ->max('date');
            $latestIhsgDate = $latestIhsgDate ? substr((string) $latestIhsgDate, 0, 10) : null;
            $expectedMeta = $latestDbDate . '|' . ($latestIhsgDate ?? '');

            if ($forceDate === null && is_file($filePath) && is_file($metaPath)) {
                $cachedMeta = trim((string) @file_get_contents($metaPath));
                if ($cachedMeta === $expectedMeta) {
                    return $filePath;
                }
            }

            $existing = is_file($filePath) ? json_decode((string) @file_get_contents($filePath), true) : null;
            $days = (is_array($existing) && !empty($existing['days']) && is_array($existing['days']))
                ? array_values($existing['days'])
                : [];
            $cMap = (is_array($existing) && !empty($existing['c']) && is_array($existing['c']))
                ? $existing['c']
                : [];
            $existingIhsg = (is_array($existing) && !empty($existing['ihsg']['d']) && is_array($existing['ihsg']['d']) && !empty($existing['ihsg']['c']) && is_array($existing['ihsg']['c']))
                ? $existing['ihsg']
                : null;
            $lastIhsgJsonDate = ($existingIhsg && !empty($existingIhsg['d'])) ? (string) end($existingIhsg['d']) : null;
            $needsIhsgSync = ($existingIhsg === null) || ($latestIhsgDate !== null && ($lastIhsgJsonDate === null || $lastIhsgJsonDate < $latestIhsgDate));

            $firstJsonDate = !empty($days) ? (string) $days[0] : null;
            $lastJsonDate = !empty($days) ? (string) end($days) : null;
            $needsYtdBackfill = !empty($firstJsonDate) && $firstJsonDate > $ytdFloor;

            if ($forceDate === null && !$needsYtdBackfill && !$needsIhsgSync && !empty($days) && !empty($cMap) && $lastJsonDate >= $latestDbDate) {
                @file_put_contents($metaPath, $expectedMeta, LOCK_EX);
                return $filePath;
            }

            $isColdBuild = empty($days) || empty($cMap) || $needsYtdBackfill || ($forceDate !== null && $forceDate <= '2026-01-02');
            if ($isColdBuild) {
                $fifteenMonthsAgo = \Carbon\Carbon::parse($latestDbDate)->subMonths(15)->toDateString();
                $yearStart = substr($latestDbDate, 0, 4) . '-01-01';
                $sinceDate = min($fifteenMonthsAgo, $yearStart);
                if ($forceDate !== null && substr($forceDate, 0, 10) < $sinceDate) {
                    $sinceDate = substr($forceDate, 0, 10);
                }
                $inclusive = true;
            } elseif ($forceDate !== null && $forceDate <= $lastJsonDate) {
                $sinceDate = substr($forceDate, 0, 10);
                $inclusive = true;
            } else {
                $sinceDate = $lastJsonDate;
                $inclusive = false;
            }

            $query = DB::table('stock_prices')
                ->select('kode', 'date', 'close')
                ->where('close', '>', 0);

            if ($inclusive) {
                $query->where('date', '>=', $sinceDate);
            } else {
                $query->where('date', '>', $sinceDate);
            }

            $byDay = [];
            foreach ($query->orderBy('date', 'asc')->cursor() as $row) {
                $tkr = strtoupper(trim((string) $row->kode));
                if (!preg_match('/^[A-Z]{4}$/', $tkr)) {
                    continue;
                }
                $day = substr((string) $row->date, 0, 10);
                $px = (float) $row->close;
                if ($px <= 0) {
                    continue;
                }
                $byDay[$day][$tkr] = (floor($px) == $px) ? (int) $px : $px;
            }

            if (empty($byDay) && !$needsIhsgSync) {
                if ($lastJsonDate) {
                    @file_put_contents($metaPath, $expectedMeta, LOCK_EX);
                }
                return $filePath;
            }

            if (!empty($byDay)) {
                if ($isColdBuild) {
                    $mergedDays = array_keys($byDay);
                    sort($mergedDays);
                    $allTickers = [];
                    foreach ($byDay as $dayMap) {
                        foreach ($dayMap as $tkr => $_) {
                            $allTickers[$tkr] = true;
                        }
                    }
                    ksort($allTickers);
                    $newC = [];
                    foreach ($allTickers as $tkr => $_) {
                        $arr = [];
                        foreach ($mergedDays as $d) {
                            $arr[] = $byDay[$d][$tkr] ?? 0;
                        }
                        $newC[$tkr] = $arr;
                    }
                    $days = $mergedDays;
                    $cMap = $newC;
                } else {
                    $dayIndex = array_flip($days);
                    $allDaysMap = array_fill_keys($days, true);
                    foreach ($byDay as $d => $_) {
                        $allDaysMap[$d] = true;
                    }
                    $mergedDays = array_keys($allDaysMap);
                    sort($mergedDays);

                    $allTickers = array_fill_keys(array_keys($cMap), true);
                    foreach ($byDay as $dayMap) {
                        foreach ($dayMap as $tkr => $_) {
                            $allTickers[$tkr] = true;
                        }
                    }
                    ksort($allTickers);

                    $newC = [];
                    foreach ($allTickers as $tkr => $_) {
                        $oldArr = $cMap[$tkr] ?? null;
                        $arr = [];
                        foreach ($mergedDays as $d) {
                            if (isset($byDay[$d])) {
                                $arr[] = $byDay[$d][$tkr] ?? 0;
                            } elseif ($oldArr !== null && isset($dayIndex[$d])) {
                                $arr[] = $oldArr[$dayIndex[$d]] ?? 0;
                            } else {
                                $arr[] = 0;
                            }
                        }
                        $newC[$tkr] = $arr;
                    }
                    $days = $mergedDays;
                    $cMap = $newC;
                }
            }

            $ihsgPayload = $existingIhsg;
            if (!empty($days) && ($needsIhsgSync || !empty($byDay))) {
                $ihsgStart = (string) $days[0];
                $ihsgRows = DB::table('market_snapshots')
                    ->select('date', 'value')
                    ->where('symbol_or_metric', 'IHSG')
                    ->where('value', '>', 0)
                    ->where('date', '>=', $ihsgStart)
                    ->orderBy('date', 'asc')
                    ->get();

                $ihsgD = [];
                $ihsgC = [];
                foreach ($ihsgRows as $row) {
                    $val = (float) $row->value;
                    if ($val <= 0) {
                        continue;
                    }
                    $ihsgD[] = substr((string) $row->date, 0, 10);
                    $ihsgC[] = round($val, 3);
                }
                if (!empty($ihsgD)) {
                    $ihsgPayload = ['d' => $ihsgD, 'c' => $ihsgC];
                }
            }

            if (!empty($days)) {
                $payload = ['days' => $days, 'c' => $cMap];
                if ($ihsgPayload !== null) {
                    $payload['ihsg'] = $ihsgPayload;
                }
                $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json !== false) {
                    $tmpFile = $filePath . '.tmp.' . getmypid();
                    if (@file_put_contents($tmpFile, $json, LOCK_EX) !== false) {
                        @chmod($tmpFile, 0664);
                        @rename($tmpFile, $filePath);
                        @file_put_contents($metaPath, $expectedMeta, LOCK_EX);
                    } else {
                        @unlink($tmpFile);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal sinkronisasi avenir_eod.json dari stock_prices: ' . $e->getMessage());
        }

        return $filePath;
    }

    public function getEodData()
    {
        $filePath = self::syncEodJsonFromDatabase();
        if (!file_exists($filePath)) {
            return response()->json(['days' => [], 'c' => new \stdClass()]);
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function getViaData()
    {
        $filePath = Storage::disk('public')->path('ownership_data/avenir_via.json');
        if (!file_exists($filePath)) {
            $fallback = resource_path('data/avenir_via.json');
            if (file_exists($fallback)) {
                $filePath = $fallback;
            } else {
                return response()->json(new \stdClass());
            }
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function getKongloData()
    {
        $filePath = Storage::disk('public')->path('ownership_data/avenir_konglo.json');
        if (!file_exists($filePath)) {
            return response()->json(['groups' => [], 'anak' => new \stdClass()]);
        }

        return response()->file($filePath, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function downloadMasterKonglo()
    {
        $kongloExcelPath = storage_path('app/private/ownership_excel/Master_Konglomerasi.xlsx');
        if (!is_file($kongloExcelPath)) {
            abort(404, 'Berkas Master Konglomerasi belum tersedia.');
        }

        return response()->download($kongloExcelPath, 'Master Konglomerasi.xlsx');
    }

    protected function ingestIdxDisclosures(array $items): int
    {
        $dir = storage_path('app/public/ownership_data');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $coreFiles = glob($dir . '/ownership_data_*.json');
        if (!$coreFiles) {
            return 0;
        }

        usort($coreFiles, function ($a, $b) {
            preg_match('/ownership_data_(\d+)\.json/', $a, $ma);
            preg_match('/ownership_data_(\d+)\.json/', $b, $mb);
            $ia = isset($ma[1]) ? (int)$ma[1] : 0;
            $ib = isset($mb[1]) ? (int)$mb[1] : 0;
            return $ib - $ia;
        });

        $latestCoreFile = $coreFiles[0];
        $coreData = json_decode(file_get_contents($latestCoreFile), true);
        if (!$coreData) {
            return 0;
        }

        preg_match('/ownership_data_(\d+)\.json/', $latestCoreFile, $m);
        $snapshotId = isset($m[1]) ? (int)$m[1] : null;

        $historyFile = $snapshotId ? ($dir . '/ownership_history_' . $snapshotId . '.json') : null;
        $historyData = ($historyFile && file_exists($historyFile)) ? json_decode(file_get_contents($historyFile), true) : null;

        if (!isset($coreData['audits'])) $coreData['audits'] = [];
        if (!isset($coreData['changes'])) $coreData['changes'] = [];

        $ingestedCount = 0;
        foreach ($items as $item) {
            if (($item['status'] ?? '') === 'quarantined') {
                Log::warning('Ownership IDX disclosure quarantined', [
                    'pdf' => $item['pdf_url'] ?? null,
                    'ticker' => $item['ticker'] ?? null,
                    'reasons' => $item['reasons'] ?? [],
                ]);
            }
            if (($item['status'] ?? '') !== 'success') continue;
            $ticker = strtoupper(trim($item['ticker'] ?? ''));
            if (!$ticker) continue;

            $entityKey = 'E:' . $ticker;
            $reporter = trim($item['reporter_name'] ?? '');
            $sharesAfter = $item['shares_after'] ?? null;
            $pctAfter = $item['pct_after'] ?? null;
            $deltaShares = $item['delta_shares'] ?? 0;
            $deltaPct = $item['delta_pct'] ?? null;
            $action = strtoupper($item['action'] ?? 'BUY');
            $pdfUrl = $item['pdf_url'] ?? null;
            $date = $item['transaction_date'];
            $isController = !empty($item['is_controller']);
            $isCorporate = (bool) preg_match('/\b(PT|CV|UD|Yayasan|Koperasi|Limited|Ltd|Pte|Corp|Inc|Internasional|Investama|Persero)\b/i', $reporter);
            $rawPosition = trim((string) ($item['position'] ?? ''));
            if (
                $rawPosition === '' ||
                $rawPosition === '-' ||
                preg_match('/alamat identitas|tidak ditampilkan|not displayed|kewarganegaraan|nationality/i', $rawPosition)
            ) {
                $position = $isCorporate ? 'Pemegang Saham (Korporasi)' : ($isController ? 'Pengendali' : 'Pemegang Saham ≥5%');
            } else {
                $position = $rawPosition;
            }

            // 1. Update or create audits entry (hanya timpa UBO/Controller jika pelapor berstatus Pengendali)
            if (!isset($coreData['audits'][$entityKey])) {
                $coreData['audits'][$entityKey] = [
                    'ticker' => $ticker,
                    'issuer' => $ticker,
                    'ubo' => $isController ? $reporter : '',
                    'controller' => [
                        'name' => $isController ? $reporter : '',
                        'pct' => $isController ? ($pctAfter ?? 50) : null,
                        'type' => $position
                    ],
                    'pdfLink' => $pdfUrl,
                    'pengendaliLangsung' => $isController ? ($reporter . ($pctAfter ? " ({$pctAfter}%)" : '')) : '',
                    'statusEkstraksi' => 'Berhasil'
                ];
            } elseif ($isController) {
                if ($pdfUrl) $coreData['audits'][$entityKey]['pdfLink'] = $pdfUrl;
                if ($reporter) {
                    $coreData['audits'][$entityKey]['ubo'] = $reporter;
                    $coreData['audits'][$entityKey]['controller']['name'] = $reporter;
                    if ($pctAfter) $coreData['audits'][$entityKey]['controller']['pct'] = $pctAfter;
                    if ($position) $coreData['audits'][$entityKey]['controller']['type'] = $position;
                    $coreData['audits'][$entityKey]['pengendaliLangsung'] = $reporter . ($pctAfter ? " ({$pctAfter}%)" : '');
                }
                $coreData['audits'][$entityKey]['statusEkstraksi'] = 'Berhasil';
            }

            // 2. Add to changes feed
            $changeEntry = [
                'from' => ($isCorporate ? 'C:' : 'I:') . ($reporter ?: 'IDX-REPORTER'),
                'to' => $entityKey,
                'investor' => $reporter ?: 'Pengendali / Direksi',
                'ticker' => $ticker,
                'issuer' => $ticker,
                'direction' => $action,
                'latestPct' => $pctAfter,
                'prevPct' => $item['pct_before'] ?? null,
                'deltaPct' => $deltaPct,
                'latestShares' => $sharesAfter,
                'prevShares' => $item['shares_before'] ?? null,
                'deltaShares' => $deltaShares,
                'magnitude' => $deltaShares,
                'localForeign' => 'L',
                'classification' => $isCorporate ? 'Corporate' : 'Individual',
                'isGovernment' => false,
                'source' => 'Laporan IDX',
                'pdfUrl' => $pdfUrl,
                'date' => $date,
                'transactionDate' => $date,
                'reportDate' => $item['report_date'] ?? null,
                'avgPrice' => $item['avg_price'] ?? null,
                'totalValue' => $item['total_value'] ?? null,
                'position' => $position
            ];

            $changeKey = implode('|', [$date, $ticker, $reporter ?: 'Pengendali / Direksi', $action, (string) $sharesAfter]);
            $alreadyInChanges = false;
            foreach ($coreData['changes'] as $existing) {
                $exKey = implode('|', [
                    $existing['date'] ?? '',
                    $existing['ticker'] ?? '',
                    $existing['investor'] ?? '',
                    $existing['direction'] ?? '',
                    (string) ($existing['latestShares'] ?? ''),
                ]);
                if ($exKey === $changeKey) {
                    $alreadyInChanges = true;
                    break;
                }
            }
            if (!$alreadyInChanges) {
                array_unshift($coreData['changes'], $changeEntry);
            }

            // 3. Inject into history insiderData latest snapshot if available
            if ($historyData && isset($historyData['insiderData']['snapshots']) && count($historyData['insiderData']['snapshots']) > 0) {
                $lastIdx = count($historyData['insiderData']['snapshots']) - 1;
                $latestSnap = &$historyData['insiderData']['snapshots'][$lastIdx];
                if (!isset($latestSnap['issuers'][$ticker])) {
                    $latestSnap['issuers'][$ticker] = [];
                }
                $alreadyInHistory = false;
                foreach ($latestSnap['issuers'][$ticker] as $exH) {
                    if (($exH['investor'] ?? '') === $reporter && (string) ($exH['sharesNow'] ?? '') === (string) $sharesAfter && ($exH['pdfUrl'] ?? '') === $pdfUrl) {
                        $alreadyInHistory = true;
                        break;
                    }
                }
                if (!$alreadyInHistory) {
                    $latestSnap['issuers'][$ticker][] = [
                        'investor' => $reporter,
                        'sharesNow' => $sharesAfter,
                        'sharesPrev' => $item['shares_before'] ?? null,
                        'change' => ($action === 'BUY' ? 1 : -1) * $deltaShares,
                        'pctNow' => $pctAfter,
                        'pctPrev' => $item['pct_before'] ?? null,
                        'source' => 'Laporan IDX',
                        'lf' => 'L',
                        'type' => $position,
                        'transactionDate' => $date,
                        'reportDate' => $item['report_date'] ?? null,
                        'avgPrice' => $item['avg_price'] ?? null,
                        'totalValue' => $item['total_value'] ?? null,
                        'pdfUrl' => $pdfUrl
                    ];
                }
                unset($latestSnap);
            }

            if (!$alreadyInChanges) {
                $ingestedCount++;
            }
        }

        // Save updated JSON atomically (mengatasi kendala file lock / permission dari worker)
        $writeAtomicJson = function (string $targetPath, string $jsonContent) {
            $tmpPath = $targetPath . '.tmp_' . uniqid();
            if (@file_put_contents($tmpPath, $jsonContent) === false) {
                if (@file_put_contents($targetPath, $jsonContent) === false) {
                    throw new \RuntimeException("Gagal menulis {$targetPath}. Periksa izin file.");
                }
                @chmod($targetPath, 0664);
                return;
            }
            @chmod($tmpPath, 0664);
            if (!@rename($tmpPath, $targetPath)) {
                @unlink($tmpPath);
                if (@file_put_contents($targetPath, $jsonContent) === false) {
                    throw new \RuntimeException("Gagal menulis {$targetPath}. Periksa izin file.");
                }
                @chmod($targetPath, 0664);
            }
        };

        $writeAtomicJson($latestCoreFile, json_encode($coreData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if ($historyFile && $historyData) {
            $writeAtomicJson($historyFile, json_encode($historyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return $ingestedCount;
    }
}
