<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Research;
use App\Models\Article;
use App\Models\News;
use App\Helpers\OgImageHelper;

class WarmOgCacheCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'og:warm-cache';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Pre-generate optimized 1200x630 OpenGraph JPEGs for all research catalog, articles, and news items';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting OpenGraph image cache pre-generation...');

        $count = 0;

        // 1. Research Catalog
        $researches = Research::all();
        $this->info("Processing {$researches->count()} Research items...");
        foreach ($researches as $research) {
            $rawImage = $research->og_image ?? $research->cover_image ?? $research->image ?? null;
            OgImageHelper::getOptimizedOgUrl($rawImage);
            $count++;
        }

        // 2. Articles
        $articles = Article::where('status', 'published')->get();
        $this->info("Processing {$articles->count()} Article items...");
        foreach ($articles as $article) {
            $rawImage = $article->og_image ?? $article->cover_image ?? null;
            OgImageHelper::getOptimizedOgUrl($rawImage);
            $count++;
        }

        // 3. News
        $newsItems = News::all();
        $this->info("Processing {$newsItems->count()} News items...");
        foreach ($newsItems as $news) {
            $rawImage = $news->og_image ?? $news->cover_image ?? null;
            OgImageHelper::getOptimizedOgUrl($rawImage);
            $count++;
        }

        // 4. Default Banner
        OgImageHelper::getOptimizedOgUrl('images/hero_laptop.webp');

        $this->info("Done! Pre-generated OpenGraph cache for {$count} items.");

        return Command::SUCCESS;
    }
}
