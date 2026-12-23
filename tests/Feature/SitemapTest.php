<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\News;
use App\Models\Research;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    private const LONG_BODY = '<p>Isi analisis yang cukup untuk dibaca.</p>';

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = User::factory()->create();
    }

    public function test_articles_ending_in_a_number_are_listed(): void
    {
        $this->article('Target IHSG di 2027', 'target-ihsg-di-2027');

        $this->assertContains('https://researchavenir.com/artikel/target-ihsg-di-2027', $this->locs('articles'));
    }

    public function test_only_duplicates_that_really_redirect_are_left_out(): void
    {
        $this->article('Rupiah Melemah', 'rupiah-melemah');
        $this->article('Rupiah Melemah', 'rupiah-melemah-2');
        $this->article('Rupiah Melemah Lagi', 'rupiah-melemah-3');

        $locs = $this->locs('articles');

        $this->assertContains('https://researchavenir.com/artikel/rupiah-melemah', $locs);
        $this->assertNotContains('https://researchavenir.com/artikel/rupiah-melemah-2', $locs);
        $this->assertContains('https://researchavenir.com/artikel/rupiah-melemah-3', $locs);
        $this->get('/artikel/rupiah-melemah-2')->assertRedirect('/artikel/rupiah-melemah')->assertStatus(301);
    }

    public function test_drafts_empty_articles_and_foreign_canonicals_are_left_out(): void
    {
        $this->article('Terbit', 'terbit');
        $this->article('Draf', 'draf', ['status' => 'draft']);
        $this->article('Menunggu', 'menunggu', ['status' => 'pending_approval']);
        $this->article('Kosong', 'kosong', ['content' => "<p><br></p><p>\r\n&nbsp;</p>"]);
        $this->article('Salinan', 'salinan', ['canonical_url' => 'https://researchavenir.com/artikel/terbit']);
        $this->article('Canonical Sendiri', 'canonical-sendiri', ['canonical_url' => 'https://www.researchavenir.com/artikel/canonical-sendiri/']);

        $this->assertEqualsCanonicalizing([
            'https://researchavenir.com/artikel/terbit',
            'https://researchavenir.com/artikel/canonical-sendiri',
        ], $this->locs('articles'));
    }

    public function test_research_lists_published_reports_and_keeps_hash_slugs_that_do_not_redirect(): void
    {
        $this->research('bbri-3q26-652a1b2c3d4e5');
        $this->research('tlkm-3q26');
        $this->research('tlkm-3q26-652a1b2c3d4e5');
        $this->research('indonesia-2027', ['status' => 'draft']);

        $katalog = array_values(array_filter($this->locs('main'), fn ($loc) => str_contains($loc, '/katalog/')));

        $this->assertEqualsCanonicalizing([
            'https://researchavenir.com/katalog/bbri-3q26-652a1b2c3d4e5',
            'https://researchavenir.com/katalog/tlkm-3q26',
        ], $katalog);
    }

    public function test_news_covers_own_and_long_items_but_not_thin_syndicated_ones(): void
    {
        $this->news('Laba BBCA Tumbuh 7', 'laba-bbca-tumbuh-7', ['author_id' => $this->author->id]);
        $this->news('Berita Panjang', 'berita-panjang', ['content' => '<p>' . str_repeat('kata ', 100) . '</p>']);
        $this->news('Cuplikan', 'cuplikan', ['content' => '<p>Pendek.</p>']);
        $this->news('Cuplikan Bertag', 'cuplikan-bertag', ['content' => '<p class="' . str_repeat('x', 400) . '">Pendek.</p>']);
        $this->news('Draf', 'draf', ['author_id' => $this->author->id, 'status' => 'draft']);

        $expected = [
            'https://researchavenir.com/news/laba-bbca-tumbuh-7',
            'https://researchavenir.com/news/berita-panjang',
        ];

        $this->assertEqualsCanonicalizing($expected, $this->locs('news'));
        $this->assertSame([], $this->locs('news-archive'));

        $feed = $this->get('/feed/news')->assertOk()->getContent();
        $this->assertStringContainsString('/news/laba-bbca-tumbuh-7<', $feed);
        $this->assertStringNotContainsString('/news/cuplikan', $feed);
    }

    public function test_news_older_than_two_days_moves_to_the_archive_without_overlap(): void
    {
        $rows = [];
        foreach (range(1, 505) as $i) {
            $rows[] = [
                'title' => "Berita $i", 'slug' => "berita-$i", 'status' => 'published', 'is_paid' => 0,
                'content' => self::LONG_BODY, 'author_id' => $this->author->id,
                // 502 berita dalam dua hari terakhir, 3 lebih lama.
                'published_at' => $i <= 502 ? now()->subMinutes($i) : now()->subHours(49),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            News::insert($chunk);
        }

        $latest = $this->locs('news');
        $archive = $this->locs('news-archive');

        $this->assertCount(500, $latest);
        $this->assertSame('https://researchavenir.com/news/berita-1', $latest[0]);
        $this->assertCount(5, $archive);
        $this->assertSame([], array_intersect($latest, $archive));
        $this->assertContains('https://researchavenir.com/news/berita-505', $archive);
        $this->assertContains('https://researchavenir.com/sitemap-news-archive.xml', $this->locs(null));
    }

    /** @return list<string> */
    private function locs(?string $section): array
    {
        $response = $this->get($section ? "/sitemap-$section.xml" : '/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);

        $locs = [];
        foreach ($xml->children() as $entry) {
            $locs[] = (string) $entry->loc;
        }

        return $locs;
    }

    private function article(string $title, string $slug, array $extra = []): Article
    {
        return Article::create([
            'title' => $title, 'slug' => $slug, 'content' => self::LONG_BODY, 'status' => 'published',
            'user_id' => $this->author->id, 'published_at' => now()->subDay(), ...$extra,
        ]);
    }

    private function news(string $title, string $slug, array $extra = []): News
    {
        return News::create([
            'title' => $title, 'slug' => $slug, 'content' => self::LONG_BODY, 'status' => 'published',
            'is_paid' => false, 'published_at' => now()->subDay(), ...$extra,
        ]);
    }

    private function research(string $slug, array $extra = []): Research
    {
        return Research::create([
            'title' => "Riset $slug", 'slug' => $slug, 'ticker' => 'BBRI', 'date' => '2026-12-01',
            'author_id' => $this->author->id, 'status' => 'published', ...$extra,
        ]);
    }
}
