<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\News;
use App\Models\Page;
use App\Models\Research;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SitemapController extends Controller
{
    /** Google News hanya membaca berita 2 hari terakhir. Sisanya masuk sitemap-news-archive.xml. */
    private const LATEST_NEWS_HOURS = 48;
    private const LATEST_NEWS_LIMIT = 500;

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
        $latestResearch = Research::where('status', 'published')->latest('updated_at')->first(['updated_at']);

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
     * Generate XML Sitemap for specific section (main, articles, news, news-archive).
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

        $researches = Research::select(['slug', 'canonical_url', 'updated_at', 'date'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('date')
            ->get();

        // Sama dengan aturan 301 di HomeController::katalogDetail: slug berakhiran kode 13 digit
        // hanya dialihkan kalau versi tanpa kodenya benar-benar ada.
        $cleanSlugs = $researches->pluck('slug')
            ->filter(fn ($slug) => preg_match('/-[a-f0-9]{13}$/', $slug))
            ->map(fn ($slug) => preg_replace('/-[a-f0-9]{13}$/', '', $slug));
        $existingCleanSlugs = Research::whereIn('slug', $cleanSlugs->unique()->values())->pluck('slug')->flip();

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
            if (preg_match('/^(.*)-[a-f0-9]{13}$/', $research->slug, $m) && $existingCleanSlugs->has($m[1])) continue;
            if ($this->hasForeignCanonical($research, '/katalog/' . $research->slug)) continue;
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
        $articles = Article::select(['id', 'title', 'slug', 'canonical_url', 'updated_at', 'published_at'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('published_at')
            ->get();

        $articles = $this->withoutRedirectingDuplicates($articles, Article::class);
        $emptyIds = $this->emptyArticleIds();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        $seenArticleSlugs = [];
        foreach ($articles as $article) {
            if (empty($article->slug)) continue;
            if (isset($emptyIds[$article->id])) continue;
            if ($this->hasForeignCanonical($article, '/artikel/' . $article->slug)) continue;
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
     * Eligible news from the last 48 hours only (see eligibleNews()); the rest is in sitemap-news-archive.xml.
     */
    private function newsSitemap(string $baseUrl): Response
    {
        $newsItems = $this->latestNews($this->eligibleNews());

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
            ->get()
            ->filter(fn ($news) => ! $this->isThinSyndicatedNews($news))
            ->values();
        $newsItems = $this->withoutRedirectingDuplicates($newsItems, News::class)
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

    /**
     * Arsip berita: berita layak yang sudah tidak termuat di sitemap-news.xml.
     */
    private function newsArchiveSitemap(string $baseUrl): Response
    {
        $eligible = $this->eligibleNews();
        $latestIds = $this->latestNews($eligible)->pluck('id')->flip();

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        foreach ($eligible->reject(fn ($news) => $latestIds->has($news->id)) as $news) {
            $lastmod = ($news->updated_at ?? $news->published_at ?? now())->toAtomString();
            $xml .= $this->urlEntry($baseUrl . '/news/' . $news->slug, $lastmod, 'monthly', '0.5');
        }

        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    /**
     * Semua berita yang layak masuk sitemap, terbaru dulu: tulisan tim Avenir, berita premium,
     * dan berita lain yang isinya minimal 300 karakter. Cuplikan RSS pendek tidak ikut.
     */
    private function eligibleNews(): Collection
    {
        $columns = ['id', 'title', 'slug', 'canonical_url', 'updated_at', 'published_at', 'author_id', 'is_paid'];
        $published = fn () => News::where('status', 'published')->whereNotNull('slug')->where('slug', '!=', '');

        $ownNews = $published()->select($columns)
            ->where(fn ($query) => $query->whereNotNull('author_id')->orWhere('is_paid', 1))
            ->get();

        // Isi berita cuma dibaca untuk kelompok ini, karena kelayakannya bergantung pada panjang teks.
        $longNews = $published()->select([...$columns, 'content'])
            ->whereNull('author_id')
            ->where(fn ($query) => $query->where('is_paid', 0)->orWhereNull('is_paid'))
            ->whereRaw('LENGTH(content) >= 300')
            ->get()
            ->filter(fn ($news) => ! $this->isThinSyndicatedNews($news));

        return $this->withoutRedirectingDuplicates($ownNews->concat($longNews), News::class)
            ->reject(fn ($news) => $this->hasForeignCanonical($news, '/news/' . $news->slug))
            ->unique('slug')
            ->sortByDesc(fn ($news) => [$news->published_at?->timestamp ?? 0, $news->id])
            ->values();
    }

    private function latestNews(Collection $eligible): Collection
    {
        $cutoff = now()->subHours(self::LATEST_NEWS_HOURS);

        return $eligible->filter(fn ($news) => $news->published_at && $news->published_at->gte($cutoff))
            ->take(self::LATEST_NEWS_LIMIT)
            ->values();
    }

    private function isThinSyndicatedNews(News $news): bool
    {
        return empty($news->author_id)
            && ! $news->is_paid
            && mb_strlen(trim(strip_tags((string) $news->content))) < 300;
    }

    /**
     * Buang slug kembar (judul-2, judul-3) yang dijawab 301 oleh HomeController::artikelDetail dan newsDetail,
     * yaitu yang slug dasarnya terbit dengan judul yang sama. Angka di akhir judul, seperti
     * "target-ihsg-2027", bukan tanda kembar dan harus tetap masuk.
     *
     * @param  class-string<Model>  $model
     */
    private function withoutRedirectingDuplicates(Collection $items, string $model): Collection
    {
        $baseSlugOf = fn ($slug) => preg_match('/^(.*)-\d+$/', (string) $slug, $m) ? $m[1] : null;

        $titlesByBaseSlug = $items->map(fn ($item) => $baseSlugOf($item->slug))->filter()->unique()
            ->chunk(500)
            ->flatMap(fn ($slugs) => $model::where('status', 'published')
                ->whereIn('slug', $slugs->values())
                ->get(['slug', 'title'])
                ->mapWithKeys(fn ($base) => ['s:' . $base->slug => trim((string) $base->title)])
                ->all());

        return $items->reject(function ($item) use ($baseSlugOf, $titlesByBaseSlug) {
            $base = $baseSlugOf($item->slug);

            return $base !== null && $titlesByBaseSlug->get('s:' . $base) === trim((string) $item->title);
        })->values();
    }

    /**
     * Canonical yang diisi manual ke halaman lain berarti halaman ini bukan versi utamanya.
     */
    private function hasForeignCanonical(Model $item, string $ownPath): bool
    {
        if (empty($item->canonical_url)) {
            return false;
        }

        $canonical = $item->resolved_canonical_url;
        $host = parse_url($canonical, PHP_URL_HOST);
        $path = rtrim((string) parse_url($canonical, PHP_URL_PATH), '/');

        return ($host !== null && $host !== 'researchavenir.com') || $path !== $ownPath;
    }

    /**
     * ID artikel terbit yang isinya kosong (cuma tag HTML tanpa teks atau gambar).
     */
    private function emptyArticleIds(): array
    {
        return Article::where('status', 'published')
            ->where(fn ($query) => $query->whereNull('content')->orWhereRaw('LENGTH(content) < 500'))
            ->get(['id', 'content'])
            ->filter(fn ($article) => preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags((string) $article->content, '<img><iframe><table>'))) === '')
            ->pluck('id')
            ->flip()
            ->all();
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
