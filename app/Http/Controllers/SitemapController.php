<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\News;
use App\Models\Page;
use App\Models\Research;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Get the canonical base URL without trailing slash or www.
     */
    private function getBaseUrl(): string
    {
        $rawUrl = config('app.url', 'https://researchavenir.com');
        if (empty($rawUrl) || str_contains($rawUrl, 'researchavenir.com') || str_contains($rawUrl, 'localhost') || str_contains($rawUrl, '127.0.0.1')) {
            return 'https://researchavenir.com';
        }

        return preg_replace('#^https?://(www\.)?#i', 'https://', rtrim($rawUrl, '/'));
    }

    /**
     * Generate XML Sitemap Index.
     */
    public function index(): Response
    {
        $baseUrl = $this->getBaseUrl();

        $latestNews = News::where('status', 'published')->latest('updated_at')->first(['updated_at']);
        $latestArticle = Article::where('status', 'published')->latest('updated_at')->first(['updated_at']);
        $latestResearch = Research::latest('updated_at')->first(['updated_at']);

        $nowAtom = now()->toAtomString();
        $newsLastMod = $latestNews && $latestNews->updated_at ? $latestNews->updated_at->toAtomString() : $nowAtom;
        $articlesLastMod = $latestArticle && $latestArticle->updated_at ? $latestArticle->updated_at->toAtomString() : $nowAtom;
        $mainLastMod = $latestResearch && $latestResearch->updated_at ? $latestResearch->updated_at->toAtomString() : $nowAtom;

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        $xml .= "  <sitemap>\n";
        $xml .= "    <loc>{$baseUrl}/sitemap-main.xml</loc>\n";
        $xml .= "    <lastmod>{$mainLastMod}</lastmod>\n";
        $xml .= "  </sitemap>\n";
        $xml .= "  <sitemap>\n";
        $xml .= "    <loc>{$baseUrl}/sitemap-articles.xml</loc>\n";
        $xml .= "    <lastmod>{$articlesLastMod}</lastmod>\n";
        $xml .= "  </sitemap>\n";
        $xml .= "  <sitemap>\n";
        $xml .= "    <loc>{$baseUrl}/sitemap-news.xml</loc>\n";
        $xml .= "    <lastmod>{$newsLastMod}</lastmod>\n";
        $xml .= "  </sitemap>\n";
        $xml .= '</sitemapindex>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    /**
     * Generate XML Sitemap for specific section (main, articles, news).
     */
    public function section(string $type): Response
    {
        $baseUrl = $this->getBaseUrl();

        return match ($type) {
            'main' => $this->mainSitemap($baseUrl),
            'articles' => $this->articlesSitemap($baseUrl),
            'news' => $this->newsSitemap($baseUrl),
            default => abort(404),
        };
    }

    /**
     * Main sitemap: Static public pages, Katalog/Research, and CMS pages.
     */
    private function mainSitemap(string $baseUrl): Response
    {
        $staticPages = [
            ['loc' => $baseUrl . '/',                  'changefreq' => 'daily',   'priority' => '1.0'],
            ['loc' => $baseUrl . '/emiten',             'changefreq' => 'daily',   'priority' => '0.9'],
            ['loc' => $baseUrl . '/artikel',            'changefreq' => 'daily',   'priority' => '0.9'],
            ['loc' => $baseUrl . '/news',               'changefreq' => 'daily',   'priority' => '0.9'],
            ['loc' => $baseUrl . '/katalog',            'changefreq' => 'weekly',  'priority' => '0.8'],
            ['loc' => $baseUrl . '/tentang',            'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $baseUrl . '/kontak',             'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $baseUrl . '/mitra',              'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $baseUrl . '/langganan',          'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => $baseUrl . '/privacy-policy',     'changefreq' => 'monthly', 'priority' => '0.4'],
            ['loc' => $baseUrl . '/syarat-penggunaan',  'changefreq' => 'monthly', 'priority' => '0.4'],
            ['loc' => $baseUrl . '/disclaimer',         'changefreq' => 'monthly', 'priority' => '0.4'],
            ['loc' => $baseUrl . '/kode-etik-analis',   'changefreq' => 'monthly', 'priority' => '0.4'],
        ];

        $researches = Research::select(['slug', 'updated_at', 'date'])
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('date')
            ->get();

        $cmsPages = Page::select(['slug', 'updated_at'])
            ->where('is_active', true)
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('updated_at')
            ->get();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        foreach ($staticPages as $page) {
            $xml .= $this->urlEntry($page['loc'], now()->toAtomString(), $page['changefreq'], $page['priority']);
        }

        $seenResearchSlugs = [];
        foreach ($researches as $research) {
            if (empty($research->slug)) continue;
            // Reject legacy slugs ending in hex hash (e.g. -652a1b2c3d4e5) that redirect
            if (preg_match('/-[a-f0-9]{8,}$/', $research->slug)) continue;
            if (isset($seenResearchSlugs[$research->slug])) continue;
            $seenResearchSlugs[$research->slug] = true;

            $lastmod = $research->updated_at ? $research->updated_at->toAtomString() : now()->toAtomString();
            $xml .= $this->urlEntry($baseUrl . '/katalog/' . $research->slug, $lastmod, 'monthly', '0.7');
        }

        foreach ($cmsPages as $cmsPage) {
            if (empty($cmsPage->slug)) continue;
            $lastmod = $cmsPage->updated_at ? $cmsPage->updated_at->toAtomString() : now()->toAtomString();
            $xml .= $this->urlEntry($baseUrl . '/p/' . $cmsPage->slug, $lastmod, 'monthly', '0.5');
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    /**
     * Articles sitemap: All published in-depth articles (excluding redirecting duplicate slugs).
     */
    private function articlesSitemap(string $baseUrl): Response
    {
        $articles = Article::select(['slug', 'updated_at', 'published_at'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('published_at')
            ->get();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $seenArticleSlugs = [];
        foreach ($articles as $article) {
            if (empty($article->slug)) continue;
            // Skip duplicate slugs with numerical suffix (-2, -3) that return 301 redirects
            if (preg_match('/-\d+$/', $article->slug)) continue;
            if (isset($seenArticleSlugs[$article->slug])) continue;
            $seenArticleSlugs[$article->slug] = true;

            $lastmod = $article->updated_at
                ? $article->updated_at->toAtomString()
                : ($article->published_at ? $article->published_at->toAtomString() : now()->toAtomString());
            $xml .= $this->urlEntry($baseUrl . '/artikel/' . $article->slug, $lastmod, 'weekly', '0.8');
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    /**
     * News sitemap: Prioritize high-quality in-house, featured, or substantial news.
     * Excludes thin syndicated RSS snippets and duplicate redirected slugs to protect crawl budget and indexing score.
     */
    private function newsSitemap(string $baseUrl): Response
    {
        $newsItems = News::select(['slug', 'updated_at', 'published_at', 'author_id', 'is_paid', 'content'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->where(function ($query) {
                // Pre-filter: hanya berita in-house, premium, atau konten yang ada isinya
                $query->whereNotNull('author_id')
                    ->orWhere('is_paid', 1)
                    ->orWhereRaw('LENGTH(content) >= 300');
            })
            ->latest('published_at')
            ->limit(700)
            ->get()
            ->filter(function ($news) {
                if (empty($news->slug) || preg_match('/-\d+$/', $news->slug)) {
                    return false;
                }

                // Wajib lolos aturan indexing (TIDAK BOLEH thin content yang ber-noindex masuk ke sitemap)
                $rawContent = (string) ($news->content ?? '');
                $cleanText = trim(strip_tags($rawContent));
                $isThin = empty($news->author_id) && ! $news->is_paid && mb_strlen($cleanText) < 300;

                return ! $isThin;
            })
            ->values()
            ->take(500);

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $seenNewsSlugs = [];
        foreach ($newsItems as $news) {
            if (empty($news->slug)) continue;
            if (isset($seenNewsSlugs[$news->slug])) continue;
            $seenNewsSlugs[$news->slug] = true;

            $lastmod = $news->updated_at
                ? $news->updated_at->toAtomString()
                : ($news->published_at ? $news->published_at->toAtomString() : now()->toAtomString());
            $xml .= $this->urlEntry($baseUrl . '/news/' . $news->slug, $lastmod, 'daily', '0.8');
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=1800, s-maxage=1800',
        ]);
    }

    private function urlEntry(string $loc, string $lastmod, string $changefreq, string $priority): string
    {
        return "  <url>\n" .
               "    <loc>" . htmlspecialchars($loc, ENT_XML1, 'UTF-8') . "</loc>\n" .
               "    <lastmod>{$lastmod}</lastmod>\n" .
               "    <changefreq>{$changefreq}</changefreq>\n" .
               "    <priority>{$priority}</priority>\n" .
               "  </url>\n";
    }
}
