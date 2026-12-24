<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleBookmark;
use App\Models\News;
use App\Models\NewsBookmark;
use App\Models\Research;
use App\Models\ResearchBookmark;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BookmarkController extends Controller
{
    /**
     * Tampilkan halaman utama Koleksi Tersimpan (Bookmarks Hub).
     */
    public function index(Request $request): Response
    {
        $userId = auth()->id();

        // 1. Riset Saham Tersimpan
        $bookmarks = ResearchBookmark::where('user_id', $userId)
            ->with([
                'research' => function ($query) {
                    $query->tayang()->with(['author', 'emiten'])
                        ->withCount(['likes', 'polyComments', 'comments', 'shares']);
                }
            ])
            ->orderBy('created_at', 'desc')
            ->get();

        $authorIds = $bookmarks->pluck('research.author_id')->filter()->unique();
        $authorPositions = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->whereIn('user_id', $authorIds)
            ->pluck('position', 'user_id');

        $savedResearches = $bookmarks->filter(fn($b) => $b->research !== null)->map(function ($b) use ($authorPositions) {
            $r = $b->research;
            $r->company_name = $r->emiten ? $r->emiten->company_name : null;
            $r->comments_count = ($r->poly_comments_count ?? 0) + ($r->comments_count ?? 0);

            $authorProfilePos = $r->author_id ? ($authorPositions[$r->author_id] ?? null) : null;
            $r->author_role = $authorProfilePos ?: ($r->author_role ?: ($r->author && $r->author->hasRole('mitra') ? 'Research Partner' : 'Senior Equity Analyst'));
            $r->bookmarked_at = $b->created_at ? $b->created_at->toISOString() : null;
            $r->is_bookmarked = true;
            $r->author?->asPublicAuthor();

            return $r;
        })->values();

        // 2. Artikel Analisis Tersimpan
        $articleBookmarks = ArticleBookmark::where('user_id', $userId)
            ->with(['article.author'])
            ->orderBy('created_at', 'desc')
            ->get();

        $savedArticles = $articleBookmarks->filter(fn($b) => $b->article !== null)->map(function ($b) {
            $a = $b->article;
            return [
                'id' => $a->id,
                'title' => $a->title,
                'slug' => $a->slug,
                'category' => $a->category,
                'excerpt' => $a->excerpt,
                'cover_image' => $a->cover_image,
                'author' => $a->author,
                'published_at' => $a->published_at ? $a->published_at->format('d M Y') : null,
                'bookmarked_at' => $b->created_at ? $b->created_at->toISOString() : null,
                'is_bookmarked' => true,
            ];
        })->values();

        // 3. Berita Pilihan Tersimpan
        $newsBookmarks = NewsBookmark::where('user_id', $userId)
            ->with(['news.author'])
            ->orderBy('created_at', 'desc')
            ->get();

        $savedNews = $newsBookmarks->filter(fn($b) => $b->news !== null)->map(function ($b) {
            $n = $b->news;
            return [
                'id' => $n->id,
                'title' => $n->title,
                'slug' => $n->slug,
                'category' => $n->category,
                'sentiment' => $n->sentiment,
                'source' => $n->source,
                'excerpt' => $n->excerpt,
                'cover_image' => $n->cover_image,
                'published_at' => $n->published_at ? $n->published_at->format('d M Y') : null,
                'bookmarked_at' => $b->created_at ? $b->created_at->toISOString() : null,
                'is_bookmarked' => true,
            ];
        })->values();

        $unlockedTickers = \Illuminate\Support\Facades\DB::table('unlocked_research')
            ->where('user_id', $userId)
            ->pluck('ticker')
            ->toArray();

        return Inertia::render('V2/Bookmarks/Index', [
            'researches' => $savedResearches,
            'articles' => $savedArticles,
            'news' => $savedNews,
            'unlockedTickers' => $unlockedTickers,
        ])->withViewData([
            'meta' => [
                'title' => 'Koleksi Tersimpan | Avenir Research',
                'description' => 'Daftar riset saham, artikel analisis, dan berita yang Anda simpan di Avenir.',
            ]
        ]);
    }

    /**
     * Toggle bookmark status untuk research yang diberikan.
     */
    public function toggle(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $research = Research::tayang()->findOrFail($id);
        $userId = auth()->id();

        $existing = ResearchBookmark::where('research_id', $research->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $isBookmarked = false;
        } else {
            ResearchBookmark::create([
                'research_id' => $research->id,
                'user_id'     => $userId,
            ]);
            $isBookmarked = true;
        }

        $bookmarkCount = ResearchBookmark::where('research_id', $research->id)->count();

        return response()->json([
            'is_bookmarked'  => $isBookmarked,
            'bookmark_count' => $bookmarkCount,
        ]);
    }

    /**
     * Toggle bookmark status untuk artikel.
     */
    public function toggleArticle(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $article = Article::findOrFail($id);
        $userId = auth()->id();

        $existing = ArticleBookmark::where('article_id', $article->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $isBookmarked = false;
        } else {
            ArticleBookmark::create([
                'article_id' => $article->id,
                'user_id'    => $userId,
            ]);
            $isBookmarked = true;
        }

        $bookmarkCount = ArticleBookmark::where('article_id', $article->id)->count();

        return response()->json([
            'is_bookmarked'  => $isBookmarked,
            'bookmark_count' => $bookmarkCount,
        ]);
    }

    /**
     * Toggle bookmark status untuk news.
     */
    public function toggleNews(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $news = News::findOrFail($id);
        $userId = auth()->id();

        $existing = NewsBookmark::where('news_id', $news->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $isBookmarked = false;
        } else {
            NewsBookmark::create([
                'news_id' => $news->id,
                'user_id' => $userId,
            ]);
            $isBookmarked = true;
        }

        $bookmarkCount = NewsBookmark::where('news_id', $news->id)->count();

        return response()->json([
            'is_bookmarked'  => $isBookmarked,
            'bookmark_count' => $bookmarkCount,
        ]);
    }
}
