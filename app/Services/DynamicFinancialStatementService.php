<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DynamicFinancialStatementService
{
    public function ingestXlsx(
        string $filePath,
        ?string $originalFilename = null,
        ?int $userId = null,
        bool $autoPublish = false,
        ?string $externalStorageUri = null
    ): array {
        if (!file_exists($filePath)) {
            return ['status' => 'error', 'message' => "File tidak ditemukan: {$filePath}"];
        }

        $scriptPath = base_path('scripts/parse_dynamic_fs_xlsx.py');
        $cmd = 'python3 ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg($filePath);
        $rawOut = shell_exec($cmd);
        if (!$rawOut) {
            return ['status' => 'error', 'message' => 'Parser XLSX mengembalikan output kosong.'];
        }

        $parsed = json_decode($rawOut, true);
        if (!$parsed || ($parsed['status'] ?? '') !== 'ok') {
            return ['status' => 'error', 'message' => $parsed['message'] ?? 'Gagal mem-parsing XLSX.'];
        }

        $sha256 = $parsed['sha256'];
        $existingDoc = DB::table('fs_source_documents')->where('sha256', $sha256)->first();
        if ($existingDoc) {
            $existingFiling = DB::table('fs_filings')->where('source_document_id', $existingDoc->id)->first();
            return [
                'status' => 'exists',
                'message' => 'Dokumen identik (SHA-256) sudah pernah di-ingest.',
                'document_id' => $existingDoc->id,
                'filing_id' => $existingFiling?->id,
            ];
        }

        $meta = $parsed['metadata'];
        $kode = strtoupper(trim((string)($meta['kode'] ?? '')));
        $fiscalYear = (int)($meta['fiscal_year'] ?? 0);
        $quarter = strtoupper(trim((string)($meta['quarter'] ?? 'Q1')));
        $periodEnd = $meta['period_end'] ?? null;

        if (!$kode || !$fiscalYear || !$periodEnd) {
            return ['status' => 'error', 'message' => 'Metadata kode entitas, tahun fiskal, atau tanggal akhir periode tidak lengkap.'];
        }

        $periodKey = "{$fiscalYear}-{$quarter}";
        $origName = $originalFilename ?: basename($filePath);
        if ($externalStorageUri !== null && $externalStorageUri !== '') {
            // Google Drive / External Storage mode: simpan link eksternal tanpa menduplikasi file fisik ke server
            $storageUri = $externalStorageUri;
        } else {
            $storageUri = "fs-immutable/{$kode}/{$periodKey}/{$sha256}.xlsx";
            Storage::disk('local')->put($storageUri, file_get_contents($filePath));
        }

        return DB::transaction(function () use (
            $kode, $sha256, $origName, $storageUri, $parsed, $meta,
            $fiscalYear, $quarter, $periodKey, $periodEnd, $userId, $autoPublish
        ) {
            $now = now();

            $docId = DB::table('fs_source_documents')->insertGetId([
                'kode' => $kode,
                'sha256' => $sha256,
                'original_filename' => $origName,
                'storage_uri' => $storageUri,
                'file_size' => (int)($parsed['file_size'] ?? 0),
                'doc_status' => 'STORED',
                'uploaded_by' => $userId,
                'audit_log' => json_encode([['event' => 'INGESTED', 'at' => $now->toIso8601String()]]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $maxVer = (int)DB::table('fs_filings')
                ->where('kode', $kode)
                ->where('fiscal_year', $fiscalYear)
                ->where('quarter', $quarter)
                ->max('version_no');

            $versionNo = $maxVer + 1;
            $status = $autoPublish ? 'PUBLISHED' : 'PENDING_REVIEW';

            if ($autoPublish) {
                DB::table('fs_filings')
                    ->where('kode', $kode)
                    ->where('fiscal_year', $fiscalYear)
                    ->where('quarter', $quarter)
                    ->update(['is_current_published' => false, 'updated_at' => $now]);
            }

            $filingId = DB::table('fs_filings')->insertGetId([
                'source_document_id' => $docId,
                'kode' => $kode,
                'fiscal_year' => $fiscalYear,
                'quarter' => $quarter,
                'period_start' => $meta['period_start'] ?? null,
                'period_end' => $periodEnd,
                'currency' => $meta['currency'] ?? 'IDR',
                'raw_scale' => (int)($meta['raw_scale'] ?? 1),
                'audit_status' => $meta['audit_status'] ?? 'UNKNOWN',
                'consolidation' => $meta['consolidation'] ?? 'CONSOLIDATED',
                'version_no' => $versionNo,
                'status' => $status,
                'is_current_published' => $autoPublish,
                'metadata_json' => json_encode($meta['raw_fields'] ?? []),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($parsed['statements'] as $stmtType => $stmtInfo) {
                $chosen = $stmtInfo['chosen'] ?? null;
                if (!$chosen) {
                    continue;
                }

                $sheetId = DB::table('fs_filing_sheets')->insertGetId([
                    'filing_id' => $filingId,
                    'statement_type' => $stmtType,
                    'sheet_name' => $chosen['sheet_name'],
                    'worksheet_path' => $chosen['worksheet_path'],
                    'chosen' => true,
                    'numeric_fact_count' => (int)$chosen['numeric_fact_count'],
                    'parse_status' => 'PARSED',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $rowToLineId = [];
                foreach ($chosen['lines'] as $line) {
                    $stableKey = $line['stable_key'] ?: ('row_' . $line['source_row']);
                    $identity = DB::table('fs_account_identities')
                        ->where('kode', $kode)
                        ->where('statement_type', $stmtType)
                        ->where('stable_key', $stableKey)
                        ->first();

                    if (!$identity) {
                        $identityId = DB::table('fs_account_identities')->insertGetId([
                            'kode' => $kode,
                            'statement_type' => $stmtType,
                            'stable_key' => $stableKey,
                            'display_label_id' => mb_substr($line['original_label_id'], 0, 255),
                            'display_label_en' => $line['original_label_en'] ? mb_substr($line['original_label_en'], 0, 255) : null,
                            'status' => 'APPROVED',
                            'version' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $identityId = $identity->id;
                    }

                    $parentSrcRow = $line['parent_source_row'] ?? null;
                    $parentLineId = ($parentSrcRow !== null && isset($rowToLineId[$parentSrcRow])) ? $rowToLineId[$parentSrcRow] : null;

                    $lineId = DB::table('fs_source_lines')->insertGetId([
                        'filing_sheet_id' => $sheetId,
                        'source_row' => (int)$line['source_row'],
                        'source_order' => (int)$line['source_order'],
                        'original_label_id' => mb_substr($line['original_label_id'], 0, 512),
                        'original_label_en' => $line['original_label_en'] ? mb_substr($line['original_label_en'], 0, 512) : null,
                        'line_role' => $line['line_role'] ?? 'DETAIL',
                        'raw_indent' => (int)($line['raw_indent'] ?? 0),
                        'parent_line_id' => $parentLineId,
                        'account_identity_id' => $identityId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $rowToLineId[(int)$line['source_row']] = $lineId;

                    foreach ($line['facts'] ?? [] as $fact) {
                        DB::table('fs_fact_values')->insert([
                            'source_line_id' => $lineId,
                            'period_key' => $periodKey,
                            'period_start' => $meta['period_start'] ?? null,
                            'period_end' => $periodEnd,
                            'period_kind' => $fact['period_kind'],
                            'period_basis' => $fact['period_basis'],
                            'is_comparative' => (bool)($fact['is_comparative'] ?? false),
                            'source_cell' => $fact['source_cell'],
                            'raw_cell_type' => $fact['raw_cell_type'] ?? 'numeric',
                            'raw_numeric' => $fact['raw_numeric'],
                            'normalized_numeric' => $fact['normalized_numeric'],
                            'unit_family' => $fact['unit_family'] ?? 'MONETARY',
                            'source_scale' => $fact['source_scale'] ?? 1,
                            'fact_status' => $fact['fact_status'] ?? 'VALID',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            DB::table('fs_review_events')->insert([
                'object_type' => 'fs_filings',
                'object_id' => $filingId,
                'action' => $autoPublish ? 'INGEST_AND_PUBLISH' : 'INGEST_PENDING_REVIEW',
                'reviewer_id' => $userId,
                'after_json' => json_encode(['kode' => $kode, 'period' => $periodKey, 'status' => $status]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'status' => 'ok',
                'document_id' => $docId,
                'filing_id' => $filingId,
                'kode' => $kode,
                'period' => $periodKey,
                'filing_status' => $status,
            ];
        });
    }

    public function getStatementPayload(
        string $kode,
        string $statementType = 'income',
        string $mode = 'Quarterly',
        string $unit = 'billion',
        string $basis = 'standalone'
    ): array {
        $kode = strtoupper(trim($kode));
        $statementType = in_array($statementType, ['income', 'balance', 'cashflow']) ? $statementType : 'income';

        $filingsQuery = DB::table('fs_filings as f')
            ->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')
            ->join('fs_filing_sheets as s', function ($join) use ($statementType) {
                $join->on('s.filing_id', '=', 'f.id')
                    ->where('s.statement_type', '=', $statementType)
                    ->where('s.chosen', '=', true);
            })
            ->where('f.kode', $kode)
            ->where('f.is_current_published', true);

        if (strcasecmp($mode, 'Annual') === 0) {
            $filingsQuery->where('f.quarter', 'FY');
        }

        $isStandaloneMode = strcasecmp($mode, 'Quarterly') === 0
            && $statementType !== 'balance'
            && strcasecmp($basis, 'standalone') === 0;

        $filings = $filingsQuery
            ->orderByDesc('f.fiscal_year')
            ->orderByRaw("FIELD(f.quarter, 'FY', 'Q3', 'Q2', 'Q1')")
            ->limit($isStandaloneMode ? 12 : 8)
            ->get([
                'f.id as filing_id',
                'f.kode',
                'f.fiscal_year',
                'f.quarter',
                'f.period_start',
                'f.period_end',
                'f.currency',
                'f.raw_scale',
                'f.audit_status',
                'f.consolidation',
                'f.version_no',
                'd.original_filename',
                's.id as sheet_id',
                's.sheet_name',
            ]);

        if ($filings->isEmpty()) {
            return ['has_dynamic_data' => false, 'kode' => $kode, 'statement_type' => $statementType];
        }

        $unitDivisor = match ($unit) {
            'raw' => 1.0,
            'million' => 1_000_000.0,
            'trillion' => 1_000_000_000_000.0,
            default => 1_000_000_000.0, // billion
        };

        $anchor = $filings->first();
        $sheetIds = $filings->pluck('sheet_id')->all();

        $allLines = DB::table('fs_source_lines as l')
            ->leftJoin('fs_fact_values as v', function ($join) {
                $join->on('v.source_line_id', '=', 'l.id')
                    ->where('v.is_comparative', '=', false);
            })
            ->whereIn('l.filing_sheet_id', $sheetIds)
            ->orderBy('l.source_order')
            ->get([
                'l.id as line_id',
                'l.filing_sheet_id',
                'l.source_row',
                'l.source_order',
                'l.original_label_id',
                'l.original_label_en',
                'l.line_role',
                'l.raw_indent',
                'l.parent_line_id',
                'l.account_identity_id',
                'v.period_key',
                'v.period_basis',
                'v.source_cell',
                'v.raw_numeric',
                'v.normalized_numeric',
                'v.unit_family',
                'v.source_scale',
                'v.fact_status',
            ]);

        $filingBySheet = $filings->keyBy('sheet_id');
        $periods = $filings->map(fn ($f) => [
            'period_key' => "{$f->fiscal_year}-{$f->quarter}",
            'fiscal_year' => (int)$f->fiscal_year,
            'quarter' => $f->quarter,
            'period_start' => $f->period_start,
            'period_end' => $f->period_end,
            'audit_status' => $f->audit_status,
            'currency' => $f->currency,
            'sheet_name' => $f->sheet_name,
            'filename' => $f->original_filename,
        ])->values()->all();

        // Build line_id -> row_key lookup for parent resolution
        $lineIdToRowKey = [];
        foreach ($allLines as $line) {
            $lineIdToRowKey[$line->line_id] = $line->account_identity_id ? "id_{$line->account_identity_id}" : "row_{$line->line_id}";
        }

        // Build row map anchored on latest published filing, then union historical-only rows
        $rowsByIdentity = [];
        $anchorLines = $allLines->where('filing_sheet_id', $anchor->sheet_id);

        foreach ($anchorLines as $line) {
            $idKey = $lineIdToRowKey[$line->line_id];
            if (!isset($rowsByIdentity[$idKey])) {
                $parentKey = ($line->parent_line_id && isset($lineIdToRowKey[$line->parent_line_id])) ? $lineIdToRowKey[$line->parent_line_id] : null;
                $rowsByIdentity[$idKey] = [
                    'row_key' => $idKey,
                    'parent_key' => $parentKey,
                    'account_identity_id' => $line->account_identity_id,
                    'label_id' => $line->original_label_id,
                    'label_en' => $line->original_label_en,
                    'line_role' => $line->line_role,
                    'raw_indent' => (int)($line->raw_indent ?? 0),
                    'source_order' => (int)$line->source_order,
                    'is_historical_only' => false,
                    'cells' => [],
                ];
            }
            if ($line->period_key) {
                $rowsByIdentity[$idKey]['cells'][$line->period_key] = $this->formatCell($line, $filingBySheet[$line->filing_sheet_id], $unitDivisor);
            }
        }

        foreach ($allLines->where('filing_sheet_id', '!=', $anchor->sheet_id) as $line) {
            $idKey = $lineIdToRowKey[$line->line_id];
            if (!isset($rowsByIdentity[$idKey])) {
                $parentKey = ($line->parent_line_id && isset($lineIdToRowKey[$line->parent_line_id])) ? $lineIdToRowKey[$line->parent_line_id] : null;
                $rowsByIdentity[$idKey] = [
                    'row_key' => $idKey,
                    'parent_key' => $parentKey,
                    'account_identity_id' => $line->account_identity_id,
                    'label_id' => $line->original_label_id,
                    'label_en' => $line->original_label_en,
                    'line_role' => $line->line_role,
                    'raw_indent' => (int)($line->raw_indent ?? 0),
                    'source_order' => 100000 + (int)$line->source_order,
                    'is_historical_only' => true,
                    'cells' => [],
                ];
            }
            if ($line->period_key && !isset($rowsByIdentity[$idKey]['cells'][$line->period_key])) {
                $rowsByIdentity[$idKey]['cells'][$line->period_key] = $this->formatCell($line, $filingBySheet[$line->filing_sheet_id], $unitDivisor);
            }
        }

        if ($isStandaloneMode) {
            [$periods, $rowsByIdentity] = $this->deriveStandaloneQuarters($periods, $rowsByIdentity, $unitDivisor);
        }

        // Visible rows algorithm (PRD 6.2 + FR-009 Include Ancestors + hide all-zero/all-null rows across displayed periods)
        $visibleKeys = [];
        foreach ($rowsByIdentity as $idKey => $row) {
            foreach ($row['cells'] as $cell) {
                $isNonZero = ($cell['fact_status'] ?? '') === 'VALID' && abs((float)($cell['normalized_numeric'] ?? 0)) > 0.0;
                if ($isNonZero) {
                    $visibleKeys[$idKey] = true;
                    // Walk up parent_key ancestors so group headings are preserved
                    $currParent = $row['parent_key'] ?? null;
                    $guard = 0;
                    while ($currParent && isset($rowsByIdentity[$currParent]) && $guard < 12) {
                        $visibleKeys[$currParent] = true;
                        $currParent = $rowsByIdentity[$currParent]['parent_key'] ?? null;
                        $guard++;
                    }
                    break;
                }
            }
        }

        $visibleRows = [];
        foreach ($rowsByIdentity as $idKey => $row) {
            if (!isset($visibleKeys[$idKey])) {
                continue;
            }
            // Compute normalized depth
            $depth = 0;
            $curr = $row['parent_key'] ?? null;
            while ($curr && isset($visibleKeys[$curr]) && $depth < 10) {
                $depth++;
                $curr = $rowsByIdentity[$curr]['parent_key'] ?? null;
            }
            $row['depth'] = $depth;
            $row['has_children'] = false;
            $visibleRows[$idKey] = $row;
        }

        foreach ($visibleRows as $row) {
            $pk = $row['parent_key'] ?? null;
            if ($pk && isset($visibleRows[$pk])) {
                $visibleRows[$pk]['has_children'] = true;
            }
        }

        $visibleRows = array_values($visibleRows);

        usort($visibleRows, fn ($a, $b) => $a['source_order'] <=> $b['source_order']);

        return [
            'has_dynamic_data' => true,
            'kode' => $kode,
            'statement_type' => $statementType,
            'mode' => $mode,
            'basis' => $isStandaloneMode ? 'standalone' : 'ytd',
            'unit' => $unit,
            'currency' => $anchor->currency,
            'anchor_period' => "{$anchor->fiscal_year}-{$anchor->quarter}",
            'periods' => $periods,
            'rows' => $visibleRows,
        ];
    }

    private function deriveStandaloneQuarters(array $periods, array $rowsByIdentity, float $unitDivisor): array
    {
        $periodKeysSet = [];
        foreach ($periods as $p) {
            $periodKeysSet[$p['period_key']] = true;
        }

        $prevMap = [
            'Q2' => 'Q1',
            'Q3' => 'Q2',
            'FY' => 'Q3',
        ];

        $newPeriods = [];
        $keyRename = [];
        foreach ($periods as $p) {
            $yr = $p['fiscal_year'];
            $q = $p['quarter'];
            $oldKey = $p['period_key'];
            $displayQ = ($q === 'FY') ? 'Q4' : $q;
            $newKey = "{$yr}-{$displayQ}";
            $keyRename[$oldKey] = $newKey;

            $pCopy = $p;
            $pCopy['period_key'] = $newKey;
            $pCopy['quarter'] = $displayQ;
            $pCopy['period_basis'] = ($q === 'Q1') ? 'REPORTED_YTD' : 'DERIVED_QUARTER';
            $newPeriods[] = $pCopy;
        }

        foreach ($rowsByIdentity as &$row) {
            $oldCells = $row['cells'];
            $newCells = [];

            foreach ($periods as $p) {
                $yr = $p['fiscal_year'];
                $q = $p['quarter'];
                $oldKey = $p['period_key'];
                $newKey = $keyRename[$oldKey];
                $currCell = $oldCells[$oldKey] ?? null;

                if ($q === 'Q1') {
                    if ($currCell) {
                        $newCells[$newKey] = $currCell;
                    }
                    continue;
                }

                $prevQ = $prevMap[$q] ?? null;
                $prevOldKey = $prevQ ? "{$yr}-{$prevQ}" : null;
                $hasPrevFiling = $prevOldKey && isset($periodKeysSet[$prevOldKey]);

                if (!$hasPrevFiling) {
                    if ($currCell) {
                        $newCells[$newKey] = [
                            'value' => null,
                            'raw_numeric' => null,
                            'normalized_numeric' => null,
                            'unit_family' => $currCell['unit_family'] ?? 'MONETARY',
                            'source_scale' => $currCell['source_scale'] ?? 1,
                            'fact_status' => 'UNAVAILABLE',
                            'period_basis' => 'DERIVED_QUARTER',
                            'source_cell' => $currCell['source_cell'],
                            'derived_from' => "{$currCell['source_cell']} (butuh {$prevOldKey})",
                            'filename' => $currCell['filename'],
                            'version_no' => $currCell['version_no'],
                        ];
                    }
                    continue;
                }

                $prevCell = $oldCells[$prevOldKey] ?? null;
                if (!$currCell || !in_array($currCell['fact_status'], ['VALID', 'EXPLICIT_ZERO'], true)) {
                    if ($currCell) {
                        $newCells[$newKey] = $currCell;
                    }
                    continue;
                }

                $unitFamily = $currCell['unit_family'] ?? 'MONETARY';
                if (!in_array($unitFamily, ['MONETARY', 'EPS'], true)) {
                    $newCells[$newKey] = $currCell;
                    continue;
                }

                $currNorm = (float)($currCell['normalized_numeric'] ?? 0.0);
                $prevNorm = ($prevCell && in_array($prevCell['fact_status'], ['VALID', 'EXPLICIT_ZERO'], true))
                    ? (float)($prevCell['normalized_numeric'] ?? 0.0)
                    : 0.0;

                $diffNorm = $currNorm - $prevNorm;
                $displayVal = ($unitFamily === 'MONETARY') ? ($diffNorm / $unitDivisor) : $diffNorm;
                $prevSrc = $prevCell ? $prevCell['source_cell'] : "{$prevOldKey}:0";

                $newCells[$newKey] = [
                    'value' => $displayVal,
                    'raw_numeric' => $diffNorm / max(1.0, (float)($currCell['source_scale'] ?? 1)),
                    'normalized_numeric' => $diffNorm,
                    'unit_family' => $unitFamily,
                    'source_scale' => $currCell['source_scale'],
                    'fact_status' => ($diffNorm == 0.0) ? 'EXPLICIT_ZERO' : 'VALID',
                    'period_basis' => 'DERIVED_QUARTER',
                    'source_cell' => $currCell['source_cell'],
                    'derived_from' => "{$currCell['source_cell']} ({$oldKey}) − {$prevSrc} ({$prevOldKey})",
                    'filename' => $currCell['filename'],
                    'version_no' => $currCell['version_no'],
                ];
            }

            $row['cells'] = $newCells;
        }
        unset($row);

        return [$newPeriods, $rowsByIdentity];
    }

    private function formatCell(object $line, object $filing, float $unitDivisor): array
    {
        $unitFamily = $line->unit_family ?? 'MONETARY';
        $normalized = $line->normalized_numeric !== null ? (float)$line->normalized_numeric : null;
        $displayValue = null;

        if ($normalized !== null) {
            $displayValue = ($unitFamily === 'MONETARY') ? ($normalized / $unitDivisor) : $normalized;
        }

        return [
            'value' => $displayValue,
            'raw_numeric' => $line->raw_numeric !== null ? (float)$line->raw_numeric : null,
            'normalized_numeric' => $normalized,
            'unit_family' => $unitFamily,
            'source_scale' => (float)($line->source_scale ?? 1),
            'fact_status' => $line->fact_status ?? 'NULL_EMPTY',
            'period_basis' => $line->period_basis ?? 'REPORTED_YTD',
            'source_cell' => $line->source_cell,
            'filename' => $filing->original_filename,
            'version_no' => (int)$filing->version_no,
        ];
    }
}

