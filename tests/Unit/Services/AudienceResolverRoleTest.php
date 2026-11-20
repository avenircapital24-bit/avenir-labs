<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\Brevo\AudienceResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AudienceResolverRoleTest extends TestCase
{
    use RefreshDatabase;

    protected AudienceResolverService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AudienceResolverService();

        // Inisialisasi seluruh role yang terdaftar di database
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('tim_internal', 'web');
        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('subscriber', 'web');
        Role::findOrCreate('editor', 'web');
        Role::findOrCreate('client', 'web');
        Role::findOrCreate('user', 'web');
    }

    /**
     * Test target audiens ke salah satu role (misal: hanya role 'mitra')
     */
    public function test_it_resolves_recipients_for_a_single_role(): void
    {
        $mitraUser = User::factory()->create(['name' => 'Mitra Analis', 'email' => 'mitra@avenir.co.id']);
        $mitraUser->assignRole('mitra');

        $regularUser = User::factory()->create(['name' => 'User Biasa', 'email' => 'user@avenir.co.id']);
        $regularUser->assignRole('user');

        $adminUser = User::factory()->create(['name' => 'Admin', 'email' => 'admin@avenir.co.id']);
        $adminUser->assignRole('admin');

        // Target HANYA 'mitra'
        $recipients = $this->service->resolve('role', ['roles' => ['mitra']]);

        $this->assertCount(1, $recipients);
        $this->assertEquals('mitra@avenir.co.id', $recipients[0]['email']);
        $this->assertEquals('Mitra Analis', $recipients[0]['name']);
    }

    /**
     * Test target audiens ke beberapa role (misal: 'subscriber' dan 'mitra')
     */
    public function test_it_resolves_recipients_for_multiple_selected_roles(): void
    {
        $subscriber = User::factory()->create(['name' => 'Subscriber Pro', 'email' => 'subscriber@avenir.co.id']);
        $subscriber->assignRole('subscriber');

        $mitra = User::factory()->create(['name' => 'Mitra Analis', 'email' => 'mitra@avenir.co.id']);
        $mitra->assignRole('mitra');

        $editor = User::factory()->create(['name' => 'Editor Konten', 'email' => 'editor@avenir.co.id']);
        $editor->assignRole('editor');

        $regularUser = User::factory()->create(['name' => 'Regular User', 'email' => 'regular@avenir.co.id']);
        $regularUser->assignRole('user');

        // Target 'subscriber' dan 'mitra'
        $recipients = $this->service->resolve('role', ['roles' => ['subscriber', 'mitra']]);

        $this->assertCount(2, $recipients);
        $resolvedEmails = collect($recipients)->pluck('email')->sort()->values()->all();
        $this->assertEquals(['mitra@avenir.co.id', 'subscriber@avenir.co.id'], $resolvedEmails);
    }

    /**
     * Test target audiens ke semua role yang tersedia di database
     */
    public function test_it_resolves_recipients_for_all_database_roles(): void
    {
        $allRoles = ['admin', 'tim_internal', 'mitra', 'subscriber', 'editor', 'client', 'user'];

        $createdUsers = [];
        foreach ($allRoles as $roleName) {
            $user = User::factory()->create([
                'name' => 'User ' . ucfirst($roleName),
                'email' => "{$roleName}@avenir.co.id"
            ]);
            $user->assignRole($roleName);
            $createdUsers[] = "{$roleName}@avenir.co.id";
        }

        // Target SEMUA role
        $recipients = $this->service->resolve('role', ['roles' => $allRoles]);

        $this->assertCount(count($allRoles), $recipients);
        $resolvedEmails = collect($recipients)->pluck('email')->sort()->values()->all();
        sort($createdUsers);
        $this->assertEquals($createdUsers, $resolvedEmails);
    }

    /**
     * Test deduplikasi jika pengguna memiliki lebih dari 1 role yang sama-sama ditarget
     */
    public function test_it_deduplicates_users_having_multiple_matched_roles(): void
    {
        $multiRoleUser = User::factory()->create(['name' => 'Staff Analis', 'email' => 'analis@avenir.co.id']);
        $multiRoleUser->assignRole(['tim_internal', 'mitra', 'editor']);

        $recipients = $this->service->resolve('role', ['roles' => ['tim_internal', 'mitra', 'editor']]);

        $this->assertCount(1, $recipients);
        $this->assertEquals('analis@avenir.co.id', $recipients[0]['email']);
    }

    /**
     * Test jika kriteria role kosong maka mengembalikan array kosong
     */
    public function test_it_returns_empty_when_no_roles_are_selected(): void
    {
        $user = User::factory()->create(['name' => 'User Biasa', 'email' => 'user@avenir.co.id']);
        $user->assignRole('user');

        $recipients = $this->service->resolve('role', ['roles' => []]);

        $this->assertCount(0, $recipients);
    }
}
