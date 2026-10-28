<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegacyHtmlRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CheckMaintenanceMode::class]);
    }
    public function test_redirects_katalog_html_to_clean_katalog_route(): void
    {
        $response = $this->get('/katalog.html');
        $response->assertStatus(301);
        $response->assertRedirect('/katalog');
    }

    public function test_redirects_katalog_3_html_to_clean_katalog_route(): void
    {
        $response = $this->get('/katalog-3.html');
        $response->assertStatus(301);
        $response->assertRedirect('/katalog');
    }

    public function test_redirects_artikel_html_to_clean_artikel_route(): void
    {
        $response = $this->get('/artikel.html');
        $response->assertStatus(301);
        $response->assertRedirect('/artikel');
    }

    public function test_redirects_news_html_to_clean_news_route(): void
    {
        $response = $this->get('/news.html');
        $response->assertStatus(301);
        $response->assertRedirect('/news');
    }

    public function test_redirects_index_html_to_home(): void
    {
        $response = $this->get('/index.html');
        $response->assertStatus(301);
        $response->assertRedirect('/');
    }

    public function test_redirects_legacy_news_detail_pages_to_canonical_route(): void
    {
        $response = $this->get('/news-eral-xpeng-eido-mei-2026.html');
        $response->assertStatus(301);
        $response->assertRedirect('/news/eral-xpeng-eido-mei-2026');
    }

    public function test_redirects_legacy_artikel_detail_pages_to_canonical_route(): void
    {
        $response = $this->get('/artikel-pelemahan-rupiah-2026.html');
        $response->assertStatus(301);
        $response->assertRedirect('/artikel/pelemahan-rupiah-2026');
    }

    public function test_redirects_legacy_emiten_detail_html_to_katalog(): void
    {
        $response = $this->get('/bbri.html');
        $response->assertStatus(301);
        $response->assertRedirect('/katalog/bbri');
    }
}
