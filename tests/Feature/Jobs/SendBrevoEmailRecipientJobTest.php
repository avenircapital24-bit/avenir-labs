<?php

namespace Tests\Feature\Jobs;

use App\Jobs\SendBrevoEmailRecipientJob;
use App\Models\EmailBlast;
use App\Models\EmailBlastRecipient;
use App\Services\Brevo\BrevoApiException;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SendBrevoEmailRecipientJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_email_via_brevo_service_and_marks_recipient_as_sent(): void
    {
        $blast = EmailBlast::create([
            'title' => 'Weekly Newsletter',
            'mode' => 'custom_content',
            'subject' => 'Hello {{name}}',
            'body_content' => '<p>Welcome {{name}} to Avenir!</p>',
            'target_type' => 'all_users',
            'total_recipients' => 1,
            'sent_count' => 0,
            'failed_count' => 0,
            'status' => 'processing',
        ]);

        $recipient = EmailBlastRecipient::create([
            'email_blast_id' => $blast->id,
            'email' => 'subscriber@example.com',
            'name' => 'Alice Doe',
            'status' => 'pending',
        ]);

        $mockBrevoService = Mockery::mock(BrevoEmailService::class);
        $mockBrevoService->shouldReceive('sendTransactionalEmail')
            ->once()
            ->with(Mockery::on(function ($payload) {
                return $payload['to'][0]['email'] === 'subscriber@example.com'
                    && $payload['to'][0]['name'] === 'Alice Doe'
                    && $payload['subject'] === 'Hello Alice Doe'
                    && str_contains($payload['htmlContent'], 'Welcome Alice Doe to Avenir!');
            }))
            ->andReturn(['messageId' => '<msg.123@smtp-relay.brevo.com>']);

        $job = new SendBrevoEmailRecipientJob($recipient);
        $job->handle($mockBrevoService);

        $recipient->refresh();
        $this->assertEquals('sent', $recipient->status);
        $this->assertEquals('<msg.123@smtp-relay.brevo.com>', $recipient->brevo_message_id);
        $this->assertNotNull($recipient->sent_at);

        $blast->refresh();
        $this->assertEquals(1, $blast->sent_count);
        $this->assertEquals(0, $blast->failed_count);
        $this->assertEquals('completed', $blast->status);
        $this->assertNotNull($blast->completed_at);
    }

    public function test_it_handles_brevo_failure_and_marks_recipient_as_failed(): void
    {
        $blast = EmailBlast::create([
            'title' => 'Announcement',
            'mode' => 'custom_content',
            'subject' => 'Notice',
            'body_content' => '<p>Notice</p>',
            'target_type' => 'all_users',
            'total_recipients' => 1,
            'sent_count' => 0,
            'failed_count' => 0,
            'status' => 'processing',
        ]);

        $recipient = EmailBlastRecipient::create([
            'email_blast_id' => $blast->id,
            'email' => 'bounced@example.com',
            'name' => 'Bounced User',
            'status' => 'pending',
        ]);

        $mockBrevoService = Mockery::mock(BrevoEmailService::class);
        $mockBrevoService->shouldReceive('sendTransactionalEmail')
            ->once()
            ->andThrow(new BrevoApiException('Brevo API Error (400): Email is blacklisted'));

        $job = new SendBrevoEmailRecipientJob($recipient);
        $job->handle($mockBrevoService);

        $recipient->refresh();
        $this->assertEquals('failed', $recipient->status);
        $this->assertStringContainsString('Email is blacklisted', $recipient->error_message);
        $this->assertNull($recipient->brevo_message_id);

        $blast->refresh();
        $this->assertEquals(0, $blast->sent_count);
        $this->assertEquals(1, $blast->failed_count);
        $this->assertEquals('completed', $blast->status);
    }

    public function test_it_aborts_if_campaign_is_cancelled(): void
    {
        $blast = EmailBlast::create([
            'title' => 'Cancelled Blast',
            'mode' => 'custom_content',
            'subject' => 'Cancelled',
            'body_content' => '<p>Cancelled</p>',
            'target_type' => 'all_users',
            'total_recipients' => 1,
            'status' => 'cancelled',
        ]);

        $recipient = EmailBlastRecipient::create([
            'email_blast_id' => $blast->id,
            'email' => 'user@example.com',
            'status' => 'pending',
        ]);

        $mockBrevoService = Mockery::mock(BrevoEmailService::class);
        $mockBrevoService->shouldNotReceive('sendTransactionalEmail');

        $job = new SendBrevoEmailRecipientJob($recipient);
        $job->handle($mockBrevoService);

        $recipient->refresh();
        $this->assertEquals('pending', $recipient->status);
    }
}
