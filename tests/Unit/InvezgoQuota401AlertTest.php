<?php

namespace Tests\Unit;

use App\Services\InvezgoApiService;
use App\Services\InvezgoQuotaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

class InvezgoQuota401AlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => 'uji', 'services.telegram.chat_id' => '-1']);
    }

    public function test_401_from_invezgo_is_tracked_and_triggers_expired_status_notification(): void
    {
        config()->set('services.invezgo.api_key', 'test-key');
        config()->set('services.invezgo.base_url', 'https://api.invezgo.com');
        config()->set('services.invezgo.monthly_limit', 30000);
        DB::table('api_sync_logs')->insert(['provider' => 'invezgo', 'endpoint' => '/analysis/summary/stock/BBCA', 'status' => 'success', 'credits_used' => 3424, 'created_at' => now(), 'updated_at' => now()]);

        Http::fake([
            'https://api.invezgo.com/*' => Http::response([
                'message' => 'Session expired',
                'error' => 'Unauthorized',
                'statusCode' => 401,
            ], 401),
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        Mail::fake();

        $api = new InvezgoApiService();
        $rows = $api->fetchBrokerSummary('BBCA', '2026-12-14', '2026-12-14');

        $this->assertSame([], $rows);
        $this->assertSame(401, $api->getLastResponseStatus());
        $this->assertSame(1, $api->getConsecutive401Count());

        $notifier = new InvezgoQuotaNotificationService();
        $res = $notifier->checkAndNotify(hit429: false, force: false, context: 'Test 401', hit401: true);

        $this->assertTrue($res['notified']);
        $this->assertSame('expired', $res['quota']['status']);
        $this->assertTrue($res['quota']['is_sufficient_for_tomorrow']);
        $this->assertSame(26575, $res['quota']['remaining']);
        $this->assertSame(29, $res['quota']['days_remaining']);
        $this->assertSame(1, $api->getRequestCount());
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains($request['text'], 'Estimasi kuota harian:</b> CUKUP')
            && str_contains($request['text'], 'HTTP 401 bukan bukti kuota habis')
            && !str_contains($request['text'], 'TIDAK CUKUP')
            && !str_contains($request['text'], 'top-up'));
        $this->assertTrue($res['channels']['email']);
    }

    public function test_retry_attempts_and_rate_limit_are_recorded_separately(): void
    {
        config(['services.invezgo.api_key' => 'test-key', 'services.invezgo.base_url' => 'https://api.invezgo.com', 'services.invezgo.monthly_limit' => 30000]);
        Http::preventStrayRequests();
        Http::fake(['https://api.invezgo.com/*' => Http::sequence()->push([], 503)->push([], 429)]);

        $api = new InvezgoApiService();
        $this->assertSame([], $api->fetchBrokerSummary('BBCA', '2026-12-18', '2026-12-18'));
        $this->assertSame(2, $api->getRequestCount());
        $this->assertSame(429, $api->getLastResponseStatus());
        $this->assertSame(['error', 'rate_limited'], DB::table('api_sync_logs')->where('provider', 'invezgo')->orderBy('id')->pluck('status')->all());
        $quota = app(InvezgoQuotaNotificationService::class)->getQuotaStatus(hit429: true);
        $this->assertSame('rate_limited', $quota['status']);
        $this->assertTrue($quota['is_sufficient_for_tomorrow']);
        $this->assertSame(29998, $quota['remaining']);
        Http::assertSentCount(2);
    }

    public function test_fresh_sync_preserves_existing_broker_data_on_unauthorized_response(): void
    {
        config(['services.invezgo.api_key' => 'test-key', 'services.invezgo.base_url' => 'https://api.invezgo.com']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.invezgo.com/*' => Http::response([], 401),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        Mail::fake();
        DB::table('master_stocks')->insert(['code' => 'BBCA', 'name' => 'Bank Central Asia']);
        DB::table('stock_prices')->insert(['kode' => 'BBCA', 'date' => '2026-12-18', 'volume' => 100]);
        DB::table('broker_summaries')->insert(['kode' => 'BBCA', 'date' => '2026-12-18', 'market' => 'RG', 'broker_code' => 'AA', 'buy_value' => 1000]);

        $this->artisan('broker:sync-from-invezgo', ['--ticker' => 'BBCA', '--date' => '2026-12-18', '--fresh' => true])->assertFailed();
        $this->assertDatabaseHas('broker_summaries', ['kode' => 'BBCA', 'broker_code' => 'AA', 'buy_value' => 1000]);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.telegram.org') && str_contains($request['text'], '0 emiten sukses, 1 error, 1 request'));
    }

    public function test_needs_sync_for_date_handles_missing_eod_partial_sync_and_completed_sync(): void
    {
        $date = '2026-12-18';
        $this->assertFalse(\App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate($date));

        // Masukkan 10 emiten aktif + 1 waran + 1 indeks
        foreach (['BBCA', 'BBRI', 'BMRI', 'TLKM', 'ASII', 'UNVR', 'ICBP', 'INDF', 'KLBF', 'ADRO', 'BBCA-W', 'IHSG'] as $code) {
            DB::table('stock_prices')->insert(['kode' => $code, 'date' => $date, 'volume' => 1000]);
        }

        // Belum ada broker_summaries -> perlu sync
        $this->assertTrue(\App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate($date));

        // Simulasi partial sync (baru 2 dari 10 emiten) -> masih perlu sync
        foreach (['BBCA', 'BBRI'] as $code) {
            DB::table('broker_summaries')->insert(['kode' => $code, 'date' => $date, 'market' => 'RG', 'broker_code' => 'YP', 'buy_value' => 1000]);
        }
        $this->assertTrue(\App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate($date));

        // Lengkapi hingga 9 dari 10 emiten (90%) -> dianggap selesai, tidak perlu retry lagi
        foreach (['BMRI', 'TLKM', 'ASII', 'UNVR', 'ICBP', 'INDF', 'KLBF'] as $code) {
            DB::table('broker_summaries')->insert(['kode' => $code, 'date' => $date, 'market' => 'RG', 'broker_code' => 'YP', 'buy_value' => 1000]);
        }
        $this->assertFalse(\App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand::needsSyncForDate($date));
    }
}
