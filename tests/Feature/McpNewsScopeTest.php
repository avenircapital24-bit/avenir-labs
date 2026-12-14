<?php

namespace Tests\Feature;

use App\Models\News;
use App\Models\Ticker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class McpNewsScopeTest extends TestCase
{
    use RefreshDatabase;

    private function setNewsToken(string $token): void
    {
        putenv("MCP_NEWS_SECRET_KEY={$token}");
        $_ENV['MCP_NEWS_SECRET_KEY'] = $token;
        $_SERVER['MCP_NEWS_SECRET_KEY'] = $token;
    }

    protected function tearDown(): void
    {
        putenv('MCP_NEWS_SECRET_KEY');
        unset($_ENV['MCP_NEWS_SECRET_KEY'], $_SERVER['MCP_NEWS_SECRET_KEY']);
        parent::tearDown();
    }

    public function test_news_mcp_rejects_missing_or_invalid_token(): void
    {
        $this->setNewsToken('secret-news-token-123');

        $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])->assertStatus(401);

        $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], ['Authorization' => 'Bearer wrong-token'])->assertStatus(401);
    }

    public function test_news_mcp_exposes_only_news_tools_and_blocks_other_tools(): void
    {
        $this->setNewsToken('secret-news-token-123');

        $listRes = $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], ['Authorization' => 'Bearer secret-news-token-123']);

        $listRes->assertOk();
        $toolNames = collect($listRes->json('result.tools'))->pluck('name')->all();

        $this->assertSame(['search_news', 'get_news_detail', 'create_news', 'update_news'], $toolNames);

        $blockedRes = $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'create_article',
                'arguments' => ['title' => 'Test', 'content' => 'Test'],
            ],
        ], ['Authorization' => 'Bearer secret-news-token-123']);

        $blockedRes->assertOk();
        $payload = json_decode($blockedRes->json('result.content.0.text'), true);
        $this->assertSame('error', $payload['status']);
        $this->assertStringContainsString('Akses ditolak', $payload['message']);
    }

    public function test_create_publish_search_and_update_news_via_isolated_endpoint(): void
    {
        $this->setNewsToken('secret-news-token-123');

        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create(['name' => 'Admin Avenir']);
        $admin->assignRole('admin');
        Ticker::create(['symbol' => 'BBCA', 'company_name' => 'Bank Central Asia Tbk']);

        $createRes = $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'create_news',
                'arguments' => [
                    'title' => 'BBCA Catat Pertumbuhan Kredit Solid',
                    'content' => '<p>Penyaluran kredit tumbuh positif.</p><script>alert(1)</script>',
                    'category' => 'Market',
                    'sentiment' => 'positive',
                    'is_featured' => true,
                    'tickers' => ['BBCA'],
                ],
            ],
        ], ['X-MCP-KEY' => 'secret-news-token-123']);

        $createRes->assertOk();
        $created = json_decode($createRes->json('result.content.0.text'), true);

        $this->assertSame('success', $created['status']);
        $this->assertSame('published', $created['news']['status']);
        $this->assertTrue($created['news']['is_featured']);
        $this->assertSame(['BBCA'], $created['news']['tickers']);

        $news = News::find($created['news']['id']);
        $this->assertNotNull($news);
        $this->assertNotNull($news->published_at);
        $this->assertSame((string)$admin->id, (string)$news->author_id);
        $this->assertStringNotContainsString('<script>', $news->content);

        $originalSlug = $news->slug;

        $updateRes = $this->postJson('/api/mcp/news', [
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_news',
                'arguments' => [
                    'id' => $news->id,
                    'title' => 'BBCA Catat Pertumbuhan Kredit Solid Q4',
                ],
            ],
        ], ['X-MCP-KEY' => 'secret-news-token-123']);

        $updateRes->assertOk();
        $updated = json_decode($updateRes->json('result.content.0.text'), true);
        $this->assertSame('success', $updated['status']);
        $news->refresh();
        $this->assertSame($originalSlug, $news->slug);
        $this->assertSame('BBCA Catat Pertumbuhan Kredit Solid Q4', $news->title);
    }
}
