<?php

namespace Tests\Unit\Services;

use App\Services\Brevo\BrevoApiException;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrevoEmailServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.brevo.api_key', 'test-brevo-api-key');
        Config::set('services.brevo.sender_email', 'noreply@avenir.co.id');
        Config::set('services.brevo.sender_name', 'Avenir Support');
    }

    public function test_it_throws_exception_if_api_key_is_missing(): void
    {
        Config::set('services.brevo.api_key', null);
        $service = new BrevoEmailService();

        $this->expectException(BrevoApiException::class);
        $this->expectExceptionMessage('Brevo API key is not configured');

        $service->sendTransactionalEmail([
            'to' => [['email' => 'user@example.com', 'name' => 'John Doe']],
            'subject' => 'Test Email',
            'htmlContent' => '<p>Hello World</p>',
        ]);
    }

    public function test_it_sends_custom_html_transactional_email_successfully(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<20260923.123456@smtp-relay.mailin.fr>',
            ], 201),
        ]);

        $service = new BrevoEmailService();
        $response = $service->sendTransactionalEmail([
            'to' => [['email' => 'user@example.com', 'name' => 'John Doe']],
            'subject' => 'Weekly Market Outlook',
            'htmlContent' => '<h1>Hello John</h1><p>Market is bullish!</p>',
        ]);

        $this->assertArrayHasKey('messageId', $response);
        $this->assertEquals('<20260923.123456@smtp-relay.mailin.fr>', $response['messageId']);

        Http::assertSent(function ($request) {
            $data = $request->data();
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->header('api-key')[0] === 'test-brevo-api-key'
                && $data['sender']['email'] === 'noreply@avenir.co.id'
                && $data['sender']['name'] === 'Avenir Support'
                && $data['to'][0]['email'] === 'user@example.com'
                && $data['subject'] === 'Weekly Market Outlook'
                && $data['htmlContent'] === '<h1>Hello John</h1><p>Market is bullish!</p>';
        });
    }

    public function test_it_sends_email_using_brevo_template_id_and_params(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<20260923.789012@smtp-relay.mailin.fr>',
            ], 201),
        ]);

        $service = new BrevoEmailService();
        $response = $service->sendTransactionalEmail([
            'to' => [['email' => 'subscriber@example.com', 'name' => 'Jane']],
            'templateId' => 42,
            'params' => [
                'name' => 'Jane',
                'action_url' => 'https://avenir.co.id/dashboard',
            ],
        ]);

        $this->assertArrayHasKey('messageId', $response);
        $this->assertEquals('<20260923.789012@smtp-relay.mailin.fr>', $response['messageId']);

        Http::assertSent(function ($request) {
            $data = $request->data();
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $data['templateId'] === 42
                && $data['params']['name'] === 'Jane'
                && $data['params']['action_url'] === 'https://avenir.co.id/dashboard';
        });
    }

    public function test_it_handles_api_errors_and_throws_brevo_api_exception(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'code' => 'invalid_parameter',
                'message' => 'Invalid email address provided',
            ], 400),
        ]);

        $service = new BrevoEmailService();

        $this->expectException(BrevoApiException::class);
        $this->expectExceptionMessage('Brevo API Error (400): Invalid email address provided');

        $service->sendTransactionalEmail([
            'to' => [['email' => 'invalid-email', 'name' => 'Bad Email']],
            'subject' => 'Test',
            'htmlContent' => '<p>Test</p>',
        ]);
    }

    public function test_it_sends_test_email_wrapper(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageId' => '<test.preview.123@smtp-relay.mailin.fr>',
            ], 201),
        ]);

        $service = new BrevoEmailService();
        $res = $service->sendTestEmail(
            recipientEmail: 'admin@avenir.co.id',
            recipientName: 'Admin Tester',
            subject: '[TEST] Market Blast Preview',
            htmlContent: '<p>Preview test content</p>'
        );

        $this->assertEquals('<test.preview.123@smtp-relay.mailin.fr>', $res['messageId']);
    }

    public function test_it_can_ping_brevo_account_status(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/account' => Http::response([
                'email' => 'admin@avenir.co.id',
                'firstName' => 'Avenir',
                'plan' => [['type' => 'payAsYouGo', 'credits' => 10000]],
            ], 200),
        ]);

        $service = new BrevoEmailService();
        $account = $service->getAccountInfo();

        $this->assertEquals('admin@avenir.co.id', $account['email']);
        $this->assertTrue($service->ping());
    }

    public function test_it_reads_email_credits_instead_of_sms_credits(): void
    {
        $service = new BrevoEmailService();
        $credits = $service->getEmailCredits([
            'plan' => [
                ['type' => 'sms', 'creditsType' => 'sendLimit', 'credits' => 900],
                ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 0],
            ],
        ]);

        $this->assertSame(0, $credits);
        $this->assertSame(
            ['credits' => 0, 'available' => false],
            $service->getEmailQuotaStatus([
                'plan' => [
                    ['type' => 'sms', 'creditsType' => 'sendLimit', 'credits' => 900],
                    ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 0],
                ],
            ])
        );
    }

    public function test_it_blocks_batch_delivery_when_email_quota_is_empty(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/account' => Http::response([
                'plan' => [
                    ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 0],
                ],
            ]),
        ]);

        $this->expectException(BrevoApiException::class);
        $this->expectExceptionMessage('Kuota pengiriman email Brevo sudah habis');

        (new BrevoEmailService())->sendBatchBroadcast(
            [['email' => 'user@example.com', 'name' => 'User']],
            ['subject' => 'Blocked', 'htmlContent' => '<p>Blocked</p>']
        );
    }

    public function test_it_sends_batch_broadcast_successfully(): void
    {
        Http::fake([
            'https://api.brevo.com/v3/account' => Http::response([
                'plan' => [
                    ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 100],
                ],
            ], 200),
            'https://api.brevo.com/v3/smtp/email' => Http::response([
                'messageIds' => [
                    '<batch.1@smtp-relay.mailin.fr>',
                    '<batch.2@smtp-relay.mailin.fr>',
                ],
            ], 201),
        ]);

        $service = new BrevoEmailService();
        $recipients = [
            ['email' => 'user1@example.com', 'name' => 'User One'],
            ['email' => 'user2@example.com', 'name' => 'User Two'],
        ];

        $res = $service->sendBatchBroadcast($recipients, [
            'subject' => 'Update untuk {{name}}',
            'htmlContent' => '<p>Halo {{name}}, email kamu adalah {{email}}</p>',
        ]);

        $this->assertEquals(2, $res['success_count']);
        $this->assertEquals(0, $res['failed_count']);
        $this->assertCount(2, $res['results']);
        $this->assertEquals('sent', $res['results'][0]['status']);
        $this->assertEquals('<batch.1@smtp-relay.mailin.fr>', $res['results'][0]['message_id']);
    }
}
