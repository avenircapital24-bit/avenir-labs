<?php

namespace App\Services;

use App\Services\LaporanKeuangan\LaporanTertukar;
use App\Services\LaporanKeuangan\RincianPendapatan;
use App\Services\LaporanKeuangan\SusunanBaris;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DynamicFinancialStatementService
{
    /** Tanda lembar yang disimpan pembaca file versi 2: pembanding ikut, baris kembar terpisah, baris kosong tidak disimpan. */
    public const PARSER = 'PARSED_V2';

    /**
     * Simpan satu xlsx laporan keuangan IDX. Aman diulang: file yang sama tidak dibaca dua kali,
     * dan file yang dulu dibaca pembaca versi lama diisi ulang di tempatnya.
     *
     * @param  bool  $janganTimpa  biarkan laporan periode itu yang sudah tayang, file ini hanya disimpan
     */
    public function ingestXlsx(
        string $filePath,
        ?string $originalFilename = null,
        ?int $userId = null,
        bool $autoPublish = false,
        ?string $externalStorageUri = null,
        bool $janganTimpa = false
    ): array {
        if (!file_exists($filePath)) {
            return ['status' => 'error', 'message' => "File tidak ditemukan: {$filePath}"];
        }

        $sha256 = hash_file('sha256', $filePath);
        $dokumenLama = DB::table('fs_source_documents')->where('sha256', $sha256)->first();
        $filingLama = $dokumenLama ? DB::table('fs_filings')->where('source_document_id', $dokumenLama->id)->first() : null;
        if ($filingLama && !$this->perluDibacaUlang($filingLama->id)) {
            return [
                'status' => 'exists',
                'message' => 'Dokumen identik (SHA-256) sudah pernah di-ingest.',
                'document_id' => $dokumenLama->id,
                'filing_id' => $filingLama->id,
                'kode' => $filingLama->kode,
            ];
        }

        $parsed = $this->baca($filePath);
        if ($parsed['status'] !== 'ok') {
            return ['status' => 'error', 'message' => $parsed['message'] ?? 'Gagal mem-parsing XLSX.'];
        }
        if (!array_filter(array_column($parsed['statements'], 'chosen'))) {
            return ['status' => 'error', 'message' => 'Tidak ada lembar neraca, laba rugi, atau arus kas yang berisi angka.'];
        }

        $origName = $originalFilename ?: basename($filePath);
        $meta = $parsed['metadata'];
        $kode = strtoupper(trim((string)($meta['kode'] ?? '')));
        $fiscalYear = (int)($meta['fiscal_year'] ?? 0);
        $quarter = strtoupper(trim((string)($meta['quarter'] ?? 'Q1')));
        $periodEnd = $meta['period_end'] ?? null;

        // Nama file IDX memuat tahun buku dan periodenya; ini yang dipakai untuk emiten yang tahun bukunya tidak berakhir Desember.
        if (preg_match('/FinancialStatement-(\d{4})-(Tahunan|III|II|I)-([A-Z0-9]+)/i', $origName, $m) && strtoupper($m[3]) === $kode) {
            $fiscalYear = (int)$m[1];
            $quarter = ['I' => 'Q1', 'II' => 'Q2', 'III' => 'Q3', 'TAHUNAN' => 'FY'][strtoupper($m[2])];
        } elseif ($kode && preg_match('/^[A-Za-z0-9_]{12,}(\.xlsx)?$/', $origName)) {
            // Nama acak dari server atau arsip: pakai nama yang sama dengan di situs IDX.
            $origName = "FinancialStatement-{$fiscalYear}-" . (['Q1' => 'I', 'Q2' => 'II', 'Q3' => 'III'][$quarter] ?? 'Tahunan') . "-{$kode}.xlsx";
        }

        if (!$kode || !$fiscalYear || !$periodEnd) {
            return ['status' => 'error', 'message' => 'Metadata kode entitas, tahun fiskal, atau tanggal akhir periode tidak lengkap.'];
        }

        $periodKey = "{$fiscalYear}-{$quarter}";
        if ($externalStorageUri !== null && $externalStorageUri !== '') {
            // Google Drive / External Storage mode: simpan link eksternal tanpa menduplikasi file fisik ke server
            $storageUri = $externalStorageUri;
        } else {
            $storageUri = "fs-immutable/{$kode}/{$periodKey}/{$sha256}.xlsx";
            if (!Storage::disk('local')->exists($storageUri)) {
                Storage::disk('local')->put($storageUri, file_get_contents($filePath));
            }
        }

        return DB::transaction(function () use (
            $kode, $sha256, $origName, $storageUri, $parsed, $meta, $dokumenLama, $filingLama,
            $fiscalYear, $quarter, $periodKey, $periodEnd, $userId, $autoPublish, $janganTimpa
        ) {
            $now = now();
            $periodeIni = fn () => DB::table('fs_filings')->where('kode', $kode)->where('fiscal_year', $fiscalYear)->where('quarter', $quarter);

            $docId = $dokumenLama?->id ?? DB::table('fs_source_documents')->insertGetId([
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

            $sudahAdaLain = $periodeIni()->where('is_current_published', true)->whereNotIn('id', LaporanTertukar::ditahan($kode))
                ->when($filingLama, fn ($q) => $q->where('id', '!=', $filingLama->id))->exists();
            $tayang = $filingLama && $filingLama->is_current_published
                || $autoPublish && !($janganTimpa && $sudahAdaLain);
            $sebelumnya = $periodeIni()->where('is_current_published', true)->when($filingLama, fn ($q) => $q->where('id', '!=', $filingLama->id))->pluck('id')->all();
            if ($tayang) {
                $periodeIni()->update(['is_current_published' => false, 'updated_at' => $now]);
            }

            $isi = [
                'fiscal_year' => $fiscalYear,
                'quarter' => $quarter,
                'period_start' => $meta['period_start'] ?? null,
                'period_end' => $periodEnd,
                'currency' => $meta['currency'] ?? 'IDR',
                'raw_scale' => (int)($meta['raw_scale'] ?? 1),
                'audit_status' => $meta['audit_status'] ?? 'UNKNOWN',
                'consolidation' => $meta['consolidation'] ?? 'CONSOLIDATED',
                'status' => $status = $tayang ? 'PUBLISHED' : ($filingLama->status ?? 'PENDING_REVIEW'),
                'is_current_published' => $tayang,
                'metadata_json' => json_encode($meta['raw_fields'] ?? []),
                'updated_at' => $now,
            ];
            if ($filingLama) {
                $filingId = $filingLama->id;
                DB::table('fs_filings')->where('id', $filingId)->update($isi);
                $this->hapusLembar($filingId);
            } else {
                $filingId = DB::table('fs_filings')->insertGetId($isi + [
                    'source_document_id' => $docId,
                    'kode' => $kode,
                    'version_no' => 1 + (int)$periodeIni()->max('version_no'),
                    'created_at' => $now,
                ]);
            }

            foreach ($parsed['statements'] as $stmtType => $stmtInfo) {
                if ($chosen = $stmtInfo['chosen'] ?? null) {
                    $this->simpanLembar($filingId, $kode, $stmtType, $chosen, $fiscalYear, $quarter, $meta['period_start'] ?? null, $periodEnd, $now);
                }
            }

            $this->simpanCatatan($filingId, $parsed);

            // Nama berkasnya emiten lain dan angkanya tidak cocok dengan laporan lain emiten di sampul. Pembacanya sudah melewatinya; di sini cukup dijaga
            // supaya tidak menggantikan laporan yang benar. Yang belum ada pembandingnya diperiksa lagi tiap dibaca, jadi bisa lolos sendiri nanti.
            $ditahan = $tayang && in_array($filingId, LaporanTertukar::ditahan($kode), true);
            if ($ditahan && $sebelumnya) {
                DB::table('fs_filings')->where('id', $filingId)->update(['is_current_published' => false, 'status' => $status = 'PENDING_REVIEW']);
                DB::table('fs_filings')->whereIn('id', $sebelumnya)->update(['is_current_published' => true]);
            }

            DB::table('fs_review_events')->insert([
                'object_type' => 'fs_filings',
                'object_id' => $filingId,
                'action' => $ditahan ? 'HOLD_WRONG_ISSUER' : ($filingLama ? 'REINGEST' : ($tayang ? 'INGEST_AND_PUBLISH' : 'INGEST_PENDING_REVIEW')),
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
            ] + ($ditahan ? ['message' => "Ditahan untuk ditinjau: nama berkasnya " . LaporanTertukar::kodeDiNama($origName) . ", tapi sampulnya {$kode} dan angkanya tidak cocok dengan laporan {$kode} lainnya."] : []);
        });
    }

    private function baca(string $filePath): array
    {
        $keluar = shell_exec('python3 ' . escapeshellarg(base_path('scripts/parse_dynamic_fs_xlsx.py')) . ' ' . escapeshellarg($filePath));
        if (!$keluar) {
            return ['status' => 'error', 'message' => 'Parser XLSX mengembalikan output kosong.'];
        }
        $isi = json_decode($keluar, true);

        return is_array($isi) && isset($isi['status']) ? $isi : ['status' => 'error', 'message' => 'Gagal mem-parsing XLSX.'];
    }

    private function simpanCatatan(int $filingId, array $parsed): void
    {
        $labaRugi = [];
        foreach ($parsed['statements']['income']['chosen']['lines'] ?? [] as $l) {
            foreach ($l['facts'] as $f) {
                if (!$f['is_comparative'] && $f['raw_numeric'] !== null) {
                    $labaRugi[SusunanBaris::kunci($l['original_label_id'])] ??= (float) $f['raw_numeric'];
                }
            }
        }
        $r = RincianPendapatan::susun($parsed['notes'] ?? [], $labaRugi);
        $json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        DB::table('fs_notes')->updateOrInsert(['filing_id' => $filingId], [
            'isi' => $json((object) ($parsed['notes'] ?? [])),
            'daftar_lembar' => $json($parsed['sheet_names'] ?? []),
            'hasil' => $r['hasil'],
            'lembar_rincian' => $r['lembar'],
            'jumlah_jenis' => count($r['jenis']),
            'rincian' => $json($r['jenis']),
            'total' => $r['total'],
            'pendapatan' => $r['pendapatan'],
            'dibaca_pada' => now(),
        ]);
    }

    /** Ambil catatannya saja dari file laporan yang sudah tersimpan. Neraca, laba rugi, dan arus kasnya tidak disentuh. */
    public function lengkapiCatatan(int $filingId, string $filePath): array
    {
        $sha = DB::table('fs_filings as f')->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')->where('f.id', $filingId)->value('d.sha256');
        if (!$sha || $sha !== hash_file('sha256', $filePath)) {
            return ['status' => 'error', 'message' => 'File ini bukan file laporan yang tersimpan.'];
        }
        $isi = $this->baca($filePath);
        if ($isi['status'] === 'ok') {
            $this->simpanCatatan($filingId, $isi);
        }

        return $isi['status'] === 'ok' ? ['status' => 'exists', 'message' => 'Catatan dilengkapi.'] : ['status' => 'error', 'message' => $isi['message'] ?? 'Gagal mem-parsing XLSX.'];
    }

    private function perluDibacaUlang(int $filingId): bool
    {
        $status = DB::table('fs_filing_sheets')->where('filing_id', $filingId)->pluck('parse_status');

        return $status->isEmpty() || $status->contains(fn ($s) => $s !== self::PARSER);
    }

    private function hapusLembar(int $filingId): void
    {
        $lembar = DB::table('fs_filing_sheets')->where('filing_id', $filingId)->pluck('id');
        DB::table('fs_fact_values')->whereIn('source_line_id', fn ($q) => $q->select('id')->from('fs_source_lines')->whereIn('filing_sheet_id', $lembar))->delete();
        DB::table('fs_source_lines')->whereIn('filing_sheet_id', $lembar)->delete();
        DB::table('fs_filing_sheets')->whereIn('id', $lembar)->delete();
    }

    /** Simpan semua akun satu lembar: periode berjalan (kolom B) dan pembandingnya (kolom C). */
    private function simpanLembar(int $filingId, string $kode, string $jenis, array $lembar, int $tahun, string $kuartal, ?string $awal, string $akhir, $now): void
    {
        $waktu = ['created_at' => $now, 'updated_at' => $now];
        $sheetId = DB::table('fs_filing_sheets')->insertGetId([
            'filing_id' => $filingId,
            'statement_type' => $jenis,
            'sheet_name' => $lembar['sheet_name'],
            'worksheet_path' => $lembar['worksheet_path'],
            'chosen' => true,
            'numeric_fact_count' => (int)$lembar['numeric_fact_count'],
            'parse_status' => self::PARSER,
        ] + $waktu);

        $baris = collect($lembar['lines'])->keyBy('source_row');
        $susunan = SusunanBaris::susun($baris->map(fn ($l) => [
            'baris' => (int)$l['source_row'],
            'label' => $l['original_label_id'],
            'indent' => (int)$l['raw_indent'],
            'ada' => (bool)array_filter($l['facts'], fn ($f) => $f['raw_numeric'] !== null),
        ])->values()->all());

        $identitas = fn () => DB::table('fs_account_identities')->where('kode', $kode)->where('statement_type', $jenis)->pluck('id', 'stable_key');
        $ada = $identitas();
        $baru = array_filter($susunan, fn ($s) => !isset($ada[$s['kunci']]));
        foreach (array_chunk(array_keys($baru), 100) as $nomor) {
            DB::table('fs_account_identities')->insertOrIgnore(array_map(fn ($n) => [
                'kode' => $kode,
                'statement_type' => $jenis,
                'stable_key' => $susunan[$n]['kunci'],
                'display_label_id' => mb_substr($baris[$n]['original_label_id'], 0, 255),
                'display_label_en' => ($en = $baris[$n]['original_label_en']) ? mb_substr($en, 0, 255) : null,
                'status' => 'APPROVED',
                'version' => 1,
            ] + $waktu, $nomor));
        }
        $ada = $baru ? $identitas() : $ada;

        // Waktu simpan cukup dicatat di fs_filings, tidak diulang di tiap baris dan angka.
        foreach (array_chunk(array_keys($susunan), 100) as $nomor) {
            DB::table('fs_source_lines')->insert(array_map(fn ($n) => [
                'filing_sheet_id' => $sheetId,
                'source_row' => $n,
                'source_order' => (int)$baris[$n]['source_order'],
                'original_label_id' => mb_substr($baris[$n]['original_label_id'], 0, 512),
                'original_label_en' => ($en = $baris[$n]['original_label_en']) ? mb_substr($en, 0, 512) : null,
                'line_role' => $susunan[$n]['peran'],
                'raw_indent' => (int)$baris[$n]['raw_indent'],
                'account_identity_id' => $ada[$susunan[$n]['kunci']] ?? null,
            ], $nomor));
        }
        $id = DB::table('fs_source_lines')->where('filing_sheet_id', $sheetId)->pluck('id', 'source_row');
        foreach (collect($susunan)->filter(fn ($s) => $s['induk'] !== null)->map(fn ($s, $n) => $s + ['baris' => $n])->groupBy('induk') as $induk => $anak) {
            DB::table('fs_source_lines')->whereIn('id', $anak->map(fn ($s) => $id[$s['baris']])->all())->update(['parent_line_id' => $id[$induk]]);
        }

        // Pembanding neraca adalah akhir tahun sebelumnya, pembanding laba rugi dan arus kas adalah periode yang sama setahun sebelumnya.
        $setahunLalu = fn (?string $t) => $t ? \Illuminate\Support\Carbon::parse($t)->subYearNoOverflow()->toDateString() : null;
        $akhirBanding = $jenis === 'balance' && $kuartal !== 'FY'
            ? ($awal ? \Illuminate\Support\Carbon::parse($awal)->subDay()->toDateString() : ($tahun - 1) . '-12-31')
            : $setahunLalu($akhir);
        $periode = [
            0 => ["{$tahun}-{$kuartal}", $awal, $akhir],
            1 => [($tahun - 1) . '-' . ($jenis === 'balance' ? 'FY' : $kuartal), $setahunLalu($awal), $akhirBanding],
        ];
        $fakta = [];
        foreach ($susunan as $n => $s) {
            foreach ($baris[$n]['facts'] as $f) {
                [$kunci, $mulai, $selesai] = $periode[(int)$f['is_comparative']];
                $fakta[] = [
                    'source_line_id' => $id[$n],
                    'period_key' => $kunci,
                    'period_start' => $mulai,
                    'period_end' => $selesai,
                    'period_kind' => $f['period_kind'],
                    'period_basis' => $f['period_basis'],
                    'is_comparative' => (bool)$f['is_comparative'],
                    'source_cell' => $f['source_cell'],
                    'raw_cell_type' => $f['raw_cell_type'] ?? 'numeric',
                    'raw_numeric' => $f['raw_numeric'],
                    'normalized_numeric' => $f['normalized_numeric'],
                    'unit_family' => $f['unit_family'] ?? 'MONETARY',
                    'source_scale' => $f['source_scale'] ?? 1,
                    'fact_status' => $f['fact_status'] ?? 'VALID',
                ];
            }
        }
        foreach (array_chunk($fakta, 50) as $potong) {
            DB::table('fs_fact_values')->insert($potong);
        }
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

