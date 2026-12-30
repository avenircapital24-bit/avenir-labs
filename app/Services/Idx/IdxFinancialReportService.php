<?php

namespace App\Services\Idx;

use App\Models\IdxFinancialReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class IdxFinancialReportService
{
    public const IDX_API_URL = 'https://www.idx.co.id/primary/ListedCompany/GetFinancialReport';
    public const IDX_PAGE_URL = 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/';
    public const CACHE_KEY_LAST_CHECKED = 'idx_fin_rep_last_checked_at';
    public const COOLDOWN_MINUTES = 5;

    /**
     * Cache list of newly created reports during current execution.
     *
     * @var array
     */
    protected array $lastCreatedReports = [];

    /**
     * Fetch latest financial reports from IDX.
     *
     * @param int $pageSize
     * @param string|null $year
     * @param string|null $period
     * @param bool $force
     * @return array
     */
    public function fetchLatestReports(
        int $pageSize = 50,
        ?string $year = null,
        ?string $period = null,
        bool $force = false
    ): array {
        $lastChecked = Cache::get(self::CACHE_KEY_LAST_CHECKED);
        if (!$force && $lastChecked && Carbon::parse($lastChecked)->addMinutes(self::COOLDOWN_MINUTES)->isFuture()) {
            $nextAvailable = Carbon::parse($lastChecked)->addMinutes(self::COOLDOWN_MINUTES)->diffForHumans();
            return [
                'status' => 'cooldown',
                'message' => "Pengecekan baru saja dilakukan. Harap tunggu ({$nextAvailable}).",
                'new_count' => 0,
                'total_fetched' => 0,
                'last_checked_at' => $lastChecked,
            ];
        }

        $targetYear = $year ?: (string) date('Y');
        
        $params = [
            'indexFrom' => 1,
            'pageSize' => $pageSize,
            'year' => $targetYear,
            'reportType' => 'rdf',
            'sortOrder' => 'desc',
        ];

        if ($period) {
            $idxPeriodParam = match(strtolower($period)) {
                'q1' => 'tw1',
                'q2' => 'tw2',
                'q3' => 'tw3',
                'q4', 'tahunan', 'fy' => 'audit',
                default => strtolower($period),
            };
            $params['period'] = $idxPeriodParam;
        }

        $headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
            'Accept' => 'application/json, text/plain, */*',
            'Referer' => self::IDX_PAGE_URL,
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            'Sec-Fetch-Dest' => 'empty',
            'Sec-Fetch-Mode' => 'cors',
            'Sec-Fetch-Site' => 'same-origin',
        ];

        $customCookie = env('IDX_COOKIE');
        if (!$customCookie && \Illuminate\Support\Facades\Schema::hasTable('settings')) {
            $customCookie = \App\Models\Setting::getValue('idx_cookie');
        }
        if ($customCookie) {
            $headers['Cookie'] = $customCookie;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout(20)
                ->get(self::IDX_API_URL, $params);

            if (!$response->successful()) {
                Log::warning('IDX Financial Report fetch HTTP error: ' . $response->status(), [
                    'body' => substr($response->body(), 0, 500)
                ]);

                $errorMessage = $response->status() === 403
                    ? 'Server IDX saat ini membatasi akses (Cloudflare Challenge). Silakan coba lagi nanti atau buka halaman IDX secara langsung.'
                    : 'Gagal mengambil data dari server IDX (Status HTTP: ' . $response->status() . ').';

                return [
                    'status' => 'error',
                    'message' => $errorMessage,
                    'new_count' => 0,
                    'total_fetched' => 0,
                    'last_checked_at' => $lastChecked,
                ];
            }

            $data = $response->json();
            $results = $data['Results'] ?? $data['data'] ?? [];

            // If empty and default to current year in early months (Jan-March), fallback try previous year
            if (empty($results) && !$year && date('n') <= 4) {
                $prevYear = (string) (date('Y') - 1);
                $params['year'] = $prevYear;
                $fallbackResponse = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept' => 'application/json, text/plain, */*',
                    'Referer' => self::IDX_PAGE_URL,
                ])
                ->timeout(20)
                ->get(self::IDX_API_URL, $params);

                if ($fallbackResponse->successful()) {
                    $fallbackData = $fallbackResponse->json();
                    $results = $fallbackData['Results'] ?? $fallbackData['data'] ?? [];
                }
            }

            $this->lastCreatedReports = [];
            $newCount = 0;
            $totalFetched = count($results);

            foreach ($results as $item) {
                $created = $this->processReportItem($item);
                if ($created) {
                    $newCount++;
                }
            }

            $nowString = now()->toIso8601String();
            Cache::put(self::CACHE_KEY_LAST_CHECKED, $nowString, now()->addHours(24));

            if ($newCount > 0) {
                $status = 'success';
                $message = "Berhasil menemukan {$newCount} laporan keuangan baru dari BEI/IDX!";

                $ingestResults = $this->autoIngestCreatedReports($this->lastCreatedReports);

                // Kirim notifikasi Telegram otomatis ke grup AVENIR MONITORING
                $this->sendTelegramNotification($this->lastCreatedReports, false, $ingestResults);
            } else {
                $status = 'info';
                $latestReport = IdxFinancialReport::latestPublished()->first();
                $latestDateStr = $latestReport && $latestReport->published_at
                    ? Carbon::parse($latestReport->published_at)->locale('id')->translatedFormat('d F Y, H:i') . ' WIB'
                    : null;

                if ($latestDateStr) {
                    $message = "Belum ada pembaruan laporan keuangan baru dari BEI/IDX sejak rilis terakhir ({$latestDateStr}). Seluruh data laporan saat ini sudah mutakhir.";
                } else {
                    $message = "Pengecekan selesai. Tidak ada laporan keuangan baru yang diunggah di BEI/IDX.";
                }
            }

            return [
                'status' => $status,
                'message' => $message,
                'new_count' => $newCount,
                'total_fetched' => $totalFetched,
                'last_checked_at' => $nowString,
            ];

        } catch (\Throwable $e) {
            Log::error('IDX Financial Report fetch Exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $friendlyMessage = 'Gagal terhubung ke server IDX. Pastikan koneksi internet stabil atau silakan coba beberapa saat lagi.';
            if (str_contains(strtolower($e->getMessage()), 'timeout') || str_contains(strtolower($e->getMessage()), 'timed out')) {
                $friendlyMessage = 'Permintaan ke server IDX melebihi batas waktu (timeout). Silakan coba lagi beberapa saat.';
            }

            return [
                'status' => 'error',
                'message' => $friendlyMessage,
                'new_count' => 0,
                'total_fetched' => 0,
                'last_checked_at' => $lastChecked,
            ];
        }
    }

    /**
     * Process and persist a single report item from IDX response.
     */
    public function processReportItem(array $item): bool
    {
        $ticker = trim($item['KodeEmiten'] ?? $item['kode_emiten'] ?? $item['ticker'] ?? '');
        if (empty($ticker)) {
            return false;
        }

        $emitenName = trim($item['NamaEmiten'] ?? $item['nama_emiten'] ?? $item['emiten_name'] ?? $ticker);
        $year = (string) ($item['Tahun'] ?? $item['tahun'] ?? $item['year'] ?? date('Y'));
        $rawPeriod = trim($item['Quartil'] ?? $item['quartil'] ?? $item['Periode'] ?? $item['periode'] ?? $item['period'] ?? '');

        // Attachments parsing - capture official XLSX and PDF documents
        $attachments = $item['Attachments'] ?? $item['attachments'] ?? [];
        $xlsxFileName = null;
        $xlsxFileUrl = null;
        $pdfFileName = null;
        $pdfFileUrl = null;

        foreach ($attachments as $att) {
            $fileName = trim($att['File_Name'] ?? $att['file_name'] ?? $att['fileName'] ?? '');
            $filePath = trim($att['File_Path'] ?? $att['file_path'] ?? $att['filePath'] ?? '');
            $cleanName = strtolower(str_replace([' ', '_', '-'], '', $fileName ?: basename($filePath)));
            $fileType = strtolower($att['File_Type'] ?? $att['file_type'] ?? pathinfo($fileName, PATHINFO_EXTENSION));

            $fullUrl = $this->buildFullFileUrl($filePath);

            // XLSX / XLS files
            if (in_array($fileType, ['xlsx', 'xls']) || str_ends_with(strtolower($fileName), '.xlsx') || str_ends_with(strtolower($fileName), '.xls')) {
                $isOfficialFinancialStatement = str_contains($cleanName, 'financialstatement');
                if ($isOfficialFinancialStatement) {
                    $xlsxFileName = $fileName ?: basename($filePath);
                    $xlsxFileUrl = $fullUrl;
                } elseif (!$xlsxFileUrl) {
                    $xlsxFileName = $fileName ?: basename($filePath);
                    $xlsxFileUrl = $fullUrl;
                }
            }

            // PDF files
            if ($fileType === 'pdf' || str_ends_with(strtolower($fileName), '.pdf')) {
                if (!$pdfFileUrl || str_contains($cleanName, 'financialstatement') || str_contains($cleanName, 'laporankeuangan')) {
                    $pdfFileName = $fileName ?: basename($filePath);
                    $pdfFileUrl = $fullUrl;
                }
            }
        }

        // Normalize period (I -> Q1, II -> Q2, III -> Q3, Audit/Tahunan -> Tahunan)
        $period = $this->normalizePeriod($rawPeriod, $xlsxFileName);
        $reportTitle = trim($item['JudulLaporan'] ?? $item['judul_laporan'] ?? $item['title'] ?? "Laporan Keuangan {$ticker} {$period} {$year}");

        // Parse publication date
        $publishedAt = null;
        $rawDate = $item['TanggalPublikasi'] ?? $item['File_Modified'] ?? $item['published_at'] ?? $item['created_at'] ?? null;
        if ($rawDate) {
            try {
                $publishedAt = Carbon::parse($rawDate);
            } catch (\Exception $e) {
                $publishedAt = now();
            }
        } else {
            $publishedAt = now();
        }

        // Deduplication check: check if this report entry already exists
        $existing = IdxFinancialReport::where('ticker', $ticker)
            ->where('year', $year)
            ->where('period', $period)
            ->when($xlsxFileName, function ($q) use ($xlsxFileName) {
                return $q->where('xlsx_file_name', $xlsxFileName);
            })
            ->first();

        if ($existing) {
            return false;
        }

        $report = IdxFinancialReport::create([
            'ticker' => strtoupper($ticker),
            'emiten_name' => $emitenName,
            'year' => $year,
            'period' => $period,
            'report_title' => $reportTitle,
            'xlsx_file_name' => $xlsxFileName,
            'xlsx_file_url' => $xlsxFileUrl,
            'pdf_file_name' => $pdfFileName,
            'pdf_file_url' => $pdfFileUrl,
            'idx_source_url' => self::IDX_PAGE_URL,
            'published_at' => $publishedAt,
            'is_read' => false,
        ]);

        $this->lastCreatedReports[] = $report;

        return true;
    }

    /**
     * Build full absolute URL for IDX file path.
     */
    protected function buildFullFileUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return 'https://www.idx.co.id' . (str_starts_with($path, '/') ? '' : '/') . $path;
    }

    /**
     * Normalize period label to standard format (Q1, Q2, Q3, Tahunan).
     */
    public function normalizePeriod(?string $period, ?string $fileName = null): string
    {
        // 1. Try parsing from period / quartil string if provided
        if (!empty($period)) {
            $clean = strtolower(trim($period));

            // Direct match for Roman numerals or digits (I -> Q1, II -> Q2, III -> Q3)
            if ($clean === 'i' || $clean === '1' || $clean === 'tw1' || $clean === 'tw 1' || $clean === 'tw-1' || $clean === 'triwulan 1' || $clean === 'triwulan i' || $clean === 'q1' || $clean === 'quartil 1' || $clean === 'quartil i') {
                return 'Q1';
            }
            if ($clean === 'ii' || $clean === '2' || $clean === 'tw2' || $clean === 'tw 2' || $clean === 'tw-2' || $clean === 'triwulan 2' || $clean === 'triwulan ii' || $clean === 'q2' || $clean === 'quartil 2' || $clean === 'quartil ii') {
                return 'Q2';
            }
            if ($clean === 'iii' || $clean === '3' || $clean === 'tw3' || $clean === 'tw 3' || $clean === 'tw-3' || $clean === 'triwulan 3' || $clean === 'triwulan iii' || $clean === 'q3' || $clean === 'quartil 3' || $clean === 'quartil iii') {
                return 'Q3';
            }
            if ($clean === 'iv' || $clean === '4' || $clean === 'tw4' || $clean === 'tw 4' || $clean === 'tw-4' || $clean === 'triwulan 4' || $clean === 'triwulan iv' || $clean === 'q4' || $clean === 'quartil 4' || $clean === 'quartil iv') {
                return 'Tahunan';
            }

            // Regex checks
            if (preg_match('/\b(q1|tw[\s\-_]*1|tw[\s\-_]*i|triwulan[\s\-_]*1|triwulan[\s\-_]*i|kuartal[\s\-_]*1|kuartal[\s\-_]*i|quartil[\s\-_]*1|quartil[\s\-_]*i)\b/i', $clean)) {
                return 'Q1';
            }
            if (preg_match('/\b(q2|tw[\s\-_]*2|tw[\s\-_]*ii|triwulan[\s\-_]*2|triwulan[\s\-_]*ii|kuartal[\s\-_]*2|kuartal[\s\-_]*ii|quartil[\s\-_]*2|quartil[\s\-_]*ii)\b/i', $clean)) {
                return 'Q2';
            }
            if (preg_match('/\b(q3|tw[\s\-_]*3|tw[\s\-_]*iii|triwulan[\s\-_]*3|triwulan[\s\-_]*iii|kuartal[\s\-_]*3|kuartal[\s\-_]*iii|quartil[\s\-_]*3|quartil[\s\-_]*iii)\b/i', $clean)) {
                return 'Q3';
            }
            if (preg_match('/audit|tahunan|annual|fy/i', $clean)) {
                return 'Tahunan';
            }
        }

        // 2. Fallback: Parse from filename if available (e.g. FinancialStatement-2026-II-BBCA.xlsx)
        if (!empty($fileName)) {
            $cleanFile = strtolower(basename($fileName));
            if (preg_match('/financialstatement-\d{4}-(i|1)-/i', $cleanFile)) {
                return 'Q1';
            }
            if (preg_match('/financialstatement-\d{4}-(ii|2)-/i', $cleanFile)) {
                return 'Q2';
            }
            if (preg_match('/financialstatement-\d{4}-(iii|3)-/i', $cleanFile)) {
                return 'Q3';
            }
            if (preg_match('/financialstatement-\d{4}-(iv|4|tahunan|audit)-/i', $cleanFile)) {
                return 'Tahunan';
            }
        }

        return 'Tahunan';
    }

    /**
     * Get count of unread reports.
     */
    public function getUnreadCount(): int
    {
        return IdxFinancialReport::unread()->count();
    }

    /**
     * Get recent unread reports for notification dropdown.
     */
    public function getRecentUnread(int $limit = 5): Collection
    {
        return IdxFinancialReport::unread()
            ->latestPublished()
            ->take($limit)
            ->get();
    }

    /**
     * Mark single report as read.
     */
    public function markAsRead(int|string $id): bool
    {
        $report = IdxFinancialReport::find($id);
        if ($report) {
            return $report->markAsRead();
        }
        return false;
    }

    /**
     * Mark selected reports as read.
     *
     * @param array $ids
     * @return int
     */
    public function markSelectedAsRead(array $ids): int
    {
        if (empty($ids)) {
            return 0;
        }

        return IdxFinancialReport::whereIn('id', $ids)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Mark all unread reports as read.
     */
    public function markAllAsRead(): int
    {
        return IdxFinancialReport::unread()->update([
            'is_read' => true,
            'read_at' => now(),
        ]);
    }

    /**
     * Get last checked status and remaining cooldown seconds.
     */
    public function getLastCheckedInfo(): array
    {
        $lastChecked = Cache::get(self::CACHE_KEY_LAST_CHECKED);
        $canCheckNow = true;
        $cooldownRemainingSeconds = 0;

        if ($lastChecked) {
            $nextAvailable = Carbon::parse($lastChecked)->addMinutes(self::COOLDOWN_MINUTES);
            if ($nextAvailable->isFuture()) {
                $canCheckNow = false;
                $cooldownRemainingSeconds = now()->diffInSeconds($nextAvailable, false);
            }
        }

        return [
            'last_checked_at' => $lastChecked ? Carbon::parse($lastChecked)->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : null,
            'can_check_now' => $canCheckNow,
            'cooldown_seconds' => max(0, $cooldownRemainingSeconds),
        ];
    }

    /**
     * Unduh dan ingest otomatis file XLSX laporan baru ke DB dengan pengaman server.
     *
     * @return array<string, array{status: string, message: string}>
     */
    private function autoIngestCreatedReports(array $reports): array
    {
        if (! config('services.laporan_keuangan.auto_fetch_idx', true) || empty($reports)) {
            return [];
        }

        $results = [];
        try {
            $fetcher = app(IdxXlsxFetcher::class);
            foreach ($reports as $rep) {
                $ticker = strtoupper((string) (is_object($rep) ? ($rep->ticker ?? '') : ($rep['ticker'] ?? '')));
                $period = (string) (is_object($rep) ? ($rep->period ?? '') : ($rep['period'] ?? ''));
                $year = (int) (is_object($rep) ? ($rep->year ?? 0) : ($rep['year'] ?? 0));
                $xlsxUrl = is_object($rep) ? ($rep->xlsx_file_url ?? null) : ($rep['xlsx_file_url'] ?? null);
                if ($ticker === '' || $year < 2000 || $period === '') {
                    continue;
                }

                $res = $fetcher->fetchAndIngest($ticker, $year, $period, $xlsxUrl);
                $results["{$ticker}|{$period}|{$year}"] = $res;

                if (($res['status'] ?? '') === 'skipped_busy') {
                    break;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Auto-ingest IDX XLSX gagal: ' . $e->getMessage());
        }

        return $results;
    }

    /**
     * Send notification to Telegram monitoring group.
     *
     * @param array $reports
     * @param bool $isTest
     * @param array<string, array{status: string, message: string}> $ingestResults
     * @return bool
     */
    public function sendTelegramNotification(array $reports, bool $isTest = false, array $ingestResults = []): bool
    {
        $botToken = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (empty($botToken) || empty($chatId)) {
            Log::info('Telegram notification skipped: bot_token or chat_id is empty.');
            return false;
        }

        if (empty($reports) && !$isTest) {
            return false;
        }

        $count = count($reports);
        $timeStr = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') . ' WIB';

        if ($isTest) {
            $message = "🧪 <b>TEST NOTIFIKASI TELEGRAM — AVENIR MONITORING</b>\n\n";
            $message .= "✅ Integrasi notifikasi Laporan Keuangan IDX berhasil terhubung!\n";
            $message .= "🕒 <b>Waktu:</b> {$timeStr}\n\n";
            $message .= "ℹ️ <i>Setiap kali emiten IDX merilis laporan keuangan baru, notifikasi beserta link unduh file XLSX akan otomatis dikirimkan ke grup ini.</i>\n\n";
            $message .= "👉 <a href=\"https://researchavenir.com/admin/idx-financial-reports\">Buka Monitoring Lapkeu IDX</a>";
        } else {
            $message = "🔔 <b>LAPORAN KEUANGAN BARU IDX TERDETEKSI!</b>\n\n";
            $message .= "🕒 <b>Waktu:</b> {$timeStr}\n";
            $message .= "📊 <b>Total Ditemukan:</b> {$count} Laporan Baru\n\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━━━━━\n";

            $maxItems = 10;
            $itemsToShow = array_slice($reports, 0, $maxItems);

            foreach ($itemsToShow as $rep) {
                $ticker = is_object($rep) ? ($rep->ticker ?? '') : ($rep['ticker'] ?? '');
                $emitenName = is_object($rep) ? ($rep->emiten_name ?? '') : ($rep['emiten_name'] ?? '');
                $period = is_object($rep) ? ($rep->period ?? '') : ($rep['period'] ?? '');
                $year = is_object($rep) ? ($rep->year ?? '') : ($rep['year'] ?? '');
                $xlsxUrl = is_object($rep) ? ($rep->xlsx_file_url ?? '') : ($rep['xlsx_file_url'] ?? '');
                $xlsxName = is_object($rep) ? ($rep->xlsx_file_name ?? '') : ($rep['xlsx_file_name'] ?? '');
                $pdfUrl = is_object($rep) ? ($rep->pdf_file_url ?? '') : ($rep['pdf_file_url'] ?? '');

                $message .= "🏢 <b>[{$ticker}] {$emitenName}</b>\n";
                $message .= "📅 <b>Periode:</b> {$period} {$year}\n";
                if ($xlsxUrl) {
                    $linkName = $xlsxName ?: "Download {$ticker}-{$period}-{$year}.xlsx";
                    $message .= "📥 <b>File XLSX:</b> <a href=\"{$xlsxUrl}\">{$linkName}</a>\n";
                }
                if ($pdfUrl) {
                    $message .= "📄 <b>File PDF:</b> <a href=\"{$pdfUrl}\">Download PDF</a>\n";
                }
                if (isset($ingestResults["{$ticker}|{$period}|{$year}"])) {
                    $ing = $ingestResults["{$ticker}|{$period}|{$year}"];
                    $icon = ($ing['status'] ?? '') === 'ok' ? '✅' : '⚠️';
                    $message .= "⚙️ <b>Auto-Ingest Server:</b> {$icon} {$ing['message']}\n";
                }
                $message .= "━━━━━━━━━━━━━━━━━━━━━━━━\n";
            }

            if ($count > $maxItems) {
                $remaining = $count - $maxItems;
                $message .= "<i>...dan {$remaining} laporan emiten lainnya.</i>\n\n";
            }

            $message .= "\n👉 <i>Silakan unduh file XLSX dan lakukan upload di Admin Panel:</i>\n";
            $message .= "• <a href=\"https://researchavenir.com/admin/financial-ratios\">Menu Upload Financial Statement</a>\n";
            $message .= "• <a href=\"https://researchavenir.com/admin/idx-financial-reports\">Buka Monitoring Lapkeu IDX</a>\n";
        }

        try {
            $response = Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => false,
            ]);

            $json = $response->json();
            if (!$response->successful() && !empty($json['parameters']['migrate_to_chat_id'])) {
                $migratedId = (string) $json['parameters']['migrate_to_chat_id'];
                Log::info("Telegram chat ID migrated to {$migratedId}, retrying send...");
                $retryResponse = Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id' => $migratedId,
                    'text' => $message,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => false,
                ]);
                return $retryResponse->successful();
            }

            if (!$response->successful()) {
                Log::warning('Telegram send failed: ' . $response->body());
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Telegram notification error: ' . $e->getMessage());
            return false;
        }
    }
}
