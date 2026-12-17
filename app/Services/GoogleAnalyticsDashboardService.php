<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleAnalyticsDashboardService
{
    private string $ga4PropertyId;
    private string $gscSiteUrl;
    private string $clientPath;
    private string $tokenPath;

    public function __construct()
    {
        $this->ga4PropertyId = (string) config('services.google_analytics.ga4_property_id', '538070303');
        $this->gscSiteUrl = (string) config('services.google_analytics.gsc_site_url', 'https://researchavenir.com/');
        $this->clientPath = (string) config('services.google_analytics.oauth_client_path', storage_path('app/google/oauth-client.json'));
        $this->tokenPath = (string) config('services.google_analytics.oauth_token_path', storage_path('app/google/oauth-token.json'));
    }

    public function isConfigured(): bool
    {
        return file_exists($this->clientPath) && file_exists($this->tokenPath);
    }

    private function getAccessToken(bool $forceRefresh = false): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }

        if ($forceRefresh) {
            Cache::forget('google_dashboard_oauth_access_token');
        }

        return Cache::remember('google_dashboard_oauth_access_token', 3000, function () {
            $clientRaw = json_decode((string) file_get_contents($this->clientPath), true);
            $client = $clientRaw['installed'] ?? $clientRaw['web'] ?? null;
            $token = json_decode((string) file_get_contents($this->tokenPath), true);

            if (empty($client['client_id']) || empty($client['client_secret']) || empty($token['refresh_token'])) {
                return null;
            }

            $response = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $client['client_id'],
                'client_secret' => $client['client_secret'],
                'refresh_token' => $token['refresh_token'],
                'grant_type' => 'refresh_token',
            ]);

            if (!$response->successful()) {
                Log::warning('Google OAuth token refresh failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            return $response->json('access_token');
        });
    }

    /**
     * Panel 1: Audiens Website dari GA4 Data API (7 / 28 hari).
     */
    public function getAudienceReport(int $days = 28, bool $forceRefresh = false): array
    {
        $days = in_array($days, [7, 28], true) ? $days : 28;
        $cacheKey = "admin_ga4_audience_{$this->ga4PropertyId}_{$days}";

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 600, function () use ($days) {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                return [
                    'connected' => false,
                    'property_id' => $this->ga4PropertyId,
                    'days' => $days,
                    'error' => 'Kredensial Google OAuth belum terpasang di server.',
                ];
            }

            $endpoint = "https://analyticsdata.googleapis.com/v1beta/properties/{$this->ga4PropertyId}:runReport";
            $startDate = "{$days}daysAgo";
            $endDate = 'today';

            // 1. Summary totals
            $summaryRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, [
                'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'screenPageViews'],
                    ['name' => 'activeUsers'],
                ],
            ]);

            if (!$summaryRes->successful()) {
                return [
                    'connected' => false,
                    'property_id' => $this->ga4PropertyId,
                    'days' => $days,
                    'error' => 'Gagal mengambil data GA4 (' . $summaryRes->status() . ').',
                ];
            }

            $summaryRow = $summaryRes->json('rows.0.metricValues', []);
            $sessions = (int) ($summaryRow[0]['value'] ?? 0);
            $pageviews = (int) ($summaryRow[1]['value'] ?? 0);
            $activeUsers = (int) ($summaryRow[2]['value'] ?? 0);

            // 2. Channel breakdown (Google Organik, Direct, Sosial, Referral, Lainnya)
            $channelRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, [
                'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
                'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'screenPageViews'],
                ],
                'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
            ]);

            $channelsMap = [
                'Google Organik' => ['key' => 'organic', 'label' => 'Google Organik', 'sessions' => 0, 'pageviews' => 0],
                'Direct' => ['key' => 'direct', 'label' => 'Direct', 'sessions' => 0, 'pageviews' => 0],
                'Sosial' => ['key' => 'social', 'label' => 'Sosial', 'sessions' => 0, 'pageviews' => 0],
                'Referral' => ['key' => 'referral', 'label' => 'Referral', 'sessions' => 0, 'pageviews' => 0],
                'Lainnya' => ['key' => 'other', 'label' => 'Lainnya', 'sessions' => 0, 'pageviews' => 0],
            ];

            if ($channelRes->successful()) {
                foreach ($channelRes->json('rows', []) as $row) {
                    $rawChannel = strtolower((string) ($row['dimensionValues'][0]['value'] ?? ''));
                    $rowSessions = (int) ($row['metricValues'][0]['value'] ?? 0);
                    $rowViews = (int) ($row['metricValues'][1]['value'] ?? 0);

                    if (str_contains($rawChannel, 'organic search')) {
                        $bucket = 'Google Organik';
                    } elseif ($rawChannel === 'direct') {
                        $bucket = 'Direct';
                    } elseif (str_contains($rawChannel, 'social')) {
                        $bucket = 'Sosial';
                    } elseif (str_contains($rawChannel, 'referral')) {
                        $bucket = 'Referral';
                    } else {
                        $bucket = 'Lainnya';
                    }

                    $channelsMap[$bucket]['sessions'] += $rowSessions;
                    $channelsMap[$bucket]['pageviews'] += $rowViews;
                }
            }

            // 3. Top pages
            $pagesRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, [
                'dateRanges' => [['startDate' => $startDate, 'endDate' => $endDate]],
                'dimensions' => [['name' => 'pagePath']],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'screenPageViews'],
                ],
                'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]],
                'limit' => 10,
            ]);

            $topPages = [];
            if ($pagesRes->successful()) {
                foreach ($pagesRes->json('rows', []) as $row) {
                    $topPages[] = [
                        'path' => (string) ($row['dimensionValues'][0]['value'] ?? '/'),
                        'sessions' => (int) ($row['metricValues'][0]['value'] ?? 0),
                        'pageviews' => (int) ($row['metricValues'][1]['value'] ?? 0),
                    ];
                }
            }

            // 4. Realtime active users (30 menit terakhir)
            $realtimeUsers = 0;
            $rtRes = Http::withToken($accessToken)->timeout(8)->post(
                "https://analyticsdata.googleapis.com/v1beta/properties/{$this->ga4PropertyId}:runRealtimeReport",
                ['metrics' => [['name' => 'activeUsers']]]
            );
            if ($rtRes->successful()) {
                $realtimeUsers = (int) ($rtRes->json('rows.0.metricValues.0.value') ?? 0);
            }

            return [
                'connected' => true,
                'property_id' => $this->ga4PropertyId,
                'measurement_id' => 'G-VVE4HBF826',
                'days' => $days,
                'sessions' => $sessions,
                'pageviews' => $pageviews,
                'active_users' => $activeUsers,
                'realtime_users' => $realtimeUsers,
                'channels' => array_values($channelsMap),
                'top_pages' => $topPages,
                'synced_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * Panel 2: Trafik Organik Google dari Search Console API (7 / 28 hari, Semua / Berita).
     */
    public function getSearchConsoleReport(int $days = 28, string $scope = 'all', bool $forceRefresh = false): array
    {
        $days = in_array($days, [7, 28], true) ? $days : 28;
        $scope = in_array($scope, ['all', 'news'], true) ? $scope : 'all';
        $cacheKey = "admin_gsc_report_{$days}_{$scope}";

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 900, function () use ($days, $scope) {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                return [
                    'connected' => false,
                    'site_url' => $this->gscSiteUrl,
                    'days' => $days,
                    'scope' => $scope,
                    'error' => 'Kredensial Google OAuth belum terpasang di server.',
                ];
            }

            $encodedSite = rawurlencode($this->gscSiteUrl);
            $endpoint = "https://searchconsole.googleapis.com/webmasters/v3/sites/{$encodedSite}/searchAnalytics/query";
            $endDate = now()->subDay()->toDateString();
            $startDate = now()->subDays($days)->toDateString();

            $filterGroups = $scope === 'news'
                ? [[
                    'filters' => [[
                        'dimension' => 'page',
                        'operator' => 'contains',
                        'expression' => '/news/',
                    ]],
                ]]
                : [];

            // 1. Daily totals + last available date
            $dailyPayload = [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => ['date'],
                'rowLimit' => 100,
            ];
            if (!empty($filterGroups)) {
                $dailyPayload['dimensionFilterGroups'] = $filterGroups;
            }

            $dailyRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, $dailyPayload);
            if (!$dailyRes->successful()) {
                return [
                    'connected' => false,
                    'site_url' => $this->gscSiteUrl,
                    'days' => $days,
                    'scope' => $scope,
                    'error' => 'Gagal mengambil data Search Console (' . $dailyRes->status() . ').',
                ];
            }

            $totalClicks = 0;
            $totalImpressions = 0;
            $weightedPosSum = 0.0;
            $lastDate = null;
            $dailySeries = [];

            foreach ($dailyRes->json('rows', []) as $row) {
                $date = (string) ($row['keys'][0] ?? '');
                $clicks = (int) ($row['clicks'] ?? 0);
                $impressions = (int) ($row['impressions'] ?? 0);
                $position = (float) ($row['position'] ?? 0);

                $totalClicks += $clicks;
                $totalImpressions += $impressions;
                $weightedPosSum += ($position * $impressions);

                if ($date !== '' && ($lastDate === null || $date > $lastDate)) {
                    $lastDate = $date;
                }

                $dailySeries[] = [
                    'date' => $date,
                    'clicks' => $clicks,
                    'impressions' => $impressions,
                    'ctr' => round(((float) ($row['ctr'] ?? 0)) * 100, 2),
                    'position' => round($position, 1),
                ];
            }

            $avgCtr = $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0;
            $avgPosition = $totalImpressions > 0 ? round($weightedPosSum / $totalImpressions, 1) : 0.0;

            // 2. Top pages for selected scope
            $pagesPayload = [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'dimensions' => ['page'],
                'rowLimit' => 10,
            ];
            if (!empty($filterGroups)) {
                $pagesPayload['dimensionFilterGroups'] = $filterGroups;
            }
            $pagesRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, $pagesPayload);
            $topPages = $this->mapGscPageRows($pagesRes->successful() ? $pagesRes->json('rows', []) : []);

            // 3. Top news specifically (selalu tersedia untuk daftar berita teratas)
            if ($scope === 'news') {
                $topNews = $topPages;
            } else {
                $newsRes = Http::withToken($accessToken)->timeout(12)->post($endpoint, [
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'dimensions' => ['page'],
                    'dimensionFilterGroups' => [[
                        'filters' => [[
                            'dimension' => 'page',
                            'operator' => 'contains',
                            'expression' => '/news/',
                        ]],
                    ]],
                    'rowLimit' => 10,
                ]);
                $topNews = $this->mapGscPageRows($newsRes->successful() ? $newsRes->json('rows', []) : []);
            }

            return [
                'connected' => true,
                'site_url' => $this->gscSiteUrl,
                'days' => $days,
                'scope' => $scope,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'last_data_date' => $lastDate,
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr' => $avgCtr,
                'position' => $avgPosition,
                'daily_series' => $dailySeries,
                'top_pages' => $topPages,
                'top_news' => $topNews,
                'synced_at' => now()->toIso8601String(),
            ];
        });
    }

    private function mapGscPageRows(array $rows): array
    {
        return array_map(function (array $row) {
            $fullUrl = (string) ($row['keys'][0] ?? '');
            $path = parse_url($fullUrl, PHP_URL_PATH) ?: $fullUrl;
            return [
                'url' => $fullUrl,
                'path' => $path,
                'clicks' => (int) ($row['clicks'] ?? 0),
                'impressions' => (int) ($row['impressions'] ?? 0),
                'ctr' => round(((float) ($row['ctr'] ?? 0)) * 100, 2),
                'position' => round((float) ($row['position'] ?? 0), 1),
            ];
        }, $rows);
    }
}
