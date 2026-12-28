<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\McpOAuthController;
use App\Models\EmailBlast;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketingMcpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.mcp.secret' => 'full-secret-123',
            'services.mcp.news_secret' => 'news-secret-123',
            'services.mcp.marketing_secret' => 'marketing-secret-123',
            'services.brevo.api_key' => 'brevo-test-key',
            'services.brevo.sender_email' => 'noreply@researchavenir.com',
            'services.brevo.sender_name' => 'Avenir Research',
        ]);
    }

    public function test_marketing_mcp_requires_dedicated_token_and_rejects_other_scopes(): void
    {
        $payload = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];

        $this->postJson('/api/mcp/marketing', $payload)->assertStatus(401);
        $this->postJson('/api/mcp/marketing?token=full-secret-123', $payload)->assertStatus(401);
        $this->postJson('/api/mcp/marketing?token=news-secret-123', $payload)->assertStatus(401);

        $res = $this->postJson('/api/mcp/marketing?token=marketing-secret-123', $payload)->assertOk();
        $toolNames = collect($res->json('result.tools'))->pluck('name')->all();
        $this->assertContains('marketing_get_quota_and_audience', $toolNames);
        $this->assertContains('marketing_send_test', $toolNames);
        $this->assertNotContains('run_safe_select_query', $toolNames);

        // Marketing token cannot access full MCP
        $this->postJson('/api/mcp?token=marketing-secret-123', $payload)->assertStatus(401);
    }

    public function test_marketing_mcp_draft_preview_send_test_and_schedule_workflow(): void
    {
        User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@example.com']);
        User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@example.com']);

        Http::fake([
            'https://api.brevo.com/v3/account' => Http::response([
                'plan' => [['type' => 'payAsYouGo', 'creditsType' => 'sendLimit', 'credits' => 500]],
            ], 200),
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<test-msg-123@brevo>',
            ], 201),
        ]);

        // 1. Check quota & audience
        $quotaRes = $this->callMarketingTool('marketing_get_quota_and_audience', [
            'target_type' => 'all_users',
        ])->assertOk();
        $quotaData = json_decode($quotaRes->json('result.content.0.text'), true);
        $this->assertSame(2, $quotaData['eligible_count']);
        $this->assertTrue($quotaData['quota_sufficient']);

        // 2. Create draft with {{name}} personalization
        $createRes = $this->callMarketingTool('marketing_create_draft', [
            'title' => 'Newsletter Mingguan',
            'subject' => 'Halo {{name}}, Ringkasan Pekan Ini',
            'body_content' => '<p>Selamat pagi {{name}} ({{email}})</p>',
            'target_type' => 'all_users',
        ])->assertOk();
        $createData = json_decode($createRes->json('result.content.0.text'), true);
        $campaignId = $createData['campaign_id'];
        $this->assertSame('draft', $createData['campaign_status']);

        // 3. Preview
        $prevRes = $this->callMarketingTool('marketing_preview_campaign', [
            'campaign_id' => $campaignId,
            'sample_name' => 'Baskara',
            'sample_email' => 'baskara@example.com',
        ])->assertOk();
        $prevData = json_decode($prevRes->json('result.content.0.text'), true);
        $this->assertSame('Halo Baskara, Ringkasan Pekan Ini', $prevData['rendered_subject']);
        $this->assertStringContainsString('Selamat pagi Baskara (baskara@example.com)', $prevData['rendered_html']);

        // 4. Send test strictly to 1 test address (never broadcast)
        $testRes = $this->callMarketingTool('marketing_send_test', [
            'campaign_id' => $campaignId,
            'test_email' => 'frengky.test@example.com',
            'test_name' => 'Frengky',
        ])->assertOk();
        $testData = json_decode($testRes->json('result.content.0.text'), true);
        $this->assertSame('frengky.test@example.com', $testData['sent_to']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && count($request['to']) === 1
                && $request['to'][0]['email'] === 'frengky.test@example.com';
        });

        // 5. Schedule campaign
        $schedTime = now()->addHours(2)->toIso8601String();
        $schedRes = $this->callMarketingTool('marketing_schedule_campaign', [
            'campaign_id' => $campaignId,
            'scheduled_at' => $schedTime,
        ])->assertOk();
        $schedData = json_decode($schedRes->json('result.content.0.text'), true);
        $this->assertSame('scheduled', $schedData['campaign_status']);
        $this->assertSame(2, $schedData['eligible_count']);

        // 6. Status check
        $statusRes = $this->callMarketingTool('marketing_get_campaign_status', [
            'campaign_id' => $campaignId,
        ])->assertOk();
        $statusData = json_decode($statusRes->json('result.content.0.text'), true);
        $this->assertSame('scheduled', $statusData['campaign']['status']);
        $this->assertSame(2, $statusData['campaign']['total_recipients']);
    }

    public function test_marketing_mcp_engagement_sync_webhook_and_conversion_stats(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com']);
        $blast = EmailBlast::create([
            'title' => 'Campaign Test Engagement',
            'mode' => 'custom_content',
            'subject' => 'Halo',
            'body_content' => '<p>Halo</p>',
            'status' => 'completed',
            'total_recipients' => 2,
            'sent_count' => 2,
            'failed_count' => 0,
            'started_at' => now()->subHours(2),
            'completed_at' => now()->subHours(2),
        ]);

        \App\Models\EmailBlastRecipient::create([
            'email_blast_id' => $blast->id,
            'user_id' => $user->id,
            'email' => 'buyer@example.com',
            'name' => 'Buyer',
            'status' => 'sent',
            'brevo_message_id' => '<msg-1@brevo.test>',
            'sent_at' => now()->subHours(2),
        ]);
        \App\Models\EmailBlastRecipient::create([
            'email_blast_id' => $blast->id,
            'email' => 'bounce@example.com',
            'name' => 'Bounce',
            'status' => 'sent',
            'brevo_message_id' => '<msg-2@brevo.test>',
            'sent_at' => now()->subHours(2),
        ]);

        // 1. Webhook events
        $this->postJson('/api/webhooks/brevo', [
            'event' => 'delivered',
            'message-id' => '<msg-1@brevo.test>',
        ])->assertOk()->assertJson(['recorded' => true]);

        $this->postJson('/api/webhooks/brevo', [
            'event' => 'opened',
            'message-id' => '<msg-1@brevo.test>',
        ])->assertOk()->assertJson(['recorded' => true]);

        // 2. Mock Brevo events API sync for clicks & softBounces
        Http::fake([
            'api.brevo.com/v3/smtp/statistics/events*' => Http::response([
                'events' => [
                    ['event' => 'clicks', 'messageId' => '<msg-1@brevo.test>', 'date' => now()->subHour()->toIso8601String()],
                    ['event' => 'softBounces', 'messageId' => '<msg-2@brevo.test>', 'date' => now()->subHour()->toIso8601String()],
                ],
            ], 200),
        ]);

        // 3. Payment conversion by recipient
        \Illuminate\Support\Facades\DB::table('payment_submissions')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'paket' => 'Platinum',
            'durasi_hari' => 30,
            'nominal' => 499000,
            'status' => 'verified',
            'submitted_at' => now()->subMinutes(30),
            'verified_at' => now()->subMinutes(10),
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(10),
        ]);

        $res = $this->callMarketingTool('marketing_sync_campaign_stats', [
            'campaign_id' => $blast->id,
        ])->assertOk();

        $data = json_decode($res->json('result.content.0.text'), true);
        $this->assertSame('success', $data['status']);
        $this->assertSame(1, $data['engagement']['delivered']);
        $this->assertSame(1, $data['engagement']['soft_bounces']);
        $this->assertSame(1, $data['engagement']['unique_opens_human']);
        $this->assertSame(1, $data['engagement']['unique_clicks']);
        $this->assertSame(1, $data['engagement']['conversion']['paid_verified_count']);
        $this->assertSame(499000, $data['engagement']['conversion']['paid_verified_nominal']);
    }

    public function test_utm_auto_tagging_and_utm_attributed_conversion(): void
    {
        $html = '<p>Promo <a href="https://researchavenir.com/langganan#paket">Upgrade</a> | <a href="https://google.com">Ext</a> | <a href="{{unsubscribe}}">Unsub</a></p>';
        $tagged = \App\Services\Brevo\BrevoEmailService::appendUtmToInternalLinks($html, 27);
        $this->assertStringContainsString('https://researchavenir.com/langganan?utm_source=brevo&utm_medium=email&utm_campaign=blast_27#paket', $tagged);
        $this->assertStringContainsString('href="https://google.com"', $tagged);
        $this->assertStringContainsString('href="{{unsubscribe}}"', $tagged);

        $buyer = User::factory()->create(['email' => 'utm@example.com']);
        $blast = EmailBlast::create([
            'title' => 'Blast UTM Test',
            'mode' => 'custom_content',
            'subject' => 'Promo',
            'body_content' => '<p>Promo</p>',
            'status' => 'completed',
            'total_recipients' => 1,
            'sent_count' => 1,
            'failed_count' => 0,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subHour(),
        ]);

        // Visit with UTM query params and verify middleware resolves attribution
        $req = \Illuminate\Http\Request::create('/langganan', 'GET', [
            'utm_source' => 'brevo',
            'utm_medium' => 'email',
            'utm_campaign' => 'blast_' . $blast->id,
        ]);
        $req->setLaravelSession(app('session.store'));
        (new \App\Http\Middleware\CaptureUtmAttribution())->handle($req, fn ($r) => response('ok'));
        $resolved = \App\Http\Middleware\CaptureUtmAttribution::resolve($req);
        $this->assertSame('brevo', $resolved['utm_source']);
        $this->assertSame($blast->id, $resolved['email_blast_id']);

        \Illuminate\Support\Facades\DB::table('payment_submissions')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $buyer->id,
            'paket' => 'Platinum',
            'durasi_hari' => 30,
            'nominal' => 799000,
            'status' => 'verified',
            'utm_source' => $resolved['utm_source'],
            'utm_medium' => $resolved['utm_medium'],
            'utm_campaign' => $resolved['utm_campaign'],
            'email_blast_id' => $resolved['email_blast_id'],
            'submitted_at' => now()->subMinutes(10),
            'verified_at' => now()->subMinutes(5),
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(5),
        ]);

        $statusRes = $this->callMarketingTool('marketing_get_campaign_status', [
            'campaign_id' => $blast->id,
            'sync' => false,
        ])->assertOk();
        $data = json_decode($statusRes->json('result.content.0.text'), true);
        $this->assertSame(1, $data['engagement']['conversion']['utm_attributed_paid']);
        $this->assertSame(799000, $data['engagement']['conversion']['utm_attributed_nominal']);
        $this->assertSame(1, $data['engagement']['conversion']['paid_verified_count']);
    }

    private function callMarketingTool(string $name, array $arguments)
    {
        return $this->postJson('/api/mcp/marketing?token=marketing-secret-123', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => $name,
                'arguments' => $arguments,
            ],
        ]);
    }
}
