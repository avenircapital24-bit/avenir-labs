<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\PostAuthRedirect;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $response->assertSessionHas('focus_trial', true);
    }

    public function test_eligible_user_with_intended_url_is_still_redirected_to_profile_trial_activation_after_verification(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)
            ->withSession(['url.intended' => '/desk-brief/terminal'])
            ->get($verificationUrl);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $response->assertSessionHas('focus_trial', true);
        $response->assertSessionMissing('url.intended');
    }

    public function test_ineligible_user_is_redirected_to_subscription_page_after_verification(): void
    {
        $user = User::factory()->unverified()->create();

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => false,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => now()->subDay(),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDay(),
        ]);

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('langganan', absolute: false).'?verified=1');
    }

    public function test_already_verified_eligible_user_visiting_verify_email_prompt_is_redirected_to_profile_trial_activation(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('verification.notice'));

        $response->assertRedirect(PostAuthRedirect::trialActivationUrl());
        $response->assertSessionHas('focus_trial', true);
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
