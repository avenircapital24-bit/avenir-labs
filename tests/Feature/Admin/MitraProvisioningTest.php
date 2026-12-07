<?php

namespace Tests\Feature\Admin;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MitraProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('mitra', 'web');

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_admin_can_provision_a_role_only_user_as_pending_partner(): void
    {
        $user = User::factory()->create();
        $user->assignRole('mitra');

        $response = $this->actingAs($this->admin)->post(route('admin.mitra.provision'), $this->partnerData($user));

        $response->assertRedirect();
        $partner = Partner::where('user_id', $user->id)->firstOrFail();

        $this->assertFalse($partner->is_verified);
        $this->assertTrue($user->fresh()->hasRole('mitra'));
        $this->assertDatabaseHas('partners', [
            'id' => $partner->id,
            'certification' => 'CFA',
            'bank_name' => 'BCA',
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'phone_number' => '08123456789',
            'position' => 'Research Partner',
        ]);

        $this->get(route('admin.mitra.index', ['search' => $user->email]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('mitra.data.0.email', $user->email)
                ->where('mitra.data.0.is_unprovisioned', false)
                ->where('mitra.data.0.is_verified', false)
                ->has('eligibleMitraUsers', 0)
            );
    }

    public function test_admin_index_includes_role_only_users_as_unprovisioned_rows_without_creating_partners(): void
    {
        $eligibleUser = User::factory()->create(['email' => 'eligible@example.test']);
        $eligibleUser->assignRole('mitra');

        $linkedUser = User::factory()->create(['email' => 'linked@example.test']);
        $linkedUser->assignRole('mitra');
        Partner::create(['user_id' => $linkedUser->id]);

        $otherUser = User::factory()->create(['email' => 'other@example.test']);

        $response = $this->actingAs($this->admin)->get(
            route('admin.mitra.index', ['search' => 'eligible@example.test'])
        );

        $response->assertInertia(fn (Assert $page) => $page
            ->where('mitra.data.0.email', 'eligible@example.test')
            ->where('mitra.data.0.is_unprovisioned', true)
            ->where('mitra.data.0.is_verified', false)
            ->has('mitra.data', 1)
            ->has('eligibleMitraUsers', 1)
        );
        $this->assertDatabaseMissing('partners', ['user_id' => $eligibleUser->id]);

        $this->get(route('admin.mitra.index'))
            ->assertInertia(fn (Assert $page) => $page->has('mitra.data', 2));

        $this->get(route('admin.mitra.index', ['search' => 'linked@example.test']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('mitra.data.0.email', 'linked@example.test')
                ->where('mitra.data.0.is_unprovisioned', false)
                ->has('mitra.data', 1)
            );
    }

    public function test_admin_index_paginates_combined_partner_and_role_only_rows(): void
    {
        foreach (range(1, 11) as $index) {
            $user = User::factory()->create();
            $user->assignRole('mitra');
        }

        $this->actingAs($this->admin)
            ->get(route('admin.mitra.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('mitra.data', 10)
                ->where('mitra.total', 11)
            );

        $this->get(route('admin.mitra.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('mitra.data', 1)
                ->where('mitra.total', 11)
            );
    }

    public function test_provisioning_rejects_users_without_mitra_role_or_with_existing_partner(): void
    {
        $otherUser = User::factory()->create();
        $mitraUser = User::factory()->create();
        $mitraUser->assignRole('mitra');
        Partner::create(['user_id' => $mitraUser->id]);

        $this->actingAs($this->admin)
            ->post(route('admin.mitra.provision'), $this->partnerData($otherUser))
            ->assertSessionHasErrors('user_id');

        $this->post(route('admin.mitra.provision'), $this->partnerData($mitraUser))
            ->assertSessionHasErrors('user_id');
    }

    public function test_only_admins_can_provision_partner_records(): void
    {
        $user = User::factory()->create();
        $user->assignRole('mitra');

        $this->actingAs($user)
            ->post(route('admin.mitra.provision'), $this->partnerData($user))
            ->assertForbidden();

        $this->assertDatabaseMissing('partners', ['user_id' => $user->id]);
    }

    private function partnerData(User $user): array
    {
        return [
            'user_id' => $user->id,
            'certification' => 'CFA',
            'specializations' => 'Banking, Equity',
            'portfolio_link' => 'https://example.test/portfolio',
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_name' => $user->name,
            'phone_number' => '08123456789',
        ];
    }
}
