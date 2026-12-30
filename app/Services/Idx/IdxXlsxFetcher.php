<?php

namespace App\Services\Idx;

use App\Services\DynamicFinancialStatementService;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Support\Facades\Http;
use Throwable;

class IdxXlsxFetcher
{
    public function __construct(
        private DynamicFinancialStatementService $dynamicService,
        private PengisiLaporan $pengisiLaporan,
    ) {}

    /**
     * Normalisasi label periode ke [direktori TW/Audit, kode nama berkas I/II/III/Tahunan].
     *
     * @return array{0: string, 1: string}|null
     */
    public static function normalizePeriod(string $period): ?array
    {
        $p = strtoupper(trim($period));

        return match (true) {
            in_array($p, ['I', 'Q1', '1Q', 'TW1'], true) => ['TW1', 'I'],
            in_array($p, ['II', 'Q2', '2Q', 'TW2'], true) => ['TW2', 'II'],
            in_array($p, ['III', 'Q3', '3Q', 'TW3'], true) => ['TW3', 'III'],
            in_array($p, ['TAHUNAN', 'ANNUAL', 'FY', 'AUDIT', 'IV', 'Q4', '4Q', 'TW4'], true) => ['Audit', 'Tahunan'],
            default => null,
        };
    }

    /**
     * Bangun URL resmi idx.id yang dapat diunduh langsung tanpa blokir Cloudflare www.idx.co.id.
     */
    public static function buildIdxIdUrl(string $ticker, int $year, string $period): ?string
    {
        $norm = self::normalizePeriod($period);
        $ticker = strtoupper(trim($ticker));
        if (! $norm || $ticker === '' || $year < 2000) {
            return null;
        }

        [$twDir, $roman] = $norm;

        return "https://idx.id/Portals/0/StaticData/ListedCompanies/Corporate_Actions/New_Info_JSX/Jenis_Informasi/01_Laporan_Keuangan/02_Soft_Copy_Laporan_Keuangan/Laporan%20Keuangan%20Tahun%20{$year}/{$twDir}/{$ticker}/FinancialStatement-{$year}-{$roman}-{$ticker}.xlsx";
    }

    /**
     * Cek ketersediaan file XLSX di idx.id dengan HEAD request ringan.
     */
    public function probeUrl(string $url): bool
    {
        try {
            $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->timeout(15)
                ->head($url);

            return $res->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Unduh file XLSX ke /tmp dengan aman, ingest ke DB, lalu langsung hapus file temp.
     *
     * @return array{status: string, message: string, url?: string, filing_id?: int|null}
     */
    public function fetchAndIngest(
        string $ticker,
        int $year,
        string $period,
        ?string $preferredUrl = null,
        bool $autoPublish = true
    ): array {
        if ($alasan = $this->pengisiLaporan->alasanBerhenti()) {
            return ['status' => 'skipped_busy', 'message' => "Ditunda ({$alasan})"];
        }

        $ticker = strtoupper(trim($ticker));
        $norm = self::normalizePeriod($period);
        $filename = $norm
            ? "FinancialStatement-{$year}-{$norm[1]}-{$ticker}.xlsx"
            : "{$ticker}-{$year}-{$period}.xlsx";

        $candidates = [];
        if ($idxIdUrl = self::buildIdxIdUrl($ticker, $year, $period)) {
            $candidates[] = $idxIdUrl;
        }
        if ($preferredUrl && ! in_array($preferredUrl, $candidates, true)) {
            $candidates[] = $preferredUrl;
        }

        if (empty($candidates)) {
            return ['status' => 'error', 'message' => "Periode tidak dikenal: {$period}"];
        }

        $tmpPath = sys_get_temp_dir() . '/idx_fetch_' . $ticker . '_' . $year . '_' . uniqid('', true) . '.xlsx';

        try {
            $downloadedUrl = null;
            $lastStatus = 0;

            foreach ($candidates as $url) {
                $response = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0',
                    'Accept' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,*/*',
                ])->timeout(30)->sink($tmpPath)->get($url);

                $lastStatus = $response->status();
                if ($response->successful() && is_file($tmpPath) && filesize($tmpPath) >= 1024) {
                    $magic = (string) @file_get_contents($tmpPath, false, null, 0, 2);
                    if ($magic === 'PK') {
                        $downloadedUrl = $url;
                        break;
                    }
                }
                @unlink($tmpPath);
            }

            if (! $downloadedUrl) {
                return [
                    'status' => $lastStatus === 404 ? 'not_found' : 'error',
                    'message' => "Gagal unduh XLSX (HTTP {$lastStatus})",
                ];
            }

            $res = $this->dynamicService->ingestXlsx($tmpPath, $filename, null, $autoPublish, $downloadedUrl);
            $status = ($res['status'] ?? '') === 'ok' ? 'ok' : 'error';

            return [
                'status' => $status,
                'message' => $res['message'] ?? ($status === 'ok' ? 'Berhasil masuk DB' : 'Gagal ingest'),
                'url' => $downloadedUrl,
                'filing_id' => $res['filing_id'] ?? null,
            ];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        } finally {
            @unlink($tmpPath);
        }
    }
}
