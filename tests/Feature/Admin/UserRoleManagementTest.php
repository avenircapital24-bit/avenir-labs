<?php

namespace Tests\Feature\Admin;

use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserRoleManagementTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_partners_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_payment_submissions_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012334_create_permission_tables.php']);

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('position')->nullable();
        });

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('tim_internal', 'web');
        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('editor', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_admin_can_change_role_from_tim_internal_edit(): void
    {
        $user = User::factory()->create();
        $user->assignRole('tim_internal');

        $response = $this->actingAs($this->admin)->put(
            route('admin.tim-internal.update', $user->id),
            [
                'name' => $user->name,
                'email' => $user->email,
                'position' => 'Research Analyst',
                'role' => 'editor',
            ]
        );

        $response->assertRedirect();
        $this->assertTrue($user->fresh()->hasRole('editor'));
        $this->assertFalse($user->fresh()->hasRole('tim_internal'));
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'position' => 'Research Analyst',
        ]);
    }

    public function test_admin_can_change_role_from_mitra_edit(): void
    {
        $user = User::factory()->create();
        $user->assignRole('mitra');
        $partner = Partner::create([
            'user_id' => $user->id,
            'certification' => 'Initial certification',
            'specializations' => ['Equity'],
            'bank_name' => 'BCA',
            'bank_account_number' => '123456',
            'bank_account_name' => 'Mitra User',
        ]);

        $response = $this->actingAs($this->admin)->put(
            route('admin.mitra.update', $partner->id),
            [
                'certification' => 'Updated certification',
                'specializations' => 'Equity, Macro',
                'portfolio_link' => 'https://example.com/portfolio',
                'bank_name' => 'Mandiri',
                'bank_account_number' => '654321',
                'bank_account_name' => 'Mitra User',
                'phone_number' => '08123456789',
                'position' => 'Research Partner',
                'role' => 'editor',
            ]
        );

        $response->assertRedirect();
        $this->assertTrue($user->fresh()->hasRole('editor'));
        $this->assertFalse($user->fresh()->hasRole('mitra'));
        $this->assertDatabaseHas('partners', [
            'id' => $partner->id,
            'certification' => 'Updated certification',
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'position' => 'Research Partner',
            'phone_number' => '08123456789',
        ]);
    }

}
