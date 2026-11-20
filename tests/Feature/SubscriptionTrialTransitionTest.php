<?php

namespace Tests\Feature;

use App\Models\PaymentSubmission;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionTrialTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SubscriptionPackageSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_trial_user_transitioning_to_paid_subscription_calculates_duration_strictly_from_now_without_merging_trial_days(): void
    {
        $now = Carbon::parse('2026-06-01 12:00:00');
        Carbon::setTestNow($now);

        $user = User::factory()->create();

        // User is currently on a trial with 5 days remaining (expires in 5 days)
        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => true,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => $now->copy()->addDays(5),
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subDays(2),
        ]);

        $payment = PaymentSubmission::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => 'pro_bulan',
            'durasi_hari' => 30,
            'nominal' => 99000,
            'status' => 'pending',
            'user_email' => $user->email,
            'user_nama' => $user->name,
            'submitted_at' => $now,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.payments.verify', $payment->id));

        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();

        $this->assertEquals('pro_bulan', $profile->subscription_package_id);
        // Expiration MUST be strictly now + 30 days (2026-07-01 12:00:00), NOT now + 35 days (2026-07-06)
        $this->assertEquals(
            $now->copy()->addDays(30)->toDateTimeString(),
            Carbon::parse($profile->subscription_ends_at)->toDateTimeString()
        );
    }

    public function test_active_paid_subscriber_renewing_subscription_stacks_remaining_days(): void
    {
        $now = Carbon::parse('2026-06-01 12:00:00');
        Carbon::setTestNow($now);

        $user = User::factory()->create();

        // User already has an active paid subscription with 10 days remaining
        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => true,
            'subscription_package_id' => 'pro_bulan',
            'subscription_ends_at' => $now->copy()->addDays(10),
            'created_at' => $now->copy()->subDays(20),
            'updated_at' => $now->copy()->subDays(20),
        ]);

        $payment = PaymentSubmission::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => 'pro_bulan',
            'durasi_hari' => 30,
            'nominal' => 99000,
            'status' => 'pending',
            'user_email' => $user->email,
            'user_nama' => $user->name,
            'submitted_at' => $now,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.payments.verify', $payment->id));

        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();

        $this->assertEquals('pro_bulan', $profile->subscription_package_id);
        // Renewal for existing paid subscription stacks remaining 10 days + 30 days = 40 days
        $this->assertEquals(
            $now->copy()->addDays(40)->toDateTimeString(),
            Carbon::parse($profile->subscription_ends_at)->toDateTimeString()
        );
    }

    public function test_expired_trial_user_subscribing_starts_strictly_from_now(): void
    {
        $now = Carbon::parse('2026-06-01 12:00:00');
        Carbon::setTestNow($now);

        $user = User::factory()->create();

        // User had a trial that expired 2 days ago
        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => true,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => $now->copy()->subDays(2),
            'created_at' => $now->copy()->subDays(9),
            'updated_at' => $now->copy()->subDays(9),
        ]);

        $payment = PaymentSubmission::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => 'plat_bulan',
            'durasi_hari' => 30,
            'nominal' => 199000,
            'status' => 'pending',
            'user_email' => $user->email,
            'user_nama' => $user->name,
            'submitted_at' => $now,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.payments.verify', $payment->id));

        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();

        $this->assertEquals('plat_bulan', $profile->subscription_package_id);
        $this->assertEquals(
            $now->copy()->addDays(30)->toDateTimeString(),
            Carbon::parse($profile->subscription_ends_at)->toDateTimeString()
        );
    }
}
