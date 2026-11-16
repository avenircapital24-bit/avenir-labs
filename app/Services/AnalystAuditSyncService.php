<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AnalystAuditSyncService
{
    public const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/1WhNqy7VOMeNS3Pt-_98Yv_EEh040aFEJcaiSfYei1L0/export?format=csv&gid=881802577';
    protected const CACHE_TTL_SECONDS = 600; // 10 menit

    protected string $cachePath;

    public function __construct()
    {
        $this->cachePath = storage_path('app/terminal/analyst_audit_cache.csv');
    }

    /**
     * Dapatkan semua baris audit terstruktur dari Google Spreadsheet (atau cache lokal).
     *
     * @param bool $forceFresh Jika true, paksa unduh ulang dari Google Docs
     * @return array<int, array<string, mixed>>
     */
    public function getAuditData(bool $forceFresh = false): array
    {
        $csvContent = $this->fetchRawCsv($forceFresh);
        if (empty($csvContent)) {
            return [];
        }

        return $this->parseCsvContent($csvContent);
    }

    /**
     * Dapatkan baris audit khusus untuk satu emiten (misal: 'ASII', 'MEDC').
     *
     * @param string $ticker
     * @param bool $forceFresh
     * @return array<int, array<string, mixed>>
     */
    public function getAuditForTicker(string $ticker, bool $forceFresh = false): array
    {
        $cleanTicker = strtoupper(trim(preg_replace('/\s*\(.*?\)\s*/', '', $ticker)));
        $all = $this->getAuditData($forceFresh);

        return array_values(array_filter($all, function ($row) use ($cleanTicker) {
            return strtoupper(trim($row['ticker'])) === $cleanTicker;
        }));
    }

    /**
     * Unduh CSV dari Google Docs atau baca dari cache.
     */
    protected function fetchRawCsv(bool $forceFresh): string
    {
        $dir = dirname($this->cachePath);
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        if (!$forceFresh && File::exists($this->cachePath)) {
            $lastModified = File::lastModified($this->cachePath);
            if ((time() - $lastModified) < self::CACHE_TTL_SECONDS) {
                return (string)File::get($this->cachePath);
            }
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Avenir-Terminal-Audit/1.0',
            ])->timeout(20)->get(self::DEFAULT_SHEET_URL);

            if ($response->successful()) {
                $content = $response->body();
                if (!empty($content)) {
                    File::put($this->cachePath, $content);
                    return $content;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("AnalystAuditSyncService::fetchRawCsv failed: " . $e->getMessage());
        }

        if (File::exists($this->cachePath)) {
            return (string)File::get($this->cachePath);
        }

        return '';
    }

    /**
     * Parsing konten CSV menjadi array terstruktur dengan pembersihan format angka dan ticker.
     */
    protected function parseCsvContent(string $csvContent): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent));
        if (!$lines || count($lines) === 0) {
            return [];
        }

        $rows = array_map('str_getcsv', $lines);

        // Cari indeks header 'Ticker'
        $headerIdx = -1;
        foreach ($rows as $idx => $r) {
            if (isset($r[0]) && str_contains($r[0], 'Ticker')) {
                $headerIdx = $idx;
                break;
            }
        }

        if ($headerIdx === -1 || !isset($rows[$headerIdx])) {
            return [];
        }

        $dataRows = array_slice($rows, $headerIdx + 1);
        $currentTicker = '';
        $parsed = [];

        foreach ($dataRows as $r) {
            if (!$r || count($r) < 5) {
                continue;
            }

            $rawTicker = trim($r[0] ?? '');
            if ($rawTicker !== '') {
                $currentTicker = $rawTicker;
            }

            $cleanTicker = strtoupper(trim(preg_replace('/\s*\(.*?\)\s*/', '', $currentTicker)));
            $period = trim($r[2] ?? '');
            $category = trim($r[3] ?? '');
            $metricName = trim($r[4] ?? '');
            $stockbitVal = $this->parseIndonesianNumber($r[5] ?? '');
            $avenirVal = $this->parseIndonesianNumber($r[6] ?? '');
            $diffVal = $this->parseIndonesianNumber($r[7] ?? '');
            $variancePct = $this->parsePercentage($r[8] ?? '');
            $status = trim($r[9] ?? '');

            if ($metricName === '') {
                continue;
            }

            $parsed[] = [
                'ticker' => $cleanTicker,
                'ticker_raw' => $currentTicker,
                'no' => (int)trim($r[1] ?? '0'),
                'period' => $period,
                'category' => $category,
                'metric' => $metricName,
                'stockbit_val' => $stockbitVal,
                'avenir_val' => $avenirVal,
                'diff' => $diffVal,
                'variance_pct' => $variancePct,
                'status' => $status,
            ];
        }

        return $parsed;
    }

    /**
     * Konversi format angka Indonesia/Accounting ke float murni.
     * Contoh: "525.718,00" -> 525718.0, "(48,00)" -> -48.0, "-" -> null
     */
    public function parseIndonesianNumber(?string $val): ?float
    {
        if ($val === null) return null;
        $str = trim($val);
        if ($str === '' || $str === '-' || $str === '–') return null;

        $isNegative = false;
        if (str_starts_with($str, '(') && str_ends_with($str, ')')) {
            $isNegative = true;
            $str = substr($str, 1, -1);
        } elseif (str_starts_with($str, '-')) {
            $isNegative = true;
            $str = substr($str, 1);
        }

        // Hapus pemisah ribuan titik dan ganti desimal koma dengan titik
        $str = str_replace('.', '', $str);
        $str = str_replace(',', '.', $str);
        $str = trim(preg_replace('/[^0-9.]/', '', $str));

        if (!is_numeric($str)) return null;

        $num = (float)$str;
        return $isNegative ? -$num : $num;
    }

    /**
     * Konversi format persentase ("43,4%") ke float (43.4).
     */
    public function parsePercentage(?string $val): float
    {
        if ($val === null) return 0.0;
        $str = trim($val);
        $str = str_replace('%', '', $str);
        $str = str_replace('.', '', $str);
        $str = str_replace(',', '.', $str);

        return is_numeric($str) ? (float)$str : 0.0;
    }
}

