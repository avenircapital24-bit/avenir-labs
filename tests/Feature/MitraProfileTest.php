<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Partner;
use App\Models\Research;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MitraProfileTest extends TestCase
{
    use RefreshDatabase;

    protected User $mitraUser;
    protected Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('mitra', 'web');
        Role::findOrCreate('kontributor', 'web');

        $this->mitraUser = User::factory()->create([
            'name' => 'Budi Sudarsono',
            'email' => 'budi.mitra@test.id',
        ]);
        $this->mitraUser->assignRole('mitra');

        $this->partner = Partner::create([
            'user_id' => $this->mitraUser->id,
            'certification' => 'WPSA Analyst',
            'specializations' => ['Banking', 'Macroeconomy'],
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_name' => 'Budi Sudarsono',
            'is_verified' => true,
        ]);
    }

    public function test_mitra_public_profile_returns_correct_karya_count(): void
    {
        // 2 researches
        Research::create([
            'title' => 'Riset BBRI 2026',
            'slug' => 'riset-bbri-2026',
            'ticker' => 'BBRI',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        Research::create([
            'title' => 'Riset BMRI 2026',
            'slug' => 'riset-bmri-2026',
            'ticker' => 'BMRI',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        // 2 published articles
        Article::create([
            'title' => 'Analisis Saham Bank',
            'slug' => 'analisis-saham-bank',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        Article::create([
            'title' => 'Outlook Makro Q3',
            'slug' => 'outlook-makro-q3',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        // 1 draft article (should NOT be counted in public profile)
        Article::create([
            'title' => 'Draft Artikel',
            'slug' => 'draft-artikel',
            'user_id' => $this->mitraUser->id,
            'status' => 'draft',
        ]);

        $response = $this->get(route('mitra.profile.public', $this->mitraUser->id));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PartnerProfile')
            ->has('researches', 2)
            ->has('articles', 2)
            ->where('contributor.name', 'Budi Sudarsono')
        );
    }

    public function test_mitra_list_page_returns_correct_konten_terbit_count(): void
    {
        // 1 research
        Research::create([
            'title' => 'Riset ASII 2026',
            'slug' => 'riset-asii-2026',
            'ticker' => 'ASII',
            'author_id' => $this->mitraUser->id,
            'date' => now(),
        ]);

        // 2 published articles
        Article::create([
            'title' => 'Industri Otomotif Indonesia',
            'slug' => 'industri-otomotif-indonesia',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        Article::create([
            'title' => 'EV Trend 2026',
            'slug' => 'ev-trend-2026',
            'user_id' => $this->mitraUser->id,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->get(route('mitra'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/Partners')
            ->has('contributors', 1)
            ->where('contributors.0.konten_terbit', 3) // 1 research + 2 articles
            ->where('contributors.0.kanal', 'Katalog & Artikel')
        );
    }

    public function test_unverified_mitra_cannot_be_viewed_publicly(): void
    {
        $this->partner->update(['is_verified' => false]);

        $response = $this->get(route('mitra.profile.public', $this->mitraUser->id));

        $response->assertStatus(404);
    }
}
