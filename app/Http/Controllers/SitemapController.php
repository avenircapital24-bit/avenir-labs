<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\News;
use App\Models\Page;
use App\Models\Research;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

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
        $xml .= "  <sitemap>\n";
        $xml .= "    <loc>{$baseUrl}/sitemap-news-archive.xml</loc>\n";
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
            'news-archive' => $this->newsArchiveSitemap($baseUrl),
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

        foreach (ProductPageController::SLUGS as $slug) {
            $staticPages[] = ['loc' => $baseUrl . '/produk/' . $slug, 'changefreq' => 'monthly', 'priority' => '0.7'];
        }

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
     * News sitemap: Google News-compliant XML sitemap.
     * Hanya berita redaksi (author_id terisi) yang terbit dalam 48 jam terakhir.
     * Berita redaksi lebih lama tetap tersedia di /sitemap-news-archive.xml tanpa tag <news:news>.
     */
    private function newsSitemap(string $baseUrl): Response
    {
        $cutoff = now()->subHours(48);

        $newsItems = News::select(['id', 'title', 'slug', 'updated_at', 'published_at', 'author_id', 'is_paid', 'content'])
            ->where('status', 'published')
            ->whereNotNull('author_id')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->where('published_at', '>=', $cutoff)
            ->latest('published_at')
            ->limit(500)
            ->get();

        $newsItems = $this->excludeRedirectingNewsSlugs($newsItems);

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . PHP_EOL;
        $xml .= '        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . PHP_EOL;

        $seenNewsSlugs = [];
        foreach ($newsItems as $news) {
            if (empty($news->slug)) continue;
            if (isset($seenNewsSlugs[$news->slug])) continue;
            $seenNewsSlugs[$news->slug] = true;

            $lastmod = $news->updated_at
                ? $news->updated_at->toAtomString()
                : ($news->published_at ? $news->published_at->toAtomString() : now()->toAtomString());
            $pubDate = $news->published_at ? $news->published_at->toAtomString() : $lastmod;
            $title = htmlspecialchars($news->title ?? 'Berita Pasar Modal Avenir', ENT_XML1, 'UTF-8');
            $loc = htmlspecialchars($baseUrl . '/news/' . $news->slug, ENT_XML1, 'UTF-8');

            $xml .= "  <url>\n";
            $xml .= "    <loc>{$loc}</loc>\n";
            $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
            $xml .= "    <changefreq>daily</changefreq>\n";
            $xml .= "    <priority>0.8</priority>\n";
            $xml .= "    <news:news>\n";
            $xml .= "      <news:publication>\n";
            $xml .= "        <news:name>Avenir Research</news:name>\n";
            $xml .= "        <news:language>id</news:language>\n";
            $xml .= "      </news:publication>\n";
            $xml .= "      <news:publication_date>{$pubDate}</news:publication_date>\n";
            $xml .= "      <news:title>{$title}</news:title>\n";
            $xml .= "    </news:news>\n";
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=1800, s-maxage=1800',
        ]);
    }

    /**
     * Standard XML sitemap for editorial news older than 48 hours (without <news:news> tag).
     */
    private function newsArchiveSitemap(string $baseUrl): Response
    {
        $cutoff = now()->subHours(48);

        $archiveItems = News::select(['slug', 'title', 'updated_at', 'published_at'])
            ->where('status', 'published')
            ->whereNotNull('author_id')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->where('published_at', '<', $cutoff)
            ->latest('published_at')
            ->limit(2000)
            ->get();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $seenSlugs = [];
        foreach ($this->excludeRedirectingNewsSlugs($archiveItems) as $news) {
            if (empty($news->slug)) continue;
            if (isset($seenSlugs[$news->slug])) continue;
            $seenSlugs[$news->slug] = true;

            $lastmod = $news->updated_at
                ? $news->updated_at->toAtomString()
                : ($news->published_at ? $news->published_at->toAtomString() : now()->toAtomString());
            $xml .= $this->urlEntry($baseUrl . '/news/' . $news->slug, $lastmod, 'monthly', '0.6');
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    /**
     * Exclude only existing numeric-suffix URLs that newsDetail redirects to a
     * published base slug with the same trimmed title. Look up candidate bases
     * in bounded batches, including bases outside this sitemap's date window.
     */
    private function excludeRedirectingNewsSlugs(\Illuminate\Support\Collection $items): \Illuminate\Support\Collection
    {
        $baseSlugs = $items->map(function ($news) {
            return preg_match('/^(.*)-(\d+)$/', (string) $news->slug, $matches)
                ? $matches[1]
                : null;
        })->filter(fn ($slug) => $slug !== null)->unique()->values();

        $baseNews = collect();
        foreach ($baseSlugs->chunk(500) as $chunk) {
            $baseNews = $baseNews->merge(News::query()
                ->where('status', 'published')
                ->whereIn('slug', $chunk->all())
                ->get(['slug', 'title']));
        }
        $baseNews = $baseNews->keyBy('slug');

        return $items->filter(function ($news) use ($baseNews) {
            if (empty($news->slug)) return false;
            if (!preg_match('/^(.*)-(\d+)$/', $news->slug, $matches)) return true;

            $base = $baseNews->get($matches[1]);

            return !$base || trim((string) $news->title) !== trim((string) $base->title);
        })->values();
    }

    /**
     * Generate RSS 2.0 Feed for Google Publisher Center and RSS aggregators.
     */
    public function newsFeed(): Response
    {
        $baseUrl = $this->getBaseUrl();

        $newsItems = News::with('author:id,name')
            ->select(['id', 'title', 'slug', 'category', 'excerpt', 'content', 'cover_image', 'author_id', 'published_at', 'updated_at', 'is_paid'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->where(function ($query) {
                $query->whereNotNull('author_id')
                    ->orWhere('is_paid', 1)
                    ->orWhereRaw('LENGTH(content) >= 300');
            })
            ->latest('published_at')
            ->limit(100)
            ->get();

        $newsItems = $this->excludeRedirectingNewsSlugs($newsItems)
            ->filter(function ($news) {
                // Preserve the existing paid numeric-slug exclusion: the feed
                // still emits content, so this discovery fix must not expand it.
                if ($news->is_paid && preg_match('/-\d+$/', $news->slug)) {
                    return false;
                }
                $rawContent = (string) ($news->content ?? '');
                $cleanText = trim(strip_tags($rawContent));
                $isThin = empty($news->author_id) && ! $news->is_paid && mb_strlen($cleanText) < 300;
                return ! $isThin;
            })
            ->values()
            ->take(60);

        $latestItem = $newsItems->first();
        $buildDate = $latestItem && $latestItem->published_at
            ? $latestItem->published_at->toRssString()
            : now()->toRssString();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<rss version="2.0"' . PHP_EOL;
        $xml .= '     xmlns:content="http://purl.org/rss/1.0/modules/content/"' . PHP_EOL;
        $xml .= '     xmlns:dc="http://purl.org/dc/elements/1.1/"' . PHP_EOL;
        $xml .= '     xmlns:media="http://search.yahoo.com/mrss/"' . PHP_EOL;
        $xml .= '     xmlns:atom="http://www.w3.org/2005/Atom">' . PHP_EOL;
        $xml .= "  <channel>\n";
        $xml .= "    <title>Avenir News - Riset &amp; Pasar Modal</title>\n";
        $xml .= "    <link>{$baseUrl}/news</link>\n";
        $xml .= "    <description>Portal Berita, Analisis Fundamental, dan Riset Pasar Modal Indonesia dari Avenir.</description>\n";
        $xml .= "    <language>id</language>\n";
        $xml .= "    <lastBuildDate>{$buildDate}</lastBuildDate>\n";
        $xml .= "    <atom:link href=\"{$baseUrl}/feed/news\" rel=\"self\" type=\"application/rss+xml\" />\n";

        foreach ($newsItems as $news) {
            $link = $baseUrl . '/news/' . $news->slug;
            $title = htmlspecialchars($news->title ?? 'Berita Pasar Modal Avenir', ENT_XML1, 'UTF-8');
            $pubDate = ($news->published_at ?? $news->created_at ?? now())->toRssString();
            $authorName = htmlspecialchars($news->author?->name ?? 'Avenir Editorial Team', ENT_XML1, 'UTF-8');
            $category = htmlspecialchars($news->category ?? 'Pasar Modal', ENT_XML1, 'UTF-8');

            $excerptText = strip_tags($news->excerpt ?? Str::limit(strip_tags($news->content ?? ''), 280));
            $excerpt = htmlspecialchars($excerptText, ENT_XML1, 'UTF-8');
            $cleanContent = $news->content ?? $news->excerpt ?? '';
            // Strip harmful scripts but keep text paragraphs
            $cleanContent = strip_tags($cleanContent, '<p><br><strong><em><b><i><a><ul><ol><li><blockquote>');

            $xml .= "    <item>\n";
            $xml .= "      <title>{$title}</title>\n";
            $xml .= "      <link>{$link}</link>\n";
            $xml .= "      <guid isPermaLink=\"true\">{$link}</guid>\n";
            $xml .= "      <pubDate>{$pubDate}</pubDate>\n";
            $xml .= "      <dc:creator>{$authorName}</dc:creator>\n";
            $xml .= "      <category>{$category}</category>\n";
            $xml .= "      <description>{$excerpt}</description>\n";
            $xml .= "      <content:encoded><![CDATA[{$cleanContent}]]></content:encoded>\n";

            if (! empty($news->cover_image)) {
                $imgUrl = str_starts_with($news->cover_image, 'http')
                    ? $news->cover_image
                    : $baseUrl . '/' . ltrim($news->cover_image, '/');
                $imgUrlEscaped = htmlspecialchars($imgUrl, ENT_XML1, 'UTF-8');
                $xml .= "      <enclosure url=\"{$imgUrlEscaped}\" length=\"0\" type=\"image/jpeg\" />\n";
                $xml .= "      <media:content url=\"{$imgUrlEscaped}\" medium=\"image\" />\n";
            }

            $xml .= "    </item>\n";
        }

        $xml .= "  </channel>\n";
        $xml .= '</rss>';

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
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
