<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdTrackingController extends Controller
{
    private const BOT_REGEX = '/bot|crawl|spider|slurp|bingpreview|lighthouse|pagespeed|headless|phantom|selenium|puppeteer|curl|wget|python-requests|pingdom|uptime|facebookexternalhit|whatsapp|telegrambot|discordbot/i';

    public static function getActiveNewsSlot(): ?array
    {
        if (!Schema::hasTable('ad_campaigns')) {
            return null;
        }

        $now = now();
        $campaign = DB::table('ad_campaigns')
            ->where('slot_key', 'news_in_article')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderByDesc('id')
            ->first();

        if (!$campaign) {
            return null;
        }

        return [
            'id' => (int) $campaign->id,
            'name' => $campaign->name,
            'slot_key' => $campaign->slot_key,
            'badge_text' => $campaign->badge_text ?: 'Sponsor',
            'title' => $campaign->title,
            'description' => $campaign->description,
            'cta_label' => $campaign->cta_label ?: 'Pelajari Selengkapnya',
            'target_url' => $campaign->target_url,
            'image_url' => $campaign->image_url,
        ];
    }

    /**
     * Record ad impression / viewable / click event (excluding bots & internal admin users).
     */
    public function track(Request $request)
    {
        $validated = $request->validate([
            'campaign_id' => 'nullable|integer',
            'slot_key' => 'required|string|max:64',
            'event_type' => 'required|in:impression,viewable,click',
            'page_url' => 'nullable|string|max:500',
        ]);

        if (!Schema::hasTable('ad_events')) {
            return response()->json(['recorded' => false, 'reason' => 'not_migrated'], 200);
        }

        $ua = (string) $request->userAgent();
        if ($ua === '' || preg_match(self::BOT_REGEX, $ua)) {
            return response()->json(['recorded' => false, 'reason' => 'bot_filtered'], 200);
        }

        $user = auth('web')->user() ?? $request->user();
        if ($user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'superadmin', 'tim_internal'])) {
            return response()->json(['recorded' => false, 'reason' => 'internal_filtered'], 200);
        }

        $referer = (string) $request->headers->get('referer', '');
        $pageUrl = (string) ($validated['page_url'] ?? $referer);
        if (str_contains($pageUrl, 'preview=') || str_contains($referer, 'preview=') || str_contains($pageUrl, '/admin')) {
            return response()->json(['recorded' => false, 'reason' => 'preview_filtered'], 200);
        }

        $campaign = self::getActiveNewsSlot();
        $path = parse_url($pageUrl, PHP_URL_PATH) ?: '';
        if (!$campaign || $campaign['id'] !== (int) ($validated['campaign_id'] ?? 0)
            || $campaign['slot_key'] !== $validated['slot_key'] || !preg_match('#^/news/[^/]+$#D', $path)) {
            return response()->json(['recorded' => false, 'reason' => 'slot_filtered'], 200);
        }

        $sessionId = $request->hasSession() ? $request->session()->getId() : $request->ip();
        $sessionHash = hash('sha256', (string) $sessionId);
        $ipHash = hash('sha256', (string) $request->ip());

        DB::table('ad_events')->insert([
            'campaign_id' => $validated['campaign_id'] ?? null,
            'slot_key' => $validated['slot_key'],
            'event_type' => $validated['event_type'],
            'page_url' => $path,
            'session_hash' => $sessionHash,
            'ip_hash' => $ipHash,
            'user_agent' => mb_substr($ua, 0, 255),
            'created_at' => now(),
        ]);

        return response()->json(['recorded' => true], 200);
    }

    /**
     * Summary stats for Admin Dashboard Panel 3 (Performa Iklan).
     */
    public static function getPerformanceSummary(int $days = 28, ?string $through = null): array
    {
        $days = in_array($days, [7, 28], true) ? $days : 28;
        $endDate = $through === null
            ? now('Asia/Jakarta')->subDay()->endOfDay()
            : \Illuminate\Support\Carbon::parse($through, 'Asia/Jakarta')->endOfDay();
        $startDate = $endDate->copy()->subDays($days - 1)->startOfDay();

        if (!Schema::hasTable('ad_campaigns') || !Schema::hasTable('ad_events')) {
            return [
                'days' => $days,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'totals' => [
                    'impressions' => 0,
                    'viewable' => 0,
                    'clicks' => 0,
                    'ctr' => 0.0,
                    'viewability' => 0.0,
                ],
                'campaigns' => [],
                'active_slot' => null,
            ];
        }

        $campaigns = DB::table('ad_campaigns')->orderByDesc('id')->get();
        $events = DB::table('ad_events')
            ->select(
                'campaign_id',
                'slot_key',
                DB::raw("SUM(CASE WHEN event_type = 'impression' THEN 1 ELSE 0 END) as impressions"),
                DB::raw("SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) as viewable"),
                DB::raw("SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) as clicks")
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->where('page_url', 'like', '/news/_%')
            ->groupBy('campaign_id', 'slot_key')
            ->get()
            ->keyBy(fn ($r) => ($r->campaign_id ?? '0') . ':' . $r->slot_key);

        $rows = [];
        $totalImp = 0;
        $totalViewable = 0;
        $totalClicks = 0;

        foreach ($campaigns as $campaign) {
            $stat = $events->get($campaign->id . ':' . $campaign->slot_key);
            $imp = (int) ($stat->impressions ?? 0);
            $viewable = (int) ($stat->viewable ?? 0);
            $clicks = (int) ($stat->clicks ?? 0);

            $totalImp += $imp;
            $totalViewable += $viewable;
            $totalClicks += $clicks;

            $rows[] = [
                'id' => (int) $campaign->id,
                'name' => $campaign->name,
                'slot_key' => $campaign->slot_key,
                'slot_label' => $campaign->slot_key === 'news_in_article' ? 'Halaman Berita (Bawah Artikel)' : $campaign->slot_key,
                'is_active' => (bool) $campaign->is_active,
                'badge_text' => $campaign->badge_text,
                'title' => $campaign->title,
                'description' => $campaign->description,
                'cta_label' => $campaign->cta_label,
                'target_url' => $campaign->target_url,
                'impressions' => $imp,
                'viewable' => $viewable,
                'clicks' => $clicks,
                'ctr' => $imp > 0 ? round(($clicks / $imp) * 100, 2) : 0.0,
                'viewability' => $imp > 0 ? round(($viewable / $imp) * 100, 1) : 0.0,
            ];
        }

        return [
            'days' => $days,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'totals' => [
                'impressions' => $totalImp,
                'viewable' => $totalViewable,
                'clicks' => $totalClicks,
                'ctr' => $totalImp > 0 ? round(($totalClicks / $totalImp) * 100, 2) : 0.0,
                'viewability' => $totalImp > 0 ? round(($totalViewable / $totalImp) * 100, 1) : 0.0,
            ],
            'campaigns' => $rows,
            'active_slot' => self::getActiveNewsSlot(),
        ];
    }

    /**
     * Export CSV Performa Iklan dengan periode jelas.
     */
    public function exportCsv(Request $request)
    {
        $days = in_array((int) $request->query('days', 28), [7, 28], true) ? (int) $request->query('days', 28) : 28;
        $validated = $request->validate([
            'end_date' => 'sometimes|required|date_format:Y-m-d|before_or_equal:' . now('Asia/Jakarta')->subDay()->toDateString(),
        ]);
        $summary = self::getPerformanceSummary($days, $validated['end_date'] ?? null);
        $periodLabel = "{$summary['start_date']} s/d {$summary['end_date']} ({$days} hari)";
        $filename = "performa-iklan-{$summary['start_date']}-to-{$summary['end_date']}.csv";

        return response()->streamDownload(function () use ($summary, $periodLabel) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM untuk Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Periode',
                'Kampanye',
                'Posisi Slot',
                'Status',
                'Iklan Tampil (Impressions)',
                'Tayangan Terlihat (Viewable >=50% 1s)',
                'Viewability (%)',
                'Klik (Clicks)',
                'CTR (%)',
                'Filter Data',
            ]);

            foreach ($summary['campaigns'] as $row) {
                fputcsv($out, [
                    $periodLabel,
                    $row['name'],
                    $row['slot_label'],
                    $row['is_active'] ? 'Aktif' : 'Nonaktif',
                    $row['impressions'],
                    $row['viewable'],
                    number_format($row['viewability'], 1, '.', ''),
                    $row['clicks'],
                    number_format($row['ctr'], 2, '.', ''),
                    'Detail berita; filter admin/internal historis belum terverifikasi',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Update active News ad slot campaign from Admin Dashboard.
     */
    public function updateCampaign(Request $request)
    {
        $validated = $request->validate([
            'id' => 'required|integer|exists:ad_campaigns,id',
            'name' => 'required|string|max:160',
            'badge_text' => 'nullable|string|max:40',
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:600',
            'cta_label' => 'required|string|max:60',
            'target_url' => 'required|string|max:500',
            'is_active' => 'required|boolean',
        ]);

        DB::table('ad_campaigns')
            ->where('id', $validated['id'])
            ->update([
                'name' => $validated['name'],
                'badge_text' => $validated['badge_text'] ?: 'Sponsor',
                'title' => $validated['title'],
                'description' => $validated['description'],
                'cta_label' => $validated['cta_label'],
                'target_url' => $validated['target_url'],
                'is_active' => (bool) $validated['is_active'],
                'updated_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'ads' => self::getPerformanceSummary((int) $request->input('days', 28)),
        ]);
    }
}
