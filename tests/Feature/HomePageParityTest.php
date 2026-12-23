<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2026_05_26_071241_create_research_table.php',
            'database/migrations/2026_05_26_083312_create_articles_table.php',
            'database/migrations/2026_05_30_134010_create_tickers_table.php',
            'database/migrations/2026_06_03_012335_create_settings_table.php',
            'database/migrations/2026_06_04_135007_add_slug_to_research_table.php',
            'database/migrations/2026_06_07_045031_create_article_ticker_table.php',
            'database/migrations/2026_06_15_144917_create_news_table.php',
            'database/migrations/2026_08_27_110000_add_status_and_rejection_reason_to_research_table.php',
        ]])->assertSuccessful();
    }

    public function test_home_uses_empty_collections_when_content_is_missing(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('V2/Home')
            ->has('risetUnggulan', 0)
            ->has('insightTerbaru', 0)
            ->has('headlinesPasar', 0)
            ->where('isEligibleForTrial', false));
    }

    public function test_missing_recommendation_and_target_are_not_invented(): void
    {
        DB::table('research')->insert([
            'title' => 'Test research', 'ticker' => 'TEST', 'slug' => 'test-research',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('V2/Home')
            ->has('risetUnggulan', 1)
            ->where('risetUnggulan.0.headline', 'Test research')
            ->where('risetUnggulan.0.rating', '')
            ->where('risetUnggulan.0.targetPrice', null)
            ->where('risetUnggulan.0.upside', null)
            ->where('risetUnggulan.0.has_pdf', false));
    }
}