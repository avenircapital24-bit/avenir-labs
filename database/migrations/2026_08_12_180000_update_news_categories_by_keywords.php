<?php

use Illuminate\Database\Migrations\Migration;
use App\Models\News;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        News::whereNull('author_id') // only external RSS news
            ->where(function ($q) {
                $q->where('category', 'Ekonomi/Bisnis')
                  ->orWhereNull('category');
            })
            ->chunkById(100, function ($newsItems) {
                foreach ($newsItems as $news) {
                    $category = $this->determineCategory($news->title, $news->content);
                    if ($category !== $news->category) {
                        $news->update(['category' => $category]);
                    }
                }
            });
    }

    /**
     * Determine category based on title and content keywords.
     */
    private function determineCategory(string $title, ?string $content): string
    {
        $text = strtolower($title . ' ' . ($content ?? ''));

        if (str_contains($text, 'backdoor listing')) {
            return 'Backdoor Listing';
        }
        
        if (str_contains($text, 'buyback') || str_contains($text, 'pembelian kembali saham') || str_contains($text, 'pembelian kembali')) {
            return 'Buyback';
        }

        if (str_contains($text, 'tender offer') || str_contains($text, 'penawaran tender') || str_contains($text, 'tender sukarela') || str_contains($text, 'tender wajib')) {
            return 'Tender';
        }

        if (str_contains($text, 'merger') || str_contains($text, 'akuisisi') || str_contains($text, 'penggabungan usaha') || str_contains($text, 'peleburan usaha') || str_contains($text, 'pencaplokan') || str_contains($text, 'm&a') || str_contains($text, 'mengakuisisi')) {
            return 'Merger';
        }

        if (str_contains($text, 'right issue') || str_contains($text, 'rights issue') || str_contains($text, 'hmetd') || str_contains($text, 'hak memesan efek terlebih dahulu') || str_contains($text, 'penambahan modal dengan hak')) {
            return 'Right Issue';
        }

        if (str_contains($text, 'private placement') || str_contains($text, 'pmthmetd') || str_contains($text, 'tanpa hak memesan efek') || str_contains($text, 'penambahan modal tanpa hak')) {
            return 'Private Placement';
        }

        return 'Ekonomi/Bisnis';
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No down migration is necessary for data categorization
    }
};
