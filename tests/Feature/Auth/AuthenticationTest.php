<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\PostAuthRedirect;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_verified_eligible_users_are_redirected_to_profile_trial_activation_upon_login(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect(PostAuthRedirect::trialActivationUrl());
        $response->assertSessionHas('focus_trial', true);
    }

    public function test_verified_eligible_users_with_intended_url_are_still_redirected_to_profile_trial_activation(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->withSession(['url.intended' => '/desk-brief'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect(PostAuthRedirect::trialActivationUrl());
        $response->assertSessionHas('focus_trial', true);
        $response->assertSessionMissing('url.intended');
    }

    public function test_verified_ineligible_users_are_redirected_to_home_or_intended_upon_login(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => false,
            'subscription_package_id' => 'trial',
            'subscription_ends_at' => now()->subDay(),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect('/');
        $response->assertSessionMissing('focus_trial');
    }

    public function test_active_paid_subscribers_are_redirected_to_home_upon_login(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => true,
            'subscription_package_id' => 'pro_bulan',
            'subscription_ends_at' => now()->addDays(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect('/');
        $response->assertSessionMissing('focus_trial');
    }

    public function test_admin_users_are_redirected_to_admin_dashboard_upon_login(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_unverified_users_are_redirected_to_verify_email_upon_login(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response = $this->completePasswordLogin($response);
        $this->assertAuthenticated();
        $response->assertRedirect(route('verification.notice', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_account_with_two_factor_is_not_authenticated_until_it_completes_the_challenge(): void
    {
        $authenticator = new Google2FA;
        $secret = $authenticator->generateSecretKey();
        $user = User::factory()->create(['google2fa_secret' => $secret]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('2fa.challenge'));
        $this->assertGuest();
        $this->get(route('2fa.challenge'))->assertOk();
        $this->assertGuest();

        $this->post(route('2fa.confirm-challenge'), ['code' => $authenticator->getCurrentOtp($secret)])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    private function completePasswordLogin(TestResponse $response): TestResponse
    {
        $response->assertRedirect(route('2fa.challenge'));
        $this->assertGuest();

        return $this->get(route('2fa.challenge'));
    }
}
