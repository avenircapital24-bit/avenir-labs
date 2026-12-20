<?php

namespace Tests\Feature;

use App\Mail\EmailVerifiedSuccessNotification;
use App\Mail\SubscriptionExpiredNotification;
use App\Mail\TrialActivatedNotification;
use App\Mail\TrialExpiredNotification;
use App\Models\User;
use App\Services\Auth\PostAuthRedirect;
use App\Services\Subscription\CheckSubscriptionExpiration;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LifecycleEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_email_verification_triggers_success_notification(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);
        $user->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        $response->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        Mail::assertSent(EmailVerifiedSuccessNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });
    }

    public function test_trial_activation_triggers_trial_activated_notification(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'first_name' => 'Trial',
            'last_name' => 'User',
            'is_subscriber' => false,
            'subscription_ends_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->post(route('langganan.trial'));

        $response->assertSessionHas('success');
        $response->assertSessionHas('ga4_event.name', 'trial_start');
        $response->assertSessionHas('ga4_event.params.duration_days', 7);
        
        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
        $this->assertTrue((bool) $profile->is_subscriber);
        $this->assertEquals('trial', $profile->subscription_package_id);
        $this->assertNotNull($profile->subscription_ends_at);

        Mail::assertSent(TrialActivatedNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });
        $this->get(route('profile.edit'))->assertOk();
        $this->post(route('langganan.trial'))->assertSessionHasErrors('error')->assertSessionMissing('ga4_event');
        Mail::assertSent(TrialActivatedNotification::class, 1);
    }

    public function test_unverified_user_cannot_activate_trial_or_emit_conversion(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->assertFalse($user->isEligibleForTrial());
        $this->actingAs($user)->post(route('langganan.trial'))
            ->assertRedirect(route('verification.notice'))->assertSessionMissing('ga4_event');
        $this->assertDatabaseMissing('user_profiles', ['user_id' => $user->id, 'subscription_package_id' => 'trial']);
        Mail::assertNothingSent();
    }

    public function test_user_cannot_activate_trial_multiple_times(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        // User already has subscription history (e.g. previously had a trial or subscription)
        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'first_name' => 'Existing',
            'last_name' => 'User',
            'is_subscriber' => false,
            'subscription_ends_at' => now()->subDays(10),
            'created_at' => now()->subDays(20),
            'updated_at' => now()->subDays(10),
        ]);

        $response = $this->actingAs($user)->post(route('langganan.trial'));

        $response->assertSessionHasErrors(['error']);
        Mail::assertNothingSent();
    }

    public function test_expired_trial_triggers_trial_expired_notification_and_deactivates_subscriber(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'first_name' => 'Expired',
            'last_name' => 'Trial',
            'is_subscriber' => true,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => now()->subDay(),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ]);

        // Trigger expiration check directly or via authenticated page request
        CheckSubscriptionExpiration::check($user);

        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
        $this->assertFalse((bool) $profile->is_subscriber);

        Mail::assertSent(TrialExpiredNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email);
        });

        // Test Idempotency: second check does not send again
        Mail::fake();
        CheckSubscriptionExpiration::check($user);
        Mail::assertNothingSent();
    }

    public function test_expired_paid_subscription_triggers_subscription_expired_notification(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->assignRole('user');

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'first_name' => 'Expired',
            'last_name' => 'Paid',
            'is_subscriber' => true,
            'subscription_package_id' => 'pro_bulan',
            'subscription_ends_at' => now()->subDay(),
            'created_at' => now()->subDays(31),
            'updated_at' => now()->subDays(31),
        ]);

        CheckSubscriptionExpiration::check($user);

        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
        $this->assertFalse((bool) $profile->is_subscriber);

        Mail::assertSent(SubscriptionExpiredNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email) && $mail->packageId === 'pro_bulan';
        });

        // Test Idempotency: second check does not send again
        Mail::fake();
        CheckSubscriptionExpiration::check($user);
        Mail::assertNothingSent();
    }
}
