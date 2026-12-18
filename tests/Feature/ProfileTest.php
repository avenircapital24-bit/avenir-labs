<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_profile_exposes_trial_activation_and_focus_flag_for_eligible_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['focus_trial' => true])
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Profile')
                ->where('canActivateTrial', true)
                ->where('focusTrial', true)
            );
    }

    public function test_profile_disables_trial_activation_for_ineligible_or_subscribed_users(): void
    {
        $expiredTrialUser = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $expiredTrialUser->id,
            'is_subscriber' => false,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => now()->subDay(),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDay(),
        ]);

        $this->actingAs($expiredTrialUser)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Profile')
                ->where('canActivateTrial', false)
                ->where('focusTrial', false)
            );

        $paidUser = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $paidUser->id,
            'is_subscriber' => true,
            'subscription_package_id' => 'pro_bulan',
            'subscription_ends_at' => now()->addDays(15),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($paidUser)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Profile')
                ->where('canActivateTrial', false)
            );
    }
}
