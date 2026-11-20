<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Models\FinancialRatioUpload;
use App\Jobs\RebuildTerminalDataJob;

class ProcessFinancialRatioUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 900;
    public $tries = 1;

    protected $uploadId;
    protected $fullPath;
    protected $filename;
    protected $uploadTypeInput;

    public function __construct($uploadId, $fullPath, $filename, $uploadTypeInput)
    {
        $this->uploadId = $uploadId;
        $this->fullPath = $fullPath;
        $this->filename = $filename;
        $this->uploadTypeInput = $uploadTypeInput;
    }

    public function handle()
    {
        Log::info("ProcessFinancialRatioUploadJob: Memulai proses upload ID {$this->uploadId}");
        
        $upload = FinancialRatioUpload::find($this->uploadId);
        if (!$upload) {
            Log::warning("Upload ID {$this->uploadId} tidak ditemukan.");
            return;
        }

        try {
            $isXbrlFilename = stripos($this->filename, 'FinancialStatement') !== false || stripos($this->filename, 'Financial_Statement') !== false;
            
            if ($this->uploadTypeInput === 'laporan_keuangan' || $isXbrlFilename || ($this->uploadTypeInput === 'auto' && stripos($this->filename, 'Financial') !== false)) {
                $idxParser = new \App\Services\IdxFinancialParserService();
                $parseResult = $idxParser->parseAndStore($this->fullPath, $this->filename);
                if ($parseResult['status'] === 'success') {
                    $dynamicNote = '';
                    try {
                        $dynRes = app(\App\Services\DynamicFinancialStatementService::class)
                            ->ingestXlsx($this->fullPath, $this->filename, $upload->user_id ?? null, true);
                        if (($dynRes['status'] ?? '') === 'ok') {
                            $dynamicNote = " | Dynamic FS #{$dynRes['filing_id']} (PUBLISHED)";
                        } elseif (($dynRes['status'] ?? '') === 'exists') {
                            $dynamicNote = " | Dynamic FS sudah ada (#{$dynRes['filing_id']})";
                        }
                    } catch (\Throwable $dynEx) {
                        Log::warning("DynamicFinancialStatementService error for {$this->filename}: " . $dynEx->getMessage());
                    }

                    $upload->update([
                        'status'        => 'completed',
                        'upload_type'   => 'laporan_keuangan',
                        'total_records' => 1,
                        'log_message'   => "Berhasil memproses Laporan Keuangan XBRL IDX emiten {$parseResult['ticker']} ({$parseResult['year']} {$parseResult['quarter']}){$dynamicNote}.",
                    ]);
                    
                    RebuildTerminalDataJob::dispatch('financial_ratio_upload', $parseResult['ticker'] ?? null);
                    return;
                } else {
                    $errMsg = $parseResult['message'] ?? 'Format file tidak sesuai';
                    Log::warning("IdxFinancialParserService error for {$this->filename}: {$errMsg}");
                    
                    // Jika memang file laporan keuangan individual IDX atau dipaksa mode laporan_keuangan, jangan fallback ke parser rasio multi-sheet
                    if ($this->uploadTypeInput === 'laporan_keuangan' || $isXbrlFilename) {
                        throw new \Exception("Gagal membaca Laporan Keuangan XBRL: {$errMsg}");
                    }
                }
            }

            $scriptPath = base_path('scripts/import_financial_ratios.py');
            $pyTypeParam = ($this->uploadTypeInput === 'summary_financial_ratio' || $this->uploadTypeInput === 'industry_ratios') ? 'industry_ratios' : 'financial_ratios';
            $cmd = "python3 -W ignore " . escapeshellarg($scriptPath) . " " . escapeshellarg($this->fullPath) . " " . escapeshellarg($pyTypeParam);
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
            $actualType = $res['upload_type'] ?? $this->uploadTypeInput;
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
                                'data_source'       => 'excel',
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

            // Hapus otomatis riwayat failed sebelumnya dengan nama file yang sama saat re-upload berhasil
            $oldFailed = FinancialRatioUpload::where('filename', $this->filename)
                ->where('id', '!=', $upload->id)
                ->where('status', 'failed')
                ->get();
            foreach ($oldFailed as $fRecord) {
                if ($fRecord->file_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($fRecord->file_path)) {
                    @\Illuminate\Support\Facades\Storage::disk('local')->delete($fRecord->file_path);
                }
                $fRecord->delete();
            }

            Log::info("ProcessFinancialRatioUploadJob: Selesai upload ID {$this->uploadId}");
            
            RebuildTerminalDataJob::dispatch('financial_ratio_upload');

        } catch (\Exception $e) {
            Log::error("Financial ratios upload error for {$this->filename}: " . $e->getMessage());
            $upload->update([
                'status'      => 'failed',
                'log_message' => $e->getMessage(),
            ]);
        }
    }
}
