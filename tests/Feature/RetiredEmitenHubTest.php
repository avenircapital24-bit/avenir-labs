<?php

namespace Tests\Feature;

use Tests\TestCase;

class RetiredEmitenHubTest extends TestCase
{
    public function test_emiten_hub_is_no_longer_public(): void
    {
        $this->get('/emiten')->assertNotFound();
        $this->get('/emiten?search=BBRI')->assertNotFound();
    }

    public function test_legacy_ticker_url_still_redirects_to_terminal(): void
    {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_06_03_012335_create_settings_table.php',
        ])->assertExitCode(0);

        $this->get('/emiten/bbri')
            ->assertStatus(301)
            ->assertRedirect('/desk-brief/terminal?symbol=BBRI');
    }

    public function test_main_sitemap_remains_available_without_emiten_hub(): void
    {
        config(['app.url' => 'https://researchavenir.com']);

        $this->artisan('migrate', ['--path' => [
            'database/migrations/2026_05_26_071241_create_research_table.php',
            'database/migrations/2026_06_03_012336_create_pages_table.php',
            'database/migrations/2026_06_04_135007_add_slug_to_research_table.php',
        ]])->assertExitCode(0);

        $this->get('/sitemap-main.xml')
            ->assertOk()
            ->assertSee('<loc>https://researchavenir.com/katalog</loc>', false)
            ->assertDontSee('<loc>https://researchavenir.com/emiten</loc>', false);
    }
}