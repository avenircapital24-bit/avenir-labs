<?php

namespace Tests\Feature\Commands;

use App\Jobs\ProcessEmailBlastJob;
use App\Models\EmailBlast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessScheduledEmailBlastsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_dispatches_due_scheduled_email_blasts(): void
    {
        Queue::fake();

        $dueBlast = EmailBlast::create([
            'title' => 'Due Blast',
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinute(),
            'target_type' => 'all_users',
        ]);

        $futureBlast = EmailBlast::create([
            'title' => 'Future Blast',
            'status' => 'scheduled',
            'scheduled_at' => now()->addHour(),
            'target_type' => 'all_users',
        ]);

        $draftBlast = EmailBlast::create([
            'title' => 'Draft Blast',
            'status' => 'draft',
            'scheduled_at' => now()->subMinute(),
            'target_type' => 'all_users',
        ]);

        $this->artisan('email-blast:process-scheduled')
            ->assertSuccessful();

        Queue::assertPushed(ProcessEmailBlastJob::class, function ($job) use ($dueBlast) {
            return $job->emailBlast->id === $dueBlast->id;
        });

        Queue::assertPushed(ProcessEmailBlastJob::class, 1);
    }
}
