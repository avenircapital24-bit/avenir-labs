<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\PostAuthRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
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
        $response->assertSessionHas('ga4_event.name', 'register_success');
        $response->assertSessionHas('ga4_event.params', ['method' => 'email']);
        
        $user = \App\Models\User::where('email', 'test@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
        $this->get(route('verification.notice'))->assertInertia(fn (Assert $page) => $page
            ->component('V2/Auth/VerifyEmail')
            ->where('flash.ga4_event.name', 'register_success')
        );
        $this->get(route('verification.notice'))->assertInertia(fn (Assert $page) => $page
            ->component('V2/Auth/VerifyEmail')
            ->where('flash.ga4_event', null)
        );
    }

    public function test_failed_registration_does_not_emit_conversion(): void
    {
        Notification::fake();
        $this->post('/register', [
            'name' => 'Test User', 'email' => 'invalid', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('email')->assertSessionMissing('ga4_event');
    }

    public function test_google_registration_emits_conversion_only_for_new_account(): void
    {
        Notification::fake();
        $google = (new GoogleUser)->map(['id' => 'google-test', 'name' => 'Google Test', 'email' => 'google@example.com']);
        Socialite::shouldReceive('driver->user')->twice()->andReturn($google);

        $this->get(route('google.callback'))->assertRedirect(route('verification.notice', ['status' => 'verification-link-sent']))
            ->assertSessionHas('ga4_event.name', 'register_success')
            ->assertSessionHas('ga4_event.params', ['method' => 'google']);
        $user = \App\Models\User::where('email', 'google@example.com')->firstOrFail();
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
        $this->get(route('verification.notice'))->assertOk();

        $this->get(route('google.callback'))->assertSessionMissing('ga4_event');
        $this->assertSame(1, DB::table('users')->where('email', 'google@example.com')->count());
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
