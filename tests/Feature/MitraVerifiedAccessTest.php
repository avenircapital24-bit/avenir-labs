<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MitraVerifiedAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('mitra', 'web');
    }

    public function test_role_only_and_pending_accounts_can_open_dashboard_but_are_redirected_from_other_tabs(): void
    {
        $user = User::factory()->create();
        $user->assignRole('mitra');

        $this->actingAs($user)->get(route('mitra.dashboard'))->assertOk();
        $this->get(route('mitra.profile'))
            ->assertRedirect(route('mitra.dashboard'))
            ->assertSessionHas('warning');
        $this->get(route('mitra.researches.index'))
            ->assertRedirect(route('mitra.dashboard'))
            ->assertSessionHas('warning');
        $this->post(route('mitra.researches.store'), ['title' => 'Blocked research'])
            ->assertRedirect(route('mitra.dashboard'))
            ->assertSessionHas('warning');

        Partner::create(['user_id' => $user->id, 'is_verified' => false]);

        $this->get(route('mitra.dashboard'))->assertOk();
        $this->get(route('mitra.articles.index'))
            ->assertRedirect(route('mitra.dashboard'))
            ->assertSessionHas('warning');
    }

    public function test_admin_approval_allows_mitra_access_and_activates_premium(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create();
        $user->assignRole('mitra');
        $partner = Partner::create(['user_id' => $user->id, 'is_verified' => false]);

        $this->actingAs($admin)
            ->post(route('admin.mitra.approve', $partner->id))
            ->assertRedirect();

        $this->assertTrue($user->fresh()->hasActivePremium());
        $this->actingAs($user)->get(route('mitra.profile'))->assertOk();
    }
}
