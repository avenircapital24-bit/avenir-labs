<?php

namespace Tests\Feature;

use App\Http\Controllers\AdTrackingController;
use App\Models\User;
use App\Services\GoogleAnalyticsDashboardService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProposalAdsReportingTest extends TestCase
{
    public function test_reports_use_closed_dates_and_keep_detail_failures_separate_from_zero(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 19)->setTime(2, 0));
        config(['services.google_analytics.oauth_client_path' => __FILE__, 'services.google_analytics.oauth_token_path' => __FILE__]);
        Cache::put('google_dashboard_oauth_access_token', 'fake-token', 60);
        Http::preventStrayRequests();
        Http::fake(function (ClientRequest $request) {
            if (str_contains($request->url(), 'searchconsole.googleapis.com')) {
                return Http::response(['rows' => []]);
            }
            if (str_ends_with($request->url(), ':runRealtimeReport') || isset($request['dimensions'])) {
                return Http::response([], 503);
            }

            return Http::response(['rows' => []]);
        });

        $service = app(GoogleAnalyticsDashboardService::class);
        $ga = $service->getAudienceReport(7);
        $gsc = $service->getSearchConsoleReport(28, 'news');

        $this->assertSame(['2026-12-12', '2026-12-18', 0, null, null, null], [
            $ga['start_date'], $ga['end_date'], $ga['sessions'], $ga['realtime_users'], $ga['channels'], $ga['top_pages'],
        ]);
        $this->assertSame(['2026-11-20', '2026-12-17', null], [$gsc['start_date'], $gsc['end_date'], $gsc['last_data_date']]);
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'searchconsole.googleapis.com')
            && $r['dataState'] === 'final' && $r['type'] === 'web' && $r['dimensionFilterGroups'][0]['filters'][0]['expression'] === '/news/');
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), ':runReport')
            && $r['dateRanges'] === [['startDate' => '2026-12-12', 'endDate' => '2026-12-18']]);
    }

    public function test_tracking_summary_and_csv_use_the_same_detail_events_and_closed_window(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_12_17_210000_create_ad_tracking_tables.php'))->up();
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 18)->setTime(12, 0));
        $campaignId = DB::table('ad_campaigns')->value('id');
        $event = ['campaign_id' => $campaignId, 'slot_key' => 'news_in_article', 'page_url' => '/news/test', 'event_type' => 'impression'];
        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/144.0'];
        foreach (['impression', 'impression', 'viewable', 'click'] as $type) {
            $this->postJson('/api/ads/track', array_replace($event, ['event_type' => $type]), $browser)->assertJson(['recorded' => true]);
        }
        $this->postJson('/api/ads/track', $event, ['User-Agent' => 'Googlebot'])->assertJson(['reason' => 'bot_filtered']);
        $this->postJson('/api/ads/track', $event, $browser + ['Referer' => 'https://researchavenir.com/news/test?preview=1'])->assertJson(['reason' => 'preview_filtered']);
        $this->postJson('/api/ads/track', array_replace($event, ['page_url' => '/news']), $browser)->assertJson(['reason' => 'slot_filtered']);

        $admin = new class extends User {
            public function hasAnyRole(...$roles): bool
            {
                return in_array('admin', $roles[0], true);
            }
        };
        $this->actingAs($admin)->postJson('/api/ads/track', $event, $browser)->assertJson(['reason' => 'internal_filtered']);

        foreach ([['/news', '2026-12-18'], ['/news/test', '2026-12-11'], ['/news/test', '2026-12-19']] as [$path, $date]) {
            DB::table('ad_events')->insert(array_replace($event, ['page_url' => $path, 'created_at' => $date.' 12:00:00']));
        }
        $this->travel(1)->day();
        $summary = AdTrackingController::getPerformanceSummary(7);
        $this->assertSame(['2026-12-12', '2026-12-18'], [$summary['start_date'], $summary['end_date']]);
        $this->assertSame(['impressions' => 2, 'viewable' => 1, 'clicks' => 1, 'ctr' => 50.0, 'viewability' => 50.0], $summary['totals']);

        $this->travel(1)->day();
        $csv = app(AdTrackingController::class)->exportCsv(Request::create('/admin/dashboard/ads-export?days=7&end_date=2026-12-18'));
        ob_start();
        $csv->sendContent();
        $rows = explode("\n", (string) ob_get_clean());
        $row = str_getcsv($rows[1], escape: '');
        $this->assertSame('2026-12-12 s/d 2026-12-18 (7 hari)', $row[0]);
        $this->assertSame(['2', '1', '50.0', '1', '50.00'], array_slice($row, 4, 5));
    }
}