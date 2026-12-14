<?php

namespace Tests\Unit;

use App\Services\InvezgoApiService;
use App\Services\InvezgoQuotaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvezgoQuota401AlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_401_from_invezgo_is_tracked_and_triggers_expired_status_notification(): void
    {
        config()->set('services.invezgo.api_key', 'test-key');
        config()->set('services.invezgo.base_url', 'https://api.invezgo.com');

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
        $this->assertFalse($res['quota']['is_sufficient_for_tomorrow']);
        $this->assertTrue($res['channels']['email']);
    }
}
