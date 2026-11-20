<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProcessEmailBlastJob;
use App\Models\EmailBlast;
use App\Models\User;
use App\Services\Brevo\AudienceResolverService;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProcessEmailBlastRoleTargetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Siapkan seluruh role di database
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('tim_internal', 'web');
        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('subscriber', 'web');
        Role::findOrCreate('editor', 'web');
        Role::findOrCreate('client', 'web');
        Role::findOrCreate('user', 'web');
    }

    /**
     * Test pengiriman email blast ke salah satu role (misal: hanya mitra)
     */
    public function test_it_blasts_email_to_a_single_targeted_role(): void
    {
        // 1. Buat user dengan berbagai role
        $mitra = User::factory()->create(['name' => 'Mitra 1', 'email' => 'mitra1@avenir.co.id']);
        $mitra->assignRole('mitra');

        $regular = User::factory()->create(['name' => 'User Biasa', 'email' => 'user1@avenir.co.id']);
        $regular->assignRole('user');

        $admin = User::factory()->create(['name' => 'Admin 1', 'email' => 'admin1@avenir.co.id']);
        $admin->assignRole('admin');

        // 2. Buat record EmailBlast dengan target_type = 'role' (hanya mitra)
        $blast = EmailBlast::create([
            'title' => 'Update Analisis Mitra',
            'mode' => 'custom_content',
            'subject' => 'Khusus Mitra Analis',
            'body_content' => '<p>Halo Mitra Analis</p>',
            'sender_name' => 'Avenir Events',
            'sender_email' => 'events@avenirresearch.web.id',
            'target_type' => 'role',
            'target_criteria' => ['roles' => ['mitra']],
            'status' => 'draft',
        ]);

        // 3. Mock Brevo Service (Fake Email API)
        $mockBrevo = Mockery::mock(BrevoEmailService::class);
        $mockBrevo->shouldReceive('sendBatchBroadcast')
            ->once()
            ->with(
                Mockery::on(function ($recipients) {
                    return count($recipients) === 1 && $recipients[0]['email'] === 'mitra1@avenir.co.id';
                }),
                Mockery::any()
            )
            ->andReturn([
                'total' => 1,
                'sent' => 1,
                'failed' => 0,
                'results' => [
                    [
                        'email' => 'mitra1@avenir.co.id',
                        'name' => 'Mitra 1',
                        'status' => 'sent',
                        'message_id' => '<fake-msg-mitra-1@smtp.brevo.com>',
                        'error' => null,
                    ]
                ]
            ]);

        // 4. Jalankan Job
        $job = new ProcessEmailBlastJob($blast);
        $job->handle(new AudienceResolverService(), $mockBrevo);

        // 5. Assertions
        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertEquals(1, $blast->total_recipients);
        $this->assertEquals(1, $blast->sent_count);
        $this->assertEquals(0, $blast->failed_count);

        $this->assertDatabaseHas('email_blast_recipients', [
            'email_blast_id' => $blast->id,
            'email' => 'mitra1@avenir.co.id',
            'status' => 'sent',
        ]);

        $this->assertDatabaseMissing('email_blast_recipients', [
            'email_blast_id' => $blast->id,
            'email' => 'user1@avenir.co.id',
        ]);
    }

    /**
     * Test pengiriman email blast ke beberapa role (misal: subscriber dan mitra)
     */
    public function test_it_blasts_email_to_multiple_targeted_roles(): void
    {
        $subscriber = User::factory()->create(['name' => 'Subscriber 1', 'email' => 'sub1@avenir.co.id']);
        $subscriber->assignRole('subscriber');

        $mitra = User::factory()->create(['name' => 'Mitra 1', 'email' => 'mitra1@avenir.co.id']);
        $mitra->assignRole('mitra');

        $regular = User::factory()->create(['name' => 'Regular User', 'email' => 'reg1@avenir.co.id']);
        $regular->assignRole('user');

        $blast = EmailBlast::create([
            'title' => 'Laporan Khusus Member & Mitra',
            'mode' => 'custom_content',
            'subject' => 'Laporan Riset Eksklusif',
            'body_content' => '<p>Konten riset eksklusif...</p>',
            'sender_name' => 'Avenir Newsletter',
            'sender_email' => 'newsletter@avenirresearch.web.id',
            'target_type' => 'role',
            'target_criteria' => ['roles' => ['subscriber', 'mitra']],
            'status' => 'draft',
        ]);

        // Mock Brevo Fake Send
        $mockBrevo = Mockery::mock(BrevoEmailService::class);
        $mockBrevo->shouldReceive('sendBatchBroadcast')
            ->once()
            ->with(
                Mockery::on(function ($recipients) {
                    $emails = collect($recipients)->pluck('email')->sort()->values()->all();
                    return $emails === ['mitra1@avenir.co.id', 'sub1@avenir.co.id'];
                }),
                Mockery::any()
            )
            ->andReturn([
                'total' => 2,
                'sent' => 2,
                'failed' => 0,
                'results' => [
                    [
                        'email' => 'mitra1@avenir.co.id',
                        'name' => 'Mitra 1',
                        'status' => 'sent',
                        'message_id' => '<msg-mitra@smtp.brevo.com>',
                        'error' => null,
                    ],
                    [
                        'email' => 'sub1@avenir.co.id',
                        'name' => 'Subscriber 1',
                        'status' => 'sent',
                        'message_id' => '<msg-sub@smtp.brevo.com>',
                        'error' => null,
                    ],
                ]
            ]);

        $job = new ProcessEmailBlastJob($blast);
        $job->handle(new AudienceResolverService(), $mockBrevo);

        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertEquals(2, $blast->total_recipients);
        $this->assertEquals(2, $blast->sent_count);
    }

    /**
     * Test pengiriman email blast ke semua role yang ada di database
     */
    public function test_it_blasts_email_to_all_available_database_roles(): void
    {
        $allRoles = ['admin', 'tim_internal', 'mitra', 'subscriber', 'editor', 'client', 'user'];

        foreach ($allRoles as $roleName) {
            $u = User::factory()->create([
                'name' => ucfirst($roleName) . ' User',
                'email' => "{$roleName}@avenir.co.id",
            ]);
            $u->assignRole($roleName);
        }

        $blast = EmailBlast::create([
            'title' => 'Pengumuman Penting Seluruh Ekosistem',
            'mode' => 'custom_content',
            'subject' => 'Pengumuman Sistem Avenir',
            'body_content' => '<p>Pengumuman untuk seluruh pengguna...</p>',
            'sender_name' => 'Avenir Info',
            'sender_email' => 'info@avenirresearch.web.id',
            'target_type' => 'role',
            'target_criteria' => ['roles' => $allRoles],
            'status' => 'draft',
        ]);

        $mockBrevo = Mockery::mock(BrevoEmailService::class);
        $mockBrevo->shouldReceive('sendBatchBroadcast')
            ->once()
            ->with(
                Mockery::on(function ($recipients) use ($allRoles) {
                    return count($recipients) === count($allRoles);
                }),
                Mockery::any()
            )
            ->andReturn([
                'total' => count($allRoles),
                'sent' => count($allRoles),
                'failed' => 0,
                'results' => array_map(fn ($r) => [
                    'email' => "{$r}@avenir.co.id",
                    'name' => ucfirst($r) . ' User',
                    'status' => 'sent',
                    'message_id' => "<msg-{$r}@smtp.brevo.com>",
                    'error' => null,
                ], $allRoles)
            ]);

        $job = new ProcessEmailBlastJob($blast);
        $job->handle(new AudienceResolverService(), $mockBrevo);

        $blast->refresh();
        $this->assertEquals('completed', $blast->status);
        $this->assertEquals(count($allRoles), $blast->total_recipients);
        $this->assertEquals(count($allRoles), $blast->sent_count);
        $this->assertEquals(0, $blast->failed_count);
    }
}
