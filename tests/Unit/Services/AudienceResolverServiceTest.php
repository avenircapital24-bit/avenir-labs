<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\Brevo\AudienceResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AudienceResolverServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AudienceResolverService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AudienceResolverService();
    }

    public function test_it_resolves_all_valid_registered_users(): void
    {
        $u1 = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $u2 = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

        $recipients = $this->service->resolve('all_users');

        $this->assertCount(2, $recipients);
        $this->assertEquals(['alice@example.com', 'bob@example.com'], collect($recipients)->pluck('email')->sort()->values()->all());
    }

    public function test_it_resolves_users_by_subscription_status(): void
    {
        $activeUser = User::factory()->create(['name' => 'Active User', 'email' => 'active@example.com']);
        DB::table('user_profiles')->insert([
            'user_id' => $activeUser->id,
            'is_subscriber' => 1,
            'subscription_ends_at' => now()->addDays(30),
            'subscription_package_id' => 'pro_12bulan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $trialUser = User::factory()->create(['name' => 'Trial User', 'email' => 'trial@example.com']);
        DB::table('user_profiles')->insert([
            'user_id' => $trialUser->id,
            'is_subscriber' => 1,
            'subscription_ends_at' => now()->addDays(7),
            'subscription_package_id' => 'trial',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expiredUser = User::factory()->create(['name' => 'Expired User', 'email' => 'expired@example.com']);
        DB::table('user_profiles')->insert([
            'user_id' => $expiredUser->id,
            'is_subscriber' => 0,
            'subscription_ends_at' => now()->subDays(10),
            'subscription_package_id' => 'pro_1bulan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $freeUser = User::factory()->create(['name' => 'Free User', 'email' => 'free@example.com']);

        // Test active
        $activeRecipients = $this->service->resolve('subscription_status', ['statuses' => ['active']]);
        $this->assertCount(1, $activeRecipients);
        $this->assertEquals('active@example.com', $activeRecipients[0]['email']);

        // Test trial
        $trialRecipients = $this->service->resolve('subscription_status', ['statuses' => ['trial']]);
        $this->assertCount(1, $trialRecipients);
        $this->assertEquals('trial@example.com', $trialRecipients[0]['email']);

        // Test expired
        $expiredRecipients = $this->service->resolve('subscription_status', ['statuses' => ['expired']]);
        $this->assertCount(1, $expiredRecipients);
        $this->assertEquals('expired@example.com', $expiredRecipients[0]['email']);

        // Test free
        $freeRecipients = $this->service->resolve('subscription_status', ['statuses' => ['free']]);
        $this->assertCount(1, $freeRecipients);
        $this->assertEquals('free@example.com', $freeRecipients[0]['email']);
    }

    public function test_it_resolves_users_by_roles(): void
    {
        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('admin', 'web');

        $mitra = User::factory()->create(['name' => 'Mitra User', 'email' => 'mitra@example.com']);
        $mitra->assignRole('mitra');

        $admin = User::factory()->create(['name' => 'Admin User', 'email' => 'admin@example.com']);
        $admin->assignRole('admin');

        $normal = User::factory()->create(['name' => 'Normal User', 'email' => 'normal@example.com']);

        $recipients = $this->service->resolve('role', ['roles' => ['mitra']]);
        $this->assertCount(1, $recipients);
        $this->assertEquals('mitra@example.com', $recipients[0]['email']);
    }

    public function test_it_resolves_manual_or_csv_raw_emails_and_deduplicates(): void
    {
        $rawInput = "test1@example.com\njohn@example.com, test1@example.com; Jane Doe <jane@example.com>\ninvalid-email\n";

        $recipients = $this->service->resolve('manual_list', ['raw_emails' => $rawInput]);

        $this->assertCount(3, $recipients);
        $emails = collect($recipients)->pluck('email')->all();
        $this->assertContains('test1@example.com', $emails);
        $this->assertContains('john@example.com', $emails);
        $this->assertContains('jane@example.com', $emails);
        $this->assertNotContains('invalid-email', $emails);
    }
}
