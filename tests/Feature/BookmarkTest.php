<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleBookmark;
use App\Models\News;
use App\Models\NewsBookmark;
use App\Models\Research;
use App\Models\ResearchBookmark;
use App\Models\Ticker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BookmarkTest extends TestCase
{
    protected User $user;
    protected User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_26_071241_create_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_26_083312_create_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_partners_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_tickers_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_140724_create_comments_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_payment_submissions_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_unlocked_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012334_create_permission_tables.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012335_create_settings_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_04_135007_add_slug_to_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_08_034006_add_user_id_to_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_15_144917_create_news_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_16_134944_create_research_comments_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_17_000001_create_research_view_logs_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_17_000002_create_research_bookmarks_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_22_201649_add_subscription_ends_at_to_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_23_103421_create_article_view_logs_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_23_112645_create_app_likes_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_23_112645_create_app_comments_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_23_112645_create_app_shares_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_24_081404_create_subscription_packages_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_08_26_143000_add_rejection_reason_to_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_08_27_110000_add_status_and_rejection_reason_to_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_14_000000_add_subscription_package_id_to_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_16_000000_add_sentiment_to_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_17_011500_create_news_view_logs_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_22_190000_create_article_and_news_bookmarks_tables.php']);

        Role::findOrCreate('user', 'web');

        $this->user = User::factory()->create([
            'email' => 'bookmark.tester@test.id',
            'name' => 'Bookmark Tester',
        ]);
        $this->user->assignRole('user');

        $this->otherUser = User::factory()->create([
            'email' => 'other.user@test.id',
            'name' => 'Other User',
        ]);
        $this->otherUser->assignRole('user');
    }

    public function test_guest_cannot_access_bookmarks_hub_and_is_redirected_to_login(): void
    {
        $response = $this->get('/bookmarks');
        $response->assertRedirect('/login');

        $aliasResponse = $this->get('/tersimpan');
        $aliasResponse->assertRedirect('/login');
    }

    public function test_guest_cannot_toggle_bookmarks(): void
    {
        $research = Research::create([
            'title' => 'Riset BBCA Test',
            'slug' => 'riset-bbca-test',
            'status' => 'published',
        ]);
        $article = Article::create([
            'title' => 'Artikel Analisis Test',
            'slug' => 'artikel-analisis-test',
            'status' => 'published',
            'user_id' => $this->user->id,
        ]);
        $news = News::create([
            'title' => 'Berita Pasar Test',
            'slug' => 'berita-pasar-test',
            'status' => 'published',
        ]);

        $this->post("/katalog/{$research->id}/bookmark")->assertRedirect('/login');
        $this->post("/artikel/{$article->id}/bookmark")->assertRedirect('/login');
        $this->post("/news/{$news->id}/bookmark")->assertRedirect('/login');
    }

    public function test_authenticated_user_can_toggle_research_bookmark(): void
    {
        $research = Research::create([
            'title' => 'Riset BBRI Valuation',
            'slug' => 'riset-bbri-valuation',
            'status' => 'published',
        ]);

        // 1. Bookmark (Add)
        $response1 = $this->actingAs($this->user)->postJson("/katalog/{$research->id}/bookmark");
        $response1->assertOk();
        $response1->assertJson([
            'is_bookmarked' => true,
            'bookmark_count' => 1,
        ]);

        $this->assertDatabaseHas('research_bookmarks', [
            'research_id' => $research->id,
            'user_id' => $this->user->id,
        ]);

        // 2. Un-bookmark (Remove)
        $response2 = $this->actingAs($this->user)->postJson("/katalog/{$research->id}/bookmark");
        $response2->assertOk();
        $response2->assertJson([
            'is_bookmarked' => false,
            'bookmark_count' => 0,
        ]);

        $this->assertDatabaseMissing('research_bookmarks', [
            'research_id' => $research->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_authenticated_user_can_toggle_article_bookmark(): void
    {
        $article = Article::create([
            'title' => 'Makroekonomi Global & Dampak IHSG',
            'slug' => 'makroekonomi-global-dampak-ihsg',
            'status' => 'published',
            'user_id' => $this->user->id,
        ]);

        // 1. Bookmark (Add)
        $response1 = $this->actingAs($this->user)->postJson("/artikel/{$article->id}/bookmark");
        $response1->assertOk();
        $response1->assertJson([
            'is_bookmarked' => true,
            'bookmark_count' => 1,
        ]);

        $this->assertDatabaseHas('article_bookmarks', [
            'article_id' => $article->id,
            'user_id' => $this->user->id,
        ]);

        // 2. Un-bookmark (Remove)
        $response2 = $this->actingAs($this->user)->postJson("/artikel/{$article->id}/bookmark");
        $response2->assertOk();
        $response2->assertJson([
            'is_bookmarked' => false,
            'bookmark_count' => 0,
        ]);

        $this->assertDatabaseMissing('article_bookmarks', [
            'article_id' => $article->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_authenticated_user_can_toggle_news_bookmark(): void
    {
        $news = News::create([
            'title' => 'The Fed Tahan Suku Bunga Acuan',
            'slug' => 'the-fed-tahan-suku-bunga-acuan',
            'status' => 'published',
        ]);

        // 1. Bookmark (Add)
        $response1 = $this->actingAs($this->user)->postJson("/news/{$news->id}/bookmark");
        $response1->assertOk();
        $response1->assertJson([
            'is_bookmarked' => true,
            'bookmark_count' => 1,
        ]);

        $this->assertDatabaseHas('news_bookmarks', [
            'news_id' => $news->id,
            'user_id' => $this->user->id,
        ]);

        // 2. Un-bookmark (Remove)
        $response2 = $this->actingAs($this->user)->postJson("/news/{$news->id}/bookmark");
        $response2->assertOk();
        $response2->assertJson([
            'is_bookmarked' => false,
            'bookmark_count' => 0,
        ]);

        $this->assertDatabaseMissing('news_bookmarks', [
            'news_id' => $news->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_toggle_bookmark_returns_404_for_invalid_id(): void
    {
        $this->actingAs($this->user)->postJson('/katalog/99999/bookmark')->assertNotFound();
        $this->actingAs($this->user)->postJson('/artikel/99999/bookmark')->assertNotFound();
        $this->actingAs($this->user)->postJson('/news/99999/bookmark')->assertNotFound();
    }

    public function test_authenticated_user_can_view_bookmarks_hub_with_filtered_props(): void
    {
        // Researches
        $r1 = Research::create(['title' => 'Riset User 1', 'slug' => 'riset-user-1', 'status' => 'published']);
        $r2 = Research::create(['title' => 'Riset Other User', 'slug' => 'riset-other-user', 'status' => 'published']);
        ResearchBookmark::create(['research_id' => $r1->id, 'user_id' => $this->user->id]);
        ResearchBookmark::create(['research_id' => $r2->id, 'user_id' => $this->otherUser->id]);

        // Articles
        $a1 = Article::create(['title' => 'Artikel User 1', 'slug' => 'artikel-user-1', 'status' => 'published', 'user_id' => $this->user->id]);
        $a2 = Article::create(['title' => 'Artikel Other User', 'slug' => 'artikel-other-user', 'status' => 'published', 'user_id' => $this->otherUser->id]);
        ArticleBookmark::create(['article_id' => $a1->id, 'user_id' => $this->user->id]);
        ArticleBookmark::create(['article_id' => $a2->id, 'user_id' => $this->otherUser->id]);

        // News
        $n1 = News::create(['title' => 'News User 1', 'slug' => 'news-user-1', 'status' => 'published']);
        $n2 = News::create(['title' => 'News Other User', 'slug' => 'news-other-user', 'status' => 'published']);
        NewsBookmark::create(['news_id' => $n1->id, 'user_id' => $this->user->id]);
        NewsBookmark::create(['news_id' => $n2->id, 'user_id' => $this->otherUser->id]);

        // Request /bookmarks
        $response = $this->actingAs($this->user)->get('/bookmarks');
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/Bookmarks/Index')
            ->has('researches', 1)
            ->where('researches.0.id', $r1->id)
            ->has('articles', 1)
            ->where('articles.0.id', $a1->id)
            ->has('news', 1)
            ->where('news.0.id', $n1->id)
        );

        // Request alias /tersimpan (redirects to /bookmarks)
        $aliasResponse = $this->actingAs($this->user)->get('/tersimpan');
        $aliasResponse->assertRedirect(route('bookmarks.index'));
    }

    public function test_detail_pages_reflect_is_bookmarked_prop_for_authenticated_user(): void
    {
        $article = Article::create([
            'title' => 'Artikel Riset Komprehensif',
            'slug' => 'artikel-riset-komprehensif',
            'status' => 'published',
            'user_id' => $this->user->id,
        ]);
        $news = News::create([
            'title' => 'Berita Valuasi Perbankan',
            'slug' => 'berita-valuasi-perbankan',
            'status' => 'published',
        ]);

        // Case 1: Unbookmarked
        $this->actingAs($this->user)->get("/artikel/{$article->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/ArtikelDetail')
                ->where('article.is_bookmarked', false)
            );

        $this->actingAs($this->user)->get("/news/{$news->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/NewsDetail')
                ->where('news.is_bookmarked', false)
            );

        // Case 2: Bookmarked
        ArticleBookmark::create(['article_id' => $article->id, 'user_id' => $this->user->id]);
        NewsBookmark::create(['news_id' => $news->id, 'user_id' => $this->user->id]);

        $this->actingAs($this->user)->get("/artikel/{$article->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/ArtikelDetail')
                ->where('article.is_bookmarked', true)
            );

        $this->actingAs($this->user)->get("/news/{$news->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/NewsDetail')
                ->where('news.is_bookmarked', true)
            );
    }
}
