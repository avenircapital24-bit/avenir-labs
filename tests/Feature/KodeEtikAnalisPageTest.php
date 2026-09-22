<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KodeEtikAnalisPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012335_create_settings_table.php']);
    }

    public function test_kode_etik_analis_page_can_be_rendered(): void
    {
        $response = $this->get(route('kode-etik-analis'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/KodeEtikAnalis')
            ->has('meta')
            ->where('meta.title', 'Kode Etik Analis & Pedoman Riset | Avenir Research')
        );
    }
}
