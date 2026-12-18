<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\PostAuthRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleAndPermissionSeeder::class);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('verification.notice', ['status' => 'verification-link-sent'], absolute: false));
        
        $user = \App\Models\User::where('email', 'test@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
    }

    public function test_new_user_is_directed_to_profile_trial_activation_after_email_verification(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $this->post('/register', [
            'name' => 'New Investor',
            'email' => 'investor@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('verification.notice', ['status' => 'verification-link-sent'], absolute: false));

        $user = \App\Models\User::where('email', 'investor@example.com')->firstOrFail();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $verifyResponse = $this->actingAs($user)->get($verificationUrl);
        $verifyResponse->assertRedirect(PostAuthRedirect::trialActivationUrl(verified: true));
        $verifyResponse->assertSessionHas('focus_trial', true);

        $this->actingAs($user->fresh())
            ->get(route('profile.edit', ['verified' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Profile')
                ->where('canActivateTrial', true)
                ->where('focusTrial', true)
            );
    }
}
