<?php

namespace Tests\Feature\Admin;

use App\Jobs\ProcessEmailBlastJob;
use App\Models\EmailBlast;
use App\Models\User;
use App\Services\Brevo\BrevoApiException;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmailBlastControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.brevo.api_key' => 'test-brevo-api-key',
            'services.brevo.sender_email' => 'noreply@avenir.co.id',
            'services.brevo.sender_name' => 'Avenir Support',
        ]);

        Role::findOrCreate('admin', 'web');
        $this->adminUser = User::factory()->create([
            'email' => 'admin@avenir.co.id',
            'name' => 'Admin User',
        ]);
        $this->adminUser->assignRole('admin');
    }

    public function test_guest_cannot_access_email_blasts(): void
    {
        $response = $this->get(route('admin.email-blasts.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_admin_can_view_email_blasts_index(): void
    {
        EmailBlast::create([
            'title' => 'First Blast Campaign',
            'subject' => 'Hello',
            'target_type' => 'all_users',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('admin.email-blasts.index', ['lama' => 1]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/EmailBlasts/Index')
            ->has('blasts.data', 1)
        );
    }

    public function test_admin_can_store_new_draft_email_blast(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('admin.email-blasts.store'), [
            'title' => 'New Feature Announcement',
            'mode' => 'custom_content',
            'subject' => 'Exciting news for {{name}}',
            'body_content' => '<p>Check out our new terminal features!</p>',
            'target_type' => 'subscription_status',
            'target_criteria' => [
                'statuses' => ['active', 'trial'],
            ],
            'action' => 'save_draft',
        ]);

        $response->assertRedirect(route('admin.email-blasts.index'));
        $this->assertDatabaseHas('email_blasts', [
            'title' => 'New Feature Announcement',
            'status' => 'draft',
            'created_by' => $this->adminUser->id,
        ]);
    }

    public function test_admin_can_store_and_schedule_email_blast(): void
    {
        $scheduledTime = now()->addDays(2)->format('Y-m-d H:i:s');

        $response = $this->actingAs($this->adminUser)->post(route('admin.email-blasts.store'), [
            'title' => 'Scheduled Blast',
            'mode' => 'custom_content',
            'subject' => 'Scheduled Subject',
            'body_content' => '<p>Scheduled Body</p>',
            'target_type' => 'all_users',
            'scheduled_at' => $scheduledTime,
            'action' => 'schedule',
        ]);

        $response->assertRedirect(route('admin.email-blasts.index'));
        $this->assertDatabaseHas('email_blasts', [
            'title' => 'Scheduled Blast',
            'status' => 'scheduled',
        ]);
    }

    public function test_admin_can_send_test_email(): void
    {
        $blast = EmailBlast::create([
            'title' => 'Test Preview Campaign',
            'mode' => 'custom_content',
            'subject' => 'Preview: {{name}}',
            'body_content' => '<p>Preview Body</p>',
            'target_type' => 'all_users',
            'status' => 'draft',
        ]);

        $mockBrevo = Mockery::mock(BrevoEmailService::class);
        $mockBrevo->shouldReceive('assertEmailQuotaAvailable')
            ->once();
        $mockBrevo->shouldReceive('sendTransactionalEmail')
            ->once()
            ->andReturn(['messageId' => '<test.msg.123@smtp.brevo.com>']);

        $this->app->instance(BrevoEmailService::class, $mockBrevo);

        $response = $this->actingAs($this->adminUser)->postJson(route('admin.email-blasts.send-test', $blast), [
            'test_email' => 'tester@avenir.co.id',
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }

    public function test_admin_cannot_send_email_blast_when_brevo_quota_is_empty(): void
    {
        $mockBrevo = Mockery::mock(BrevoEmailService::class);
        $mockBrevo->shouldReceive('assertEmailQuotaAvailable')
            ->once()
            ->andThrow(new BrevoApiException(
                'Kuota pengiriman email Brevo sudah habis.'
            ));

        $this->app->instance(BrevoEmailService::class, $mockBrevo);

        $response = $this->actingAs($this->adminUser)
            ->from(route('admin.email-blasts.create'))
            ->post(route('admin.email-blasts.store'), [
                'title' => 'Blocked Blast',
                'mode' => 'custom_content',
                'subject' => 'Tidak boleh terkirim',
                'body_content' => '<p>Konten</p>',
                'target_type' => 'all_users',
                'action' => 'send_now',
            ]);

        $response->assertRedirect(route('admin.email-blasts.create'));
        $response->assertSessionHasErrors('brevo_quota');
        $this->assertDatabaseMissing('email_blasts', ['title' => 'Blocked Blast']);
    }

    public function test_admin_can_dispatch_email_blast_immediately(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://api.brevo.com/v3/account' => \Illuminate\Support\Facades\Http::response([
                'plan' => [
                    ['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 100],
                ],
            ], 200),
            'https://api.brevo.com/v3/smtp/email' => \Illuminate\Support\Facades\Http::response([
                'messageIds' => ['<m1>'],
            ], 201),
        ]);

        $user = User::factory()->create(['name' => 'Member User', 'email' => 'member@example.com']);

        $blast = EmailBlast::create([
            'title' => 'Immediate Blast',
            'mode' => 'custom_content',
            'subject' => 'Subject',
            'body_content' => '<p>Content</p>',
            'target_type' => 'all_users',
            'status' => 'draft',
        ]);

        $response = $this->actingAs($this->adminUser)->post(route('admin.email-blasts.dispatch', $blast));

        $response->assertRedirect();
        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertEquals(2, $blast->sent_count); // admin + member
    }

    public function test_admin_can_cancel_scheduled_blast(): void
    {
        $blast = EmailBlast::create([
            'title' => 'Cancel Me',
            'mode' => 'custom_content',
            'subject' => 'Subject',
            'body_content' => '<p>Content</p>',
            'target_type' => 'all_users',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
        ]);

        $response = $this->actingAs($this->adminUser)->post(route('admin.email-blasts.cancel', $blast));

        $response->assertRedirect();
        $blast->refresh();
        $this->assertEquals('cancelled', $blast->status);
    }
}
