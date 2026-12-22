<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class McpArticlesEditorialScopeTest extends TestCase
{
    use RefreshDatabase;

    private function callArticlesMcp(string $method, array $params = [], ?string $token = null)
    {
        $headers = [];
        if ($token !== null) {
            $headers['Authorization'] = "Bearer {$token}";
        }

        return $this->postJson('/api/mcp/articles', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params,
        ], $headers);
    }

    private function callArticlesTool(string $name, array $arguments = [], string $token = 'articles-secret'): array
    {
        $res = $this->callArticlesMcp('tools/call', [
            'name' => $name,
            'arguments' => $arguments,
        ], $token);

        $res->assertOk();
        $text = $res->json('result.content.0.text');
        return json_decode($text, true) ?? [];
    }

    public function test_articles_endpoint_exposes_only_editorial_article_tools_and_blocks_other_scopes(): void
    {
        config()->set('services.mcp.articles_secret', 'articles-secret');

        $this->callArticlesMcp('tools/list')->assertStatus(401);

        $listRes = $this->callArticlesMcp('tools/list', [], 'articles-secret');
        $listRes->assertOk();
        $toolNames = collect($listRes->json('result.tools'))->pluck('name')->all();

        $this->assertEqualsCanonicalizing([
            'list_draft_articles',
            'get_draft_article_detail',
            'upload_article_cover',
            'approve_internal_article',
            'set_article_editor_pick',
        ], $toolNames);

        $blocked = $this->callArticlesTool('create_article', ['title' => 'X', 'content' => 'Y']);
        $this->assertSame('error', $blocked['status']);
        $this->assertStringContainsString('Akses ditolak', $blocked['message']);

        $blockedNews = $this->callArticlesTool('create_news', ['title' => 'X', 'content' => 'Y']);
        $this->assertSame('error', $blockedNews['status']);
    }

    public function test_baskara_editorial_workflow_cover_editor_pick_and_approve_only_internal_unpublished(): void
    {
        Storage::fake('public');
        config()->set('services.mcp.articles_secret', 'articles-secret');

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('mitra', 'web');

        $internalUser = User::factory()->create(['name' => 'Tim Avenir Research']);
        $internalUser->assignRole('admin');

        $mitraUser = User::factory()->create(['name' => 'Penulis Mitra']);
        $mitraUser->assignRole('mitra');

        $internalDraft = Article::create([
            'user_id' => $internalUser->id,
            'title' => 'Prospek Dividen Bank Besar 2027',
            'slug' => 'prospek-dividen-bank-besar-2027',
            'category' => 'Analisis Saham',
            'content' => '<p>Isi asli dari Claude yang tidak boleh berubah.</p>',
            'status' => 'draft',
            'author' => 'Tim Avenir Research',
        ]);

        $internalPublished = Article::create([
            'user_id' => $internalUser->id,
            'title' => 'Artikel Sudah Tayang',
            'slug' => 'artikel-sudah-tayang',
            'content' => '<p>Sudah tayang.</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $mitraDraft = Article::create([
            'user_id' => $mitraUser->id,
            'title' => 'Draft Mitra Eksternal',
            'slug' => 'draft-mitra-eksternal',
            'content' => '<p>Milik mitra.</p>',
            'status' => 'pending_approval',
            'author' => 'Penulis Mitra',
        ]);

        // 1. list_draft_articles hanya menampilkan draft internal yang belum tayang
        $list = $this->callArticlesTool('list_draft_articles');
        $this->assertSame('success', $list['status']);
        $this->assertSame(1, $list['total']);
        $this->assertSame($internalDraft->id, $list['articles'][0]['id']);

        // 2. get_draft_article_detail menolak artikel mitra dan artikel sudah tayang
        $mitraDetail = $this->callArticlesTool('get_draft_article_detail', ['id' => $mitraDraft->id]);
        $this->assertSame('error', $mitraDetail['status']);

        $pubDetail = $this->callArticlesTool('get_draft_article_detail', ['id' => $internalPublished->id]);
        $this->assertSame('error', $pubDetail['status']);

        $draftDetail = $this->callArticlesTool('get_draft_article_detail', ['id' => $internalDraft->id]);
        $this->assertSame('success', $draftDetail['status']);
        $this->assertStringContainsString('Isi asli dari Claude', $draftDetail['article']['content_html']);

        // 3. upload_article_cover memasang cover WebP tanpa mengubah isi asli
        $img = imagecreatetruecolor(16, 9);
        ob_start();
        imagepng($img);
        $pngBinary = ob_get_clean();
        imagedestroy($img);
        $png1x1 = 'data:image/png;base64,' . base64_encode($pngBinary);

        $diskPath = null;
        try {
            $coverRes = $this->callArticlesTool('upload_article_cover', [
                'article_id' => $internalDraft->id,
                'image_base64' => $png1x1,
            ]);
            $this->assertSame('success', $coverRes['status']);
            $this->assertStringStartsWith('/storage/articles-covers/', $coverRes['cover_image']);
            $this->assertSame($coverRes['cover_image'], $coverRes['article']['cover_image']);
            $diskPath = storage_path('app/public/' . str_replace('/storage/', '', $coverRes['cover_image']));

            // Upload cover ke artikel mitra harus ditolak
            $mitraCover = $this->callArticlesTool('upload_article_cover', [
                'article_id' => $mitraDraft->id,
                'image_base64' => $png1x1,
            ]);
            $this->assertSame('error', $mitraCover['status']);

            // 4. set_article_editor_pick mengaktifkan Pilihan Editor sebelum publish
            $pickRes = $this->callArticlesTool('set_article_editor_pick', [
                'id' => $internalDraft->id,
                'is_editor_pick' => true,
            ]);
            $this->assertSame('success', $pickRes['status']);
            $this->assertTrue($pickRes['article']['is_editor_pick']);
            $this->assertSame('Pilihan Editor', $pickRes['article']['badge']);

            // 5. approve_internal_article mempublikasikan artikel tanpa mengubah isi asli
            $approveRes = $this->callArticlesTool('approve_internal_article', [
                'id' => $internalDraft->id,
            ]);
            $this->assertSame('success', $approveRes['status']);
            $this->assertSame('published', $approveRes['article']['status']);
            $this->assertTrue($approveRes['article']['is_editor_pick']);
            $this->assertStringContainsString('/artikel/prospek-dividen-bank-besar-2027', $approveRes['article']['view_url']);

            $internalDraft->refresh();
            $this->assertSame('published', $internalDraft->status);
            $this->assertSame('Prospek Dividen Bank Besar 2027', $internalDraft->title);
            $this->assertSame('<p>Isi asli dari Claude yang tidak boleh berubah.</p>', $internalDraft->content);
            $this->assertSame('Pilihan Editor', $internalDraft->badge);

            // Setelah published, tidak bisa di-approve ulang via endpoint terbatas
            $reApprove = $this->callArticlesTool('approve_internal_article', ['id' => $internalDraft->id]);
            $this->assertSame('error', $reApprove['status']);
        } finally {
            if ($diskPath) {
                @unlink($diskPath);
            }
        }
    }

    public function test_articles_oauth_discovery_and_registration_work(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp/articles/sse')
            ->assertOk()
            ->assertJsonPath('resource', url('/api/mcp/articles/sse'));

        $this->getJson('/oauth/articles/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('issuer', url('/oauth/articles'));

        $this->postJson('/oauth/articles/register', ['client_name' => 'Baskara ChatGPT'])
            ->assertStatus(201)
            ->assertJsonPath('client_name', 'Baskara ChatGPT');
    }
}
