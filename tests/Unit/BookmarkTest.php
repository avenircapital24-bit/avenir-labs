<?php

namespace Tests\Unit;

use App\Models\Article;
use App\Models\ArticleBookmark;
use App\Models\News;
use App\Models\NewsBookmark;
use App\Models\Research;
use App\Models\ResearchBookmark;
use App\Models\User;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class BookmarkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_26_071241_create_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_26_083312_create_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_04_135007_add_slug_to_research_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_08_034006_add_user_id_to_articles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_15_144917_create_news_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_17_000002_create_research_bookmarks_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_22_190000_create_article_and_news_bookmarks_tables.php']);
    }

    public function test_article_bookmark_relations(): void
    {
        $user = User::factory()->create();
        $article = Article::create([
            'title' => 'Unit Test Article',
            'slug' => 'unit-test-article',
            'user_id' => $user->id,
        ]);

        $bookmark = ArticleBookmark::create([
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        $this->assertInstanceOf(Article::class, $bookmark->article);
        $this->assertEquals($article->id, $bookmark->article->id);

        $this->assertInstanceOf(User::class, $bookmark->user);
        $this->assertEquals($user->id, $bookmark->user->id);

        $this->assertTrue($article->bookmarks->contains($bookmark));
    }

    public function test_news_bookmark_relations(): void
    {
        $user = User::factory()->create();
        $news = News::create([
            'title' => 'Unit Test News',
            'slug' => 'unit-test-news',
        ]);

        $bookmark = NewsBookmark::create([
            'news_id' => $news->id,
            'user_id' => $user->id,
        ]);

        $this->assertInstanceOf(News::class, $bookmark->news);
        $this->assertEquals($news->id, $bookmark->news->id);

        $this->assertInstanceOf(User::class, $bookmark->user);
        $this->assertEquals($user->id, $bookmark->user->id);

        $this->assertTrue($news->bookmarks->contains($bookmark));
    }

    public function test_research_bookmark_relations(): void
    {
        $user = User::factory()->create();
        $research = Research::create([
            'title' => 'Unit Test Research',
            'slug' => 'unit-test-research',
        ]);

        $bookmark = ResearchBookmark::create([
            'research_id' => $research->id,
            'user_id' => $user->id,
        ]);

        $this->assertInstanceOf(Research::class, $bookmark->research);
        $this->assertEquals($research->id, $bookmark->research->id);

        $this->assertInstanceOf(User::class, $bookmark->user);
        $this->assertEquals($user->id, $bookmark->user->id);

        $this->assertTrue($research->bookmarks->contains($bookmark));
    }

    public function test_article_bookmark_unique_composite_constraint(): void
    {
        $this->expectException(QueryException::class);

        $user = User::factory()->create();
        $article = Article::create([
            'title' => 'Duplicate Article',
            'slug' => 'duplicate-article',
            'user_id' => $user->id,
        ]);

        ArticleBookmark::create([
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);

        // Attempt duplicate insert should trigger unique constraint exception
        ArticleBookmark::create([
            'article_id' => $article->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_news_bookmark_unique_composite_constraint(): void
    {
        $this->expectException(QueryException::class);

        $user = User::factory()->create();
        $news = News::create([
            'title' => 'Duplicate News',
            'slug' => 'duplicate-news',
        ]);

        NewsBookmark::create([
            'news_id' => $news->id,
            'user_id' => $user->id,
        ]);

        // Attempt duplicate insert should trigger unique constraint exception
        NewsBookmark::create([
            'news_id' => $news->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_cascading_delete_when_parent_items_are_deleted(): void
    {
        $user = User::factory()->create();
        $article = Article::create(['title' => 'Cascade Article', 'slug' => 'cascade-article', 'user_id' => $user->id]);
        $news = News::create(['title' => 'Cascade News', 'slug' => 'cascade-news']);
        $research = Research::create(['title' => 'Cascade Research', 'slug' => 'cascade-research']);

        ArticleBookmark::create(['article_id' => $article->id, 'user_id' => $user->id]);
        NewsBookmark::create(['news_id' => $news->id, 'user_id' => $user->id]);
        ResearchBookmark::create(['research_id' => $research->id, 'user_id' => $user->id]);

        $this->assertDatabaseCount('article_bookmarks', 1);
        $this->assertDatabaseCount('news_bookmarks', 1);
        $this->assertDatabaseCount('research_bookmarks', 1);

        $article->delete();
        $news->delete();
        $research->delete();

        $this->assertDatabaseCount('article_bookmarks', 0);
        $this->assertDatabaseCount('news_bookmarks', 0);
        $this->assertDatabaseCount('research_bookmarks', 0);
    }
}
