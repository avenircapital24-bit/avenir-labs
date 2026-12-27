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
