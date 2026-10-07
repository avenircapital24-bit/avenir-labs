<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\News;
use App\Models\Page;
use App\Models\Research;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Generate XML Sitemap for SEO and Google Search Console / AdSense compliance.
     */
    public function index(): Response
    {
        // Selalu gunakan domain kanonis https://researchavenir.com (tanpa www)
        // untuk mencegah Google Search Console menandai "Halaman dengan pengalihan"
        $rawUrl = config('app.url', 'https://researchavenir.com');
        if (empty($rawUrl) || str_contains($rawUrl, 'researchavenir.com') || str_contains($rawUrl, 'localhost') || str_contains($rawUrl, '127.0.0.1')) {
            $baseUrl = 'https://researchavenir.com';
        } else {
            $baseUrl = preg_replace('#^https?://(www\.)?#i', 'https://', rtrim($rawUrl, '/'));
        }

        // Static public pages
        $staticPages = [
            ['loc' => $baseUrl . '/',                 'changefreq' => 'daily',   'priority' => '1.0'],
            ['loc' => $baseUrl . '/artikel',           'changefreq' => 'daily',   'priority' => '0.9'],
            ['loc' => $baseUrl . '/news',              'changefreq' => 'daily',   'priority' => '0.8'],
            ['loc' => $baseUrl . '/katalog',           'changefreq' => 'weekly',  'priority' => '0.8'],
            ['loc' => $baseUrl . '/tentang',           'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $baseUrl . '/mitra',             'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => $baseUrl . '/langganan',         'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => $baseUrl . '/privacy-policy',    'changefreq' => 'monthly', 'priority' => '0.4'],
            ['loc' => $baseUrl . '/syarat-penggunaan', 'changefreq' => 'monthly', 'priority' => '0.4'],
        ];

        // Published articles
        $articles = Article::select(['slug', 'updated_at', 'published_at'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('published_at')
            ->get();

        // Published researches (katalog)
        $researches = Research::select(['slug', 'updated_at', 'date'])
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('date')
            ->get();

        // Published news
        $newsItems = News::select(['slug', 'updated_at', 'published_at'])
            ->where('status', 'published')
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('published_at')
            ->get();

        // Active CMS pages (/p/{slug})
        $cmsPages = Page::select(['slug', 'updated_at'])
            ->where('is_active', true)
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->latest('updated_at')
            ->get();

        $xml = $this->buildXml($baseUrl, $staticPages, $articles, $researches, $newsItems, $cmsPages);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600, s-maxage=3600',
        ]);
    }

    private function buildXml(string $baseUrl, array $staticPages, $articles, $researches, $newsItems, $cmsPages): string
    {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;

        // Static pages
        foreach ($staticPages as $page) {
            $xml .= $this->urlEntry(
                $page['loc'],
                now()->toAtomString(),
                $page['changefreq'],
                $page['priority']
            );
        }

        // Articles
        foreach ($articles as $article) {
            if (empty($article->slug)) continue;
            $lastmod = $article->updated_at
                ? $article->updated_at->toAtomString()
                : ($article->published_at ? $article->published_at->toAtomString() : now()->toAtomString());
            $xml .= $this->urlEntry(
                $baseUrl . '/artikel/' . $article->slug,
                $lastmod,
                'weekly',
                '0.8'
            );
        }

        // Katalog / Researches
        foreach ($researches as $research) {
            if (empty($research->slug)) continue;
            $lastmod = $research->updated_at
                ? $research->updated_at->toAtomString()
                : now()->toAtomString();
            $xml .= $this->urlEntry(
                $baseUrl . '/katalog/' . $research->slug,
                $lastmod,
                'monthly',
                '0.7'
            );
        }

        // News
        foreach ($newsItems as $news) {
            if (empty($news->slug)) continue;
            $lastmod = $news->updated_at
                ? $news->updated_at->toAtomString()
                : ($news->published_at ? $news->published_at->toAtomString() : now()->toAtomString());
            $xml .= $this->urlEntry(
                $baseUrl . '/news/' . $news->slug,
                $lastmod,
                'daily',
                '0.8'
            );
        }

        // Custom CMS Pages
        foreach ($cmsPages as $cmsPage) {
            if (empty($cmsPage->slug)) continue;
            $lastmod = $cmsPage->updated_at
                ? $cmsPage->updated_at->toAtomString()
                : now()->toAtomString();
            $xml .= $this->urlEntry(
                $baseUrl . '/p/' . $cmsPage->slug,
                $lastmod,
                'monthly',
                '0.5'
            );
        }

        $xml .= '</urlset>';

        return $xml;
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

