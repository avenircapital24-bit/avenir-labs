<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Research;
use App\Models\Ticker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class McpArticleResearchWriteTest extends TestCase
{
    use RefreshDatabase;

    private function callMcpTool(string $name, array $arguments): array
    {
        $response = $this->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => $name,
                'arguments' => $arguments,
            ],
        ]);

        $response->assertOk();
        $text = $response->json('result.content.0.text');
        return json_decode($text, true) ?? [];
    }

    public function test_tools_list_exposes_article_and_research_write_tools(): void
    {
        $response = $this->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ]);

        $response->assertOk();
        $toolNames = collect($response->json('result.tools'))->pluck('name')->all();

        $this->assertContains('create_article', $toolNames);
        $this->assertContains('update_article', $toolNames);
        $this->assertContains('create_research', $toolNames);
        $this->assertContains('update_research', $toolNames);
    }

    public function test_create_and_update_article_with_sanitization_and_slug_preservation(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create(['name' => 'Tim Avenir Research']);
        $admin->assignRole('admin');

        Ticker::create(['symbol' => 'BBCA', 'company_name' => 'Bank Central Asia Tbk']);

        $created = $this->callMcpTool('create_article', [
            'title' => 'Analisis Kuartal III BBCA',
            'content' => '<p>Laba bersih naik solid.</p><script>alert(1)</script><a href="javascript:evil()">Klik</a>',
            'category' => 'Analisis Saham',
            'sentiment' => 'positive',
            'author' => 'Tim Avenir Research',
            'tickers' => ['BBCA'],
        ]);

        $this->assertSame('success', $created['status']);
        $this->assertSame('draft', $created['article']['status']);

        $article = Article::find($created['article']['id']);
        $this->assertNotNull($article);
        $this->assertSame((string)$admin->id, (string)$article->user_id);
        $this->assertStringNotContainsString('<script>', $article->content);
        $this->assertStringNotContainsString('javascript:', $article->content);
        $this->assertStringContainsString('<p>Laba bersih naik solid.</p>', $article->content);
        $this->assertSame(['BBCA'], $article->tickers()->pluck('symbol')->all());

        $originalSlug = $article->slug;

        $updated = $this->callMcpTool('update_article', [
            'id' => $article->id,
            'title' => 'Analisis Kuartal III BBCA (Revisi)',
            'status' => 'published',
        ]);

        $this->assertSame('success', $updated['status']);
        $article->refresh();
        $this->assertSame($originalSlug, $article->slug);
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertStringContainsString('Laba bersih naik solid', $article->content);
    }

    public function test_create_and_update_research_defaults_to_draft_html(): void
    {
        $created = $this->callMcpTool('create_research', [
            'title' => 'PTBA Initiation Report',
            'ticker' => 'ptba',
            'sector' => 'Energy',
            'recommendation' => 'buy',
            'target_price' => 'Rp 3.200',
            'content' => '<h2>Investment Thesis</h2><p>Valuasi menarik.</p><iframe src="https://evil.test"></iframe>',
        ]);

        $this->assertSame('success', $created['status']);
        $this->assertSame('draft', $created['research']['status']);
        $this->assertSame('PTBA', $created['research']['ticker']);

        $research = Research::find($created['research']['id']);
        $this->assertNotNull($research);
        $this->assertSame('html', $research->format_type);
        $this->assertTrue((bool)$research->is_premium);
        $this->assertStringNotContainsString('<iframe', $research->content);

        $updated = $this->callMcpTool('update_research', [
            'slug' => $research->slug,
            'target_price' => 'Rp 3.500',
            'status' => 'pending_approval',
        ]);

        $this->assertSame('success', $updated['status']);
        $research->refresh();
        $this->assertSame('Rp 3.500', $research->target_price);
        $this->assertSame('pending_approval', $research->status);
    }
}
