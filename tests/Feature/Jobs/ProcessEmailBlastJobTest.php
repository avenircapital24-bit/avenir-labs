<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProcessEmailBlastJob;
use App\Jobs\SendBrevoEmailRecipientJob;
use App\Models\EmailBlast;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessEmailBlastJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_recipients_and_sends_direct_broadcast_successfully(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://api.brevo.com/v3/account' => \Illuminate\Support\Facades\Http::response([
                'plan' => [
                    ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 100],
                ],
            ], 200),
            'https://api.brevo.com/v3/smtp/email' => \Illuminate\Support\Facades\Http::response([
                'messageIds' => ['<m1>', '<m2>'],
            ], 201),
        ]);

        $user1 = User::factory()->create(['name' => 'John Doe', 'email' => 'john@example.com']);
        $user2 = User::factory()->create(['name' => 'Jane Smith', 'email' => 'jane@example.com']);

        $blast = EmailBlast::create([
            'title' => 'Important Community Update',
            'mode' => 'custom_content',
            'subject' => 'Update for {{name}}',
            'body_content' => '<p>Hello {{name}}, welcome!</p>',
            'target_type' => 'all_users',
            'status' => 'draft',
        ]);

        $job = new ProcessEmailBlastJob($blast);
        $job->handle(new \App\Services\Brevo\AudienceResolverService(), new \App\Services\Brevo\BrevoEmailService('fake-key'));

        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertNotNull($blast->started_at);
        $this->assertNotNull($blast->completed_at);
        $this->assertEquals(2, $blast->total_recipients);
        $this->assertEquals(2, $blast->sent_count);
        $this->assertEquals(0, $blast->failed_count);
        $this->assertCount(2, $blast->recipients);
    }

    public function test_it_handles_empty_recipients_gracefully(): void
    {
        Queue::fake();

        $blast = EmailBlast::create([
            'title' => 'Empty List Test',
            'mode' => 'custom_content',
            'subject' => 'Empty',
            'body_content' => '<p>Empty</p>',
            'target_type' => 'manual_list',
            'target_criteria' => ['raw_emails' => ''],
            'status' => 'draft',
        ]);

        $job = new ProcessEmailBlastJob($blast);
        $job->handle(new \App\Services\Brevo\AudienceResolverService(), new \App\Services\Brevo\BrevoEmailService('fake-key'));

        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertEquals(0, $blast->total_recipients);
        $this->assertNotNull($blast->completed_at);

        Queue::assertNothingPushed();
    }
}
