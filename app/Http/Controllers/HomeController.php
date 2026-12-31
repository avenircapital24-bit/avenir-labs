<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Research;
use App\Models\Article;
use App\Models\News;
use App\Models\Ticker;

class HomeController extends Controller
{
    /**
     * Render landing page.
     */
    public function index()
    {
        // 1. Fetch Research as Research Desk
        $dbResearches = \App\Models\Research::with('emiten')
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->take(12)
            ->get();

        $risetUnggulan = [];
        foreach ($dbResearches as $r) {
            $rating = strtoupper(trim((string) ($r->recommendation ?? '')));

            $risetUnggulan[] = [
                'ticker' => $r->ticker,
                'name' => $r->emiten ? $r->emiten->company_name : $r->title,
                'headline' => $r->title,
                'sector' => $r->sector ?? 'Financials',
                'targetPrice' => self::formatTargetPriceDisplay($r->target_price),
                'upside' => $this->formatUpsideDisplay($r->upside),
                'rating' => $rating,
                'date' => $r->date ? \Carbon\Carbon::parse($r->date)->format('d M Y') : ($r->created_at ? $r->created_at->format('d M Y') : now()->format('d M Y')),
                'slug' => $r->slug,
                'image' => $r->image,
                'report_type' => $r->report_type,
                'has_pdf' => (bool) $r->pdf_path,
            ];
        }

        // 2. Fetch Latest Articles as Insight Terbaru
        $dbArticles = \App\Models\Article::select(['id', 'title', 'slug', 'excerpt', 'cover_image', 'published_at', 'created_at'])
            ->where('category', '!=', 'news')
            ->where('status', 'published')
            ->latest()
            ->take(5)
            ->get();
        $insightTerbaru = [];
        $gradients = [
            'from-blue-950/60 to-emerald-950/60',
            'from-cyan-950/60 to-blue-950/60',
            'from-teal-950/60 to-emerald-950/60'
        ];
        foreach ($dbArticles as $index => $art) {
            $insightTerbaru[] = [
                'title' => $art->title,
                'slug' => $art->slug,
                'excerpt' => $art->excerpt,
                'date' => $art->published_at ? $art->published_at->format('d M Y') : $art->created_at->format('d M Y'),
                'gradient' => $gradients[$index % count($gradients)],
                'image' => $art->cover_image,
            ];
        }

        // 3. Fetch Latest Headlines (hanya berita in-house redaksi Avenir, urut published_at terbaru)
        $dbNews = \App\Models\News::select(['id', 'title', 'slug', 'published_at', 'created_at', 'cover_image'])
            ->where('status', 'published')
            ->whereNotNull('author_id')
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        // If news is empty, fallback to recent posts of any category
        if ($dbNews->isEmpty()) {
            $dbNews = \App\Models\Article::select(['id', 'title', 'slug', 'published_at', 'created_at', 'cover_image'])
                ->where('status', 'published')
                ->latest()
                ->take(5)
                ->get();
        }

        $newsIds = $dbNews->pluck('id');
        $tickerMap = \Illuminate\Support\Facades\DB::table('article_ticker')
            ->join('tickers', 'article_ticker.ticker_id', '=', 'tickers.id')
            ->whereIn('article_ticker.article_id', $newsIds)
            ->pluck('tickers.symbol', 'article_ticker.article_id');

        $headlinesPasar = [];
        foreach ($dbNews as $news) {
            $tickerTag = 'AVENIR';
            if (preg_match('/^[A-Z]{4}/', $news->title, $match)) {
                $tickerTag = $match[0];
            } elseif (isset($tickerMap[$news->id])) {
                $tickerTag = $tickerMap[$news->id];
            }

            $headlinesPasar[] = [
                'ticker' => $tickerTag,
                'text' => $news->title,
                'slug' => $news->slug,
                'time' => $news->published_at ? $news->published_at->format('H:i') : $news->created_at->format('H:i'),
                'cover_image' => $news->cover_image
            ];
        }

        $user = auth()->user();
        $isEligibleForTrial = $user ? $user->isEligibleForTrial() : false;

        return Inertia::render('V2/Home', [
            'risetUnggulan' => $risetUnggulan,
            'insightTerbaru' => $insightTerbaru,
            'headlinesPasar' => $headlinesPasar,
            'isEligibleForTrial' => $isEligibleForTrial
        ])->withViewData([
                    'meta' => [
                        'title' => 'AvenirLabs | Terminal Saham & Riset Ekuitas Indonesia',
                        'description' => 'AvenirLabs: Avenir Terminal, Technical Labs, Dashboard Makro, Ownership Intelligence, dan Research Desk untuk analisis saham dan riset ekuitas Indonesia.',
                        'image' => '/images/og-avenirlabs.png',
                        'type' => 'website',
                        'json_ld' => [
                            '@context' => 'https://schema.org',
                            '@type' => 'WebSite',
                            'name' => 'AvenirLabs',
                            'alternateName' => 'Avenir Research',
                            'url' => 'https://researchavenir.com/',
                        ],
                    ]
                ]);
    }

    /**
     * Render research catalog.
     */
    public static function formatTargetPriceDisplay(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '-' || strcasecmp($val, 'n/a') === 0) {
            return 'Tidak ada target';
        }

        if (preg_match('/^(US\$|\$|USD)\s*(.+)$/i', $val, $m)) {
            $num = self::parseFormattedNumber($m[2]);
            if ($num === null || $num <= 0) {
                return 'Tidak ada target';
            }
            $hasDecimal = fmod($num, 1.0) !== 0.0;
            return 'US$' . number_format($num, $hasDecimal ? 2 : 0, ',', '.');
        }

        if (preg_match('/^(S\$|SGD|EUR|RM)\s*(.+)$/i', $val, $m)) {
            $num = self::parseFormattedNumber($m[2]);
            if ($num === null || $num <= 0) {
                return 'Tidak ada target';
            }
            $hasDecimal = fmod($num, 1.0) !== 0.0;
            return strtoupper($m[1]) . ' ' . number_format($num, $hasDecimal ? 2 : 0, ',', '.');
        }

        $stripped = preg_replace('/^Rp\.?\s*/i', '', $val);
        $num = self::parseFormattedNumber($stripped);
        if ($num === null || $num <= 0) {
            return 'Tidak ada target';
        }
        $hasDecimal = fmod($num, 1.0) !== 0.0;
        return 'Rp ' . number_format($num, $hasDecimal ? 2 : 0, ',', '.');
    }

    private function formatUpsideDisplay(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '-' || strcasecmp($val, 'n/a') === 0) {
            return '—';
        }
        $num = self::parseFormattedNumber($val);
        if ($num === null) {
            return '—';
        }
        return ($num >= 0 ? '+' : '') . number_format($num, 1) . '%';
    }

    private static function parseFormattedNumber(string $raw): ?float
    {
        $clean = preg_replace('/[^\d.,-]/', '', trim($raw));
        if ($clean === '' || $clean === '-') {
            return null;
        }
        // Deteksi pemisah ribuan titik Indonesia (mis. "13.300") vs ribuan koma US (mis. "1,300.50")
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }
        return is_numeric($clean) ? (float) $clean : null;
    }

    public function katalog()
    {
        $researchCollection = Research::with(['author', 'emiten'])->select([
            'id',
            'title',
            'ticker',
            'sector',
            'slug',
            'subtitle',
            'revenue',
            'patmi',
            'sales',
            'tags',
            'date',
            'price',
            'recommendation',
            'target_price',
            'upside',
            'report_type',
            'format_type',
            'is_premium',
            'pdf_path',
            'image',
            'author_id',
            'author_role',
            'created_at',
            'updated_at'
        ])->withCount(['likes', 'polyComments', 'comments', 'shares'])
        ->orderBy('updated_at', 'desc')->orderBy('created_at', 'desc')->get();

        $authorIds = $researchCollection->pluck('author_id')->filter()->unique();
        $authorPositions = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->whereIn('user_id', $authorIds)
            ->pluck('position', 'user_id');

        $researches = $researchCollection->map(function ($r) use ($authorPositions) {
            $r->company_name = $r->emiten ? $r->emiten->company_name : null;
            $r->comments_count = $r->poly_comments_count + $r->comments_count;
            
            $authorProfilePos = $r->author_id ? ($authorPositions[$r->author_id] ?? null) : null;
            $r->author_role = $authorProfilePos ?: ($r->author_role ?: ($r->author && $r->author->hasRole('mitra') ? 'Research Partner' : 'Senior Equity Analyst'));
            $r->author?->asPublicAuthor();

            return $r;
        });
        $user = auth()->user();
        $isActiveTrial = $user
            && $user->activeSubscriptionPackageId() === 'trial'
            && $user->hasActivePremium()
            && ! $user->hasAnyRole(['admin', 'tim_internal'])
            && ! ($user->hasRole('mitra') && $user->partner && $user->partner->is_verified);
        $hasResearchAccess = (bool) ($user && ! $isActiveTrial && $user->hasAccessTo('research_desk'));
        $unlockedTickers = $user
            ? \Illuminate\Support\Facades\DB::table('unlocked_research')
                ->where('user_id', $user->id)
                ->pluck('ticker')
                ->toArray()
            : [];
        $trialResearchIds = $isActiveTrial
            ? $this->getTrialResearchIds()
            : [];

        return Inertia::render('V2/Dashboard', [
            'researches' => $researches,
            'hasResearchAccess' => $hasResearchAccess,
            'unlockedTickers' => $unlockedTickers,
            'trialResearchIds' => $trialResearchIds,
        ])->withViewData([
                    'meta' => [
                        'title' => 'Katalog Riset | Avenir Research',
                        'description' => 'Jelajahi berbagai laporan riset saham, rekomendasi, dan target price dari Avenir Research.',
                    ]
                ]);
    }

    /**
     * Render research catalog detail by slug (or legacy ID).
     */
    public function katalogDetail($slug)
    {
        // Redirect legacy slugs to modern normalized slugs for consistency and SEO
        if (preg_match('/-[a-f0-9]{13}$/', $slug)) {
            $cleanSlug = preg_replace('/-[a-f0-9]{13}$/', '', $slug);
            $target = Research::where('slug', $cleanSlug)->first();
            if ($target) {
                return redirect()->route('katalog.detail', $target->slug, 301);
            }
        }

        $research = Research::with(['author', 'emiten'])->where('slug', $slug)->first();

        // Fallback: jika slug tidak ketemu, coba cari by ID (untuk URL lama)
        if (!$research && is_numeric($slug)) {
            $research = Research::with(['author', 'emiten'])->find((int) $slug);
            // Redirect ke URL slug jika ditemukan
            if ($research && $research->slug) {
                return redirect()->route('katalog.detail', ['slug' => $research->slug], 301);
            }
        }

        if (!$research) {
            $ticker = Ticker::where('symbol', strtoupper($slug))->first();
            if ($ticker) {
                return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($ticker->symbol), 301);
            }

            $article = Article::where('slug', $slug)->where('status', 'published')->first();
            if ($article) {
                return redirect()->route('artikel.detail', ['slug' => $article->slug], 301);
            }

            abort(404);
        }

        // Cek apakah user punya akses
        $isSubscriber = false;
        $isUnlocked = ! $research->is_premium;
        if (auth()->check()) {
            $user = auth()->user();
            $isActiveTrial = $user->activeSubscriptionPackageId() === 'trial'
                && $user->hasActivePremium()
                && ! $user->hasAnyRole(['admin', 'tim_internal'])
                && ! ($user->hasRole('mitra') && $user->partner && $user->partner->is_verified);

            if (! $isActiveTrial && $user->hasAccessTo('research_desk')) {
                $isSubscriber = true;
                $isUnlocked = true;
            } elseif (! $isActiveTrial && $research->is_premium && $research->ticker) {
                $isUnlocked = \Illuminate\Support\Facades\DB::table('unlocked_research')
                    ->where('user_id', $user->id)
                    ->where('ticker', $research->ticker)
                    ->exists();
            }

            if ($isActiveTrial && $research->is_premium) {
                $isUnlocked = in_array((int) $research->id, $this->getTrialResearchIds(), true);
            }
        }

        // ── View Log: catat kunjungan, throttle 24 jam per user/IP ──────────
        $ip = request()->ip();
        $userId = auth()->id();

        $alreadyViewed = \App\Models\ResearchViewLog::where('research_id', $research->id)
            ->where(function ($q) use ($userId, $ip) {
                if ($userId) {
                    $q->where('user_id', $userId);
                } else {
                    $q->where('ip_address', $ip)->whereNull('user_id');
                }
            })
            ->where('created_at', '>=', now()->subHours(24))
            ->exists();

        if (!$alreadyViewed) {
            \App\Models\ResearchViewLog::create([
                'research_id' => $research->id,
                'user_id' => $userId,
                'ip_address' => $userId ? null : $ip, // tidak simpan IP jika sudah ada user_id
                'created_at' => now(),
            ]);
        }

        // ── Stats: hitung views, comments, bookmark, likes, shares ──────────────────────────
        $viewsCount = \App\Models\ResearchViewLog::where('research_id', $research->id)->count();
        $commentsCount = $research->polyComments()->count() + \App\Models\Comment::where('research_id', $research->id)->count();
        $likesCount = $research->likes()->count();
        $sharesCount = $research->shares()->count();

        $isBookmarked = $userId
            ? \App\Models\ResearchBookmark::where('research_id', $research->id)->where('user_id', $userId)->exists()
            : false;
            
        $isLiked = $research->likes()->where(function($q) use ($userId, $ip) {
            if ($userId) {
                $q->where('user_id', $userId);
            } else {
                $q->where('guest_ip', $ip)->whereNull('user_id');
            }
        })->exists();

        $legacyComments = $research->comments()->with('user:id,name')->latest()->get();
        $polyComments = $research->polyComments()->with('user:id,name')->latest()->get();
        $comments = $polyComments->concat($legacyComments)->sortByDesc('created_at')->values()->map(function ($comment) {
            return [
                'id' => $comment->id,
                'author_name' => $comment->user ? $comment->user->name : ($comment->guest_name ?: 'Guest'),
                'content' => $comment->content,
                'date' => $comment->created_at->diffForHumans(),
            ];
        });

        $authorProfilePos = null;
        if ($research->author_id) {
            $authorProfilePos = \Illuminate\Support\Facades\DB::table('user_profiles')->where('user_id', $research->author_id)->value('position');
        }
        $authorRole = $authorProfilePos ?: ($research->author_role ?: ($research->author && $research->author->hasRole('mitra') ? 'Research Partner' : 'Senior Equity Analyst'));

        $content = $research->content;
        if (!$isUnlocked && $research->is_premium) {
            $content = $this->truncateForGuest($content);
        }
        $content = $this->cleanHtmlForDarkMode($content);

        $relatedResearches = Research::where('id', '!=', $research->id)
            ->when($research->sector, function ($q) use ($research) {
                $q->orderByRaw('CASE WHEN sector = ? THEN 0 ELSE 1 END', [$research->sector]);
            })
            ->latest('date')
            ->latest('id')
            ->take(3)
            ->get(['id', 'title', 'slug', 'ticker', 'recommendation', 'target_price', 'upside', 'sector', 'date', 'image', 'is_premium'])
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'title' => $r->title,
                    'slug' => $r->slug,
                    'ticker' => $r->ticker,
                    'recommendation' => $r->recommendation,
                    'target_price' => $r->target_price,
                    'upside' => $r->upside,
                    'sector' => $r->sector,
                    'date' => $r->date ? \Carbon\Carbon::parse($r->date)->translatedFormat('d M Y') : null,
                    'image' => $r->image,
                    'is_premium' => (bool) $r->is_premium,
                ];
            });

        return Inertia::render('V2/KatalogDetail', [
            'research' => [
                'id' => $research->id,
                'title' => $research->title,
                'ticker' => $research->ticker,
                'company_name' => $research->emiten ? $research->emiten->company_name : null,
                'sector' => $research->sector,
                'slug' => $research->slug,
                'subtitle' => $research->subtitle,
                'format_type' => $research->format_type ?? 'pdf',
                'revenue' => $research->revenue,
                'patmi' => $research->patmi,
                'sales' => $research->sales,
                'price' => $research->price,
                'date' => $research->date ? \Carbon\Carbon::parse($research->date)->translatedFormat('d F Y') : ($research->created_at ? $research->created_at->translatedFormat('d F Y') : null),
                'image' => $research->image,
                'recommendation' => $research->recommendation,
                'target_price' => $research->target_price,
                'upside' => $research->upside,
                'report_type' => $research->report_type,
                'is_premium' => (bool) $research->is_premium,
                'has_pdf' => $isUnlocked && $research->has_pdf,
                'content' => $content,
                'author' => $research->author?->asPublicAuthor(),
                'author_role' => $authorRole,
                'created_at' => $research->created_at ? $research->created_at->translatedFormat('d F Y') : null,
                'is_paid' => (bool) $research->is_premium,
                'is_unlocked' => $isUnlocked,
                'comments' => $comments,
                // Stats realtime
                'views_count' => $viewsCount,
                'comments_count' => $commentsCount,
                'likes_count' => $likesCount,
                'shares_count' => $sharesCount,
                'is_liked' => $isLiked,
                'is_bookmarked' => $isBookmarked,
            ],
            'relatedResearches' => $relatedResearches,
        ])->withViewData([
                    'meta' => [
                        'title' => $research->resolved_seo_title . ' | Avenir Research',
                        'description' => $research->resolved_meta_description,
                        'keywords' => $research->resolved_seo_keywords,
                        'canonical' => $research->resolved_canonical_url,
                        'og_title' => $research->resolved_og_title,
                        'og_description' => $research->resolved_og_description,
                        'image' => $research->resolved_og_image,
                        'type' => 'article',
                        'json_ld' => $research->generateJsonLdSchema(),
                    ]
                ]);
    }

    /**
     * Render article list.
     */
    public function artikel()
    {
        $selectColumns = ['id', 'title', 'slug', 'category', 'badge', 'excerpt', 'cover_image', 'user_id', 'published_at', 'created_at', 'status'];

        $articles = Article::with('author')->select($selectColumns)->withCount(['likes', 'comments', 'shares'])->where('status', 'published')
            ->orderBy('updated_at', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $editorPicks = Article::with('author')->select($selectColumns)->withCount(['likes', 'comments', 'shares'])->where('status', 'published')
            ->whereNotNull('badge')
            ->where('badge', '!=', '')
            ->orderBy('updated_at', 'desc')
            ->take(3)
            ->get();

        // Fallback for Editor Picks if there are fewer than 3
        if ($editorPicks->count() < 3) {
            $excludeIds = $editorPicks->pluck('id')->toArray();
            $fallback = Article::with('author')->select($selectColumns)->withCount(['likes', 'comments', 'shares'])->where('status', 'published')
                ->when(count($excludeIds) > 0, function ($q) use ($excludeIds) {
                    return $q->whereNotIn('id', $excludeIds);
                })
                ->inRandomOrder()
                ->take(3 - $editorPicks->count())
                ->get();
            $editorPicks = $editorPicks->concat($fallback);
        }

        // Trending articles
        $trendingArticles = Article::with('author')->select($selectColumns)->withCount(['likes', 'comments', 'shares'])->where('status', 'published')
            ->inRandomOrder()
            ->take(5)
            ->get();

        foreach ([$articles, $editorPicks, $trendingArticles] as $list) {
            $list->each(fn ($article) => $article->getRelation('author')?->asPublicAuthor());
        }

        // Topik Populer
        $populerTopics = \Illuminate\Support\Facades\DB::table('articles')
            ->select('category as name', \Illuminate\Support\Facades\DB::raw('count(*) as count'))
            ->where('status', 'published')
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->groupBy('category')
            ->orderByDesc('count')
            ->take(10)
            ->get();

        return Inertia::render('V2/Artikel', [
            'articles' => $articles,
            'editorPicks' => $editorPicks,
            'trendingArticles' => $trendingArticles,
            'populerTopics' => $populerTopics
        ])->withViewData([
                    'meta' => [
                        'title' => 'Artikel & Insight | Avenir Research',
                        'description' => 'Baca artikel, insight, dan analisis terbaru mengenai pasar modal Indonesia.',
                    ]
                ]);
    }

    /**
     * Render article details with paywall logic.
     */
    public function artikelDetail($slug)
    {
        // Normalisasi slug duplikat (misal: ...-2) yang identik dengan artikel utama
        if (preg_match('/^(.*)-(\d+)$/', $slug, $matches)) {
            $baseSlug = $matches[1];
            $baseArticle = Article::where('slug', $baseSlug)->where('status', 'published')->first();
            if ($baseArticle) {
                $currentArticle = Article::where('slug', $slug)->first();
                if (!$currentArticle || trim($currentArticle->title) === trim($baseArticle->title)) {
                    return redirect()->route('artikel.detail', ['slug' => $baseSlug], 301);
                }
            }
        }

        $article = Article::with('author')->where('slug', $slug)
            ->first();
        // dd($article->author());

        // Fallback: jika slug tidak ketemu, coba cari by ID (untuk URL lama)
        if (!$article && is_numeric($slug)) {
            $article = Article::find((int) $slug);
            // Redirect ke URL slug jika ditemukan
            if ($article && $article->slug && $article->status === 'published') {
                return redirect()->route('artikel.detail', ['slug' => $article->slug], 301);
            }
        }

        if (!$article) {
            // Fallback 1: Cek apakah slug ini sebenarnya Research di katalog (e.g. /artikel/dewa -> /katalog/dewa)
            $research = Research::where('slug', $slug)
                ->orWhere('ticker', strtoupper($slug))
                ->first();
            if ($research && !empty($research->slug)) {
                return redirect()->route('katalog.detail', ['slug' => $research->slug], 301);
            }

            // Fallback 2: Cek apakah slug ini kode Ticker Emiten (e.g. /artikel/dewa -> /desk-brief/terminal?symbol=DEWA)
            $ticker = Ticker::where('symbol', strtoupper($slug))->first();
            if ($ticker) {
                return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($ticker->symbol), 301);
            }

            // Fallback 3: Cek apakah slug ini sebenarnya News
            $news = News::where('slug', $slug)->where('status', 'published')->first();
            if ($news) {
                return redirect()->route('news.detail', ['slug' => $news->slug], 301);
            }

            abort(404);
        }

        // Cek draft vs published
        if ($article->status !== 'published') {
            if (!auth()->check() || (!auth()->user()->hasAnyRole(['admin', 'tim_internal']) && auth()->id() !== $article->user_id)) {
                abort(404);
            }
        }

        $isLoggedIn = auth()->check();
        $isSubscriber = false;
        $isUnlocked = false;

        if ($isLoggedIn) {
            $isSubscriber = auth()->user()->hasAccessTo('articles');
            $isUnlocked = $isSubscriber;
        }

        $content = $article->content;

        $isPaid = (bool) ($article->is_paid ?? false);

        // Access logic:
        // Free articles (is_paid === false) are 100% unlocked for public, guests, and search/AdSense bots.
        // Paid articles require an active subscription; otherwise show a generous preview.
        if ($isPaid) {
            if ($isSubscriber) {
                $isUnlocked = true;
            } else {
                $content = $this->truncateForGuest($content);
                $isUnlocked = false;
            }
        } else {
            $isUnlocked = true;
        }

        $content = $this->cleanHtmlForDarkMode($content);

        // ── View Log: catat kunjungan (hanya untuk artikel published), throttle 24 jam per user/IP ──────────
        $ip = request()->ip();
        $userId = auth()->id();

        if ($article->status === 'published') {
            $alreadyViewed = \App\Models\ArticleViewLog::where('article_id', $article->id)
                ->where(function ($q) use ($userId, $ip) {
                    if ($userId) {
                        $q->where('user_id', $userId);
                    } else {
                        $q->where('ip_address', $ip)->whereNull('user_id');
                    }
                })
                ->where('created_at', '>=', now()->subHours(24))
                ->exists();

            if (!$alreadyViewed) {
                \App\Models\ArticleViewLog::create([
                    'article_id' => $article->id,
                    'user_id' => $userId,
                    'ip_address' => $userId ? null : $ip,
                ]);
            }
        }

        // ── Stats: hitung views, comments, likes, shares ──────────────────────────
        $viewsCount = \App\Models\ArticleViewLog::where('article_id', $article->id)->count();
        $commentsCount = $article->comments()->count();
        $likesCount = $article->likes()->count();
        $sharesCount = $article->shares()->count();

        $isLiked = $article->likes()->where(function($q) use ($userId, $ip) {
            if ($userId) {
                $q->where('user_id', $userId);
            } else {
                $q->where('guest_ip', $ip)->whereNull('user_id');
            }
        })->exists();

        $isBookmarked = $userId
            ? \App\Models\ArticleBookmark::where('article_id', $article->id)->where('user_id', $userId)->exists()
            : false;

        $comments = $article->comments()->with('user:id,name')->latest()->get()->map(function ($comment) {
            return [
                'id' => $comment->id,
                'author_name' => $comment->user ? $comment->user->name : ($comment->guest_name ?: 'Guest'),
                'content' => $comment->content,
                'date' => $comment->created_at->diffForHumans(),
            ];
        });

        $article->getRelation('author')?->asPublicAuthor();

        $relatedArticles = Article::query()
            ->where('status', 'published')
            ->whereKeyNot($article->getKey())
            ->when($article->category, fn ($query, $category) => $query
                ->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$category]))
            ->orderByDesc('published_at')
            ->limit(3)
            ->get(['id', 'title', 'slug', 'category', 'published_at'])
            ->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'slug' => $item->slug,
                'category' => $item->category,
                'published_at' => $item->published_at?->format('d M Y'),
            ]);

        return Inertia::render('V2/ArtikelDetail', [
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'status' => $article->status,
                'category' => $article->category,
                'badge' => $article->badge,
                'sentiment' => $article->sentiment,
                'excerpt' => $article->excerpt,
                'cover_image' => $article->cover_image,
                'author' => $article->getRelation('author'),
                'published_at' => $article->published_at
                    ? $article->published_at->format('d M Y')
                    : null,
                'is_paid' => $isPaid,
                'is_unlocked' => $isUnlocked,
                'content' => $content,
                'comments' => $comments,
                'views_count' => $viewsCount,
                'comments_count' => $commentsCount,
                'likes_count' => $likesCount,
                'shares_count' => $sharesCount,
                'is_liked' => $isLiked,
                'is_bookmarked' => $isBookmarked,
            ],
            'relatedArticles' => $relatedArticles,
        ])->withViewData([
                    'meta' => [
                        'title' => $article->resolved_seo_title . ' | Avenir Research',
                        'description' => $article->resolved_meta_description,
                        'keywords' => $article->resolved_seo_keywords,
                        'canonical' => $article->resolved_canonical_url,
                        'og_title' => $article->resolved_og_title,
                        'og_description' => $article->resolved_og_description,
                        'image' => $article->resolved_og_image,
                        'type' => 'article',
                        'json_ld' => $article->generateJsonLdSchema(),
                    ]
                ]);
    }


    /**
     * Truncate article body for non-authenticated guest users.
     */
    private function truncateForGuest($content)
    {
        if (empty($content)) {
            return $content;
        }

        // Previews contain the first 3-4 readable paragraphs or ~1200+ characters
        // so readers and search/AdSense crawlers receive substantial context before the lock.
        $previewBlocksEnd = function ($html, $minChars = 1200, $maxBlocks = 4) {
            $offset = 0;
            $blocks = 0;
            $lastEnd = null;

            while ($blocks < $maxBlocks) {
                $pPos = stripos($html, '</p>', $offset);
                $liPos = stripos($html, '</li>', $offset);

                if ($pPos === false && $liPos === false) {
                    break;
                }

                if ($pPos !== false && $liPos !== false) {
                    $nextEnd = min($pPos + 4, $liPos + 5);
                } elseif ($pPos !== false) {
                    $nextEnd = $pPos + 4;
                } else {
                    $nextEnd = $liPos + 5;
                }

                $lastEnd = $nextEnd;
                $offset = $nextEnd;
                $blocks++;

                if ($lastEnd >= $minChars) {
                    break;
                }
            }

            return $lastEnd;
        };

        $bodyToken = '<div class="art-body">';
        $pos = strpos($content, $bodyToken);
        if ($pos !== false) {
            $afterBody = substr($content, $pos + strlen($bodyToken));
            $blockEnd = $previewBlocksEnd($afterBody);
            if ($blockEnd !== null) {
                $truncatedBody = substr($afterBody, 0, $blockEnd);
                $beforeBody = substr($content, 0, $pos + strlen($bodyToken));
                return $beforeBody . $truncatedBody . '</div>';
            }
        }

        // Determine content offset excluding initial <style>...</style> block(s)
        $contentOffset = 0;
        if (preg_match('/^(?:\s*<style\b[^>]*>.*?<\/style>\s*)+/is', $content, $matches)) {
            $contentOffset = strlen($matches[0]);
        }

        $cutPos = $previewBlocksEnd(substr($content, $contentOffset));
        if ($cutPos !== null) {
            $cutPos += $contentOffset;
        }

        if ($cutPos !== null) {
            $truncated = substr($content, 0, $cutPos);
            // Ensure main container wrapper is closed if opened
            $openDivs = substr_count($truncated, '<div');
            $closeDivs = substr_count($truncated, '</div>');
            if ($openDivs > $closeDivs) {
                $truncated .= str_repeat('</div>', $openDivs - $closeDivs);
            }
            return $truncated;
        }

        // Fallback to strip_tags if no safe HTML boundary is found
        return '<p>' . \Illuminate\Support\Str::limit(strip_tags($content), 800) . '</p>';
    }

    /**
     * Render news list page.
     */
    public function news()
    {
        $selectCols = ['id', 'title', 'slug', 'category', 'sentiment', 'source', 'source_url', 'excerpt', 'published_at', 'created_at', 'cover_image', 'author_id', 'status', 'is_paid', 'is_featured'];

        $inHouseNews = News::with('author')
            ->select($selectCols)
            ->where('status', 'published')
            ->whereNotNull('author_id')
            ->orderBy('published_at', 'desc')
            ->orderBy('id', 'desc')
            ->take(100)
            ->get();

        $paidNews = News::with('author')
            ->select($selectCols)
            ->where('status', 'published')
            ->where('is_paid', 1)
            ->orderBy('published_at', 'desc')
            ->orderBy('id', 'desc')
            ->take(50)
            ->get();

        // Daftar berita publik hanya menampilkan berita in-house (redaksi Avenir) + berita berbayar
        $newsList = $inHouseNews->concat($paidNews)
            ->unique('id')
            ->sortByDesc(function ($n) {
                return $n->published_at ? $n->published_at->timestamp : 0;
            })
            ->values()
            ->map(function ($news) {
                return [
                    'id' => $news->id,
                    'title' => $news->title,
                    'slug' => $news->slug,
                    'category' => $news->category,
                    'sentiment' => $news->sentiment,
                    'source' => $news->source,
                    'source_url' => $news->source_url,
                    'excerpt' => $news->excerpt,
                    'published_at' => $news->published_at ? $news->published_at->format('d M Y') : null,
                    'published_time' => $news->published_at ? $news->published_at->format('H:i') : null,
                    'created_at' => $news->created_at ? $news->created_at->format('d M Y H:i') : null,
                    'cover_image' => $news->cover_image,
                    'author' => $news->author?->asPublicAuthor(),
                    'is_paid' => (bool)$news->is_paid,
                    'is_featured' => (bool)$news->is_featured,
                ];
            });

        $marketData = \Illuminate\Support\Facades\Cache::get('market_summary', []);
        if (!is_array($marketData)) {
            $marketData = [];
        }

        $settings = \App\Models\Setting::pluck('value', 'key');
        $topTickersStr = $settings['market_top_tickers'] ?? 'BBRI.JK, TLKM.JK, ASII.JK, AMMN.JK, MDKA.JK';
        $watchlistStr = $settings['market_watchlist_tickers'] ?? 'BBRI.JK, TLKM.JK, ASII.JK, MDKA.JK';
        $trendingStr = $settings['market_trending_tickers'] ?? 'BBRI.JK, TLKM.JK, ASII.JK, MDKA.JK, AMMN.JK, GOTO.JK';

        $watchlistArr = array_values(array_filter(array_map('trim', explode(',', $watchlistStr))));
        $missingKodes = [];
        foreach ($watchlistArr as $sym) {
            if (empty($marketData[$sym]['price']) || (float) $marketData[$sym]['price'] <= 0) {
                $missingKodes[$sym] = strtoupper(str_replace('.JK', '', $sym));
            }
        }
        if (!empty($missingKodes)) {
            $latestPriceDate = \Illuminate\Support\Facades\DB::table('stock_prices')->max('date');
            if ($latestPriceDate) {
                $eodRows = \Illuminate\Support\Facades\DB::table('stock_prices')
                    ->where('date', $latestPriceDate)
                    ->whereIn('kode', array_values($missingKodes))
                    ->get(['kode', 'close', 'last_price'])
                    ->keyBy('kode');
                foreach ($missingKodes as $sym => $kode) {
                    $row = $eodRows->get($kode);
                    if ($row && (float) $row->close > 0) {
                        $close = (float) $row->close;
                        $prev = (float) ($row->last_price ?? 0);
                        $marketData[$sym] = [
                            'name' => $kode,
                            'price' => $close,
                            'changePercent' => $prev > 0 ? round((($close - $prev) / $prev) * 100, 2) : 0,
                        ];
                    }
                }
            }
        }

        // Hitung Sentimen Pasar 24 jam terakhir dari seluruh berita published (in-house + media lain)
        $sentimentCounts = ['positif' => 0, 'netral' => 0, 'negatif' => 0];
        $sentimentPool = News::select(['sentiment', 'title', 'excerpt'])
            ->where('status', 'published')
            ->where('published_at', '>=', now()->subHours(24))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->take(300)
            ->get();

        if ($sentimentPool->count() < 20) {
            $sentimentPool = News::select(['sentiment', 'title', 'excerpt'])
                ->where('status', 'published')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->take(200)
                ->get();
        }

        foreach ($sentimentPool as $row) {
            $bucket = $this->classifyNewsSentiment($row->sentiment, $row->title, $row->excerpt);
            $sentimentCounts[$bucket]++;
        }

        return Inertia::render('V2/News', [
            'newsList' => $newsList,
            'sentimentStats' => $sentimentCounts,
            'marketData' => $marketData,
            'marketConfig' => [
                'top' => array_filter(array_map('trim', explode(',', $topTickersStr))),
                'watchlist' => array_filter(array_map('trim', explode(',', $watchlistStr))),
                'trending' => array_filter(array_map('trim', explode(',', $trendingStr))),
            ],
        ])->withViewData([
                    'meta' => [
                        'title' => 'Berita Pasar | Avenir Research',
                        'description' => 'Ikuti perkembangan dan berita terbaru dari pasar modal Indonesia.',
                    ]
                ]);
    }

    private function classifyNewsSentiment(?string $explicitSentiment, ?string $title, ?string $excerpt): string
    {
        $s = strtolower(trim((string) $explicitSentiment));
        if (str_contains($s, 'posit') || str_contains($s, 'bullish')) {
            return 'positif';
        }
        if (str_contains($s, 'negat') || str_contains($s, 'bearish')) {
            return 'negatif';
        }

        $titleLower = mb_strtolower((string) $title);
        $excerptLower = mb_strtolower((string) $excerpt);

        $positiveTerms = [
            'naik', 'menguat', 'melonjak', 'melesat', 'tumbuh', 'laba naik', 'untung', 'cuan',
            'akuisisi', 'ekspansi', 'dividen', 'rekor', 'surplus', 'buyback', 'bullish', 'rally',
            'rebound', 'optimis', 'positif', 'meningkat', 'tertinggi', 'berhasil', 'kesepakatan',
            'proyek', 'inflow', 'borong', 'angkat', 'dorong', 'beat', 'surge', 'gain', 'growth',
        ];
        $negativeTerms = [
            'turun', 'melemah', 'anjlok', 'jatuh', 'merosot', 'rugi', 'pangkas', 'turunkan peringkat',
            'ditolak', 'gagal bayar', 'default', 'defisit', 'krisis', 'tekanan', 'net sell', 'jual',
            'bearish', 'koreksi', 'negatif', 'terendah', 'waspada', 'risiko', 'phk', 'suspen',
            'utang', 'beban', 'slump', 'drop', 'fall', 'loss', 'downgrade', 'warning',
        ];

        $posScore = 0;
        $negScore = 0;

        foreach ($positiveTerms as $term) {
            if (str_contains($titleLower, $term)) {
                $posScore += 2;
            } elseif (str_contains($excerptLower, $term)) {
                $posScore += 1;
            }
        }
        foreach ($negativeTerms as $term) {
            if (str_contains($titleLower, $term)) {
                $negScore += 2;
            } elseif (str_contains($excerptLower, $term)) {
                $negScore += 1;
            }
        }

        if ($posScore > $negScore) {
            return 'positif';
        }
        if ($negScore > $posScore) {
            return 'negatif';
        }
        return 'netral';
    }

    /**
     * Render news detail page.
     */
    public function newsDetail($slug)
    {
        // Normalisasi slug duplikat (misal: ...-2) yang identik dengan artikel utama
        if (preg_match('/^(.*)-(\d+)$/', $slug, $matches)) {
            $baseSlug = $matches[1];
            $baseNews = News::where('slug', $baseSlug)->where('status', 'published')->first();
            if ($baseNews) {
                $currentNews = News::where('slug', $slug)->first();
                if (!$currentNews || trim($currentNews->title) === trim($baseNews->title)) {
                    return redirect()->route('news.detail', ['slug' => $baseSlug], 301);
                }
            }
        }

        $news = News::with('author')->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        // Fallback: jika slug tidak ketemu, coba cari by ID (untuk URL lama)
        if (!$news && is_numeric($slug)) {
            $news = News::with('author')->find((int) $slug);
            if ($news && $news->slug && $news->status === 'published') {
                return redirect()->route('news.detail', ['slug' => $news->slug], 301);
            }
        }

        if (!$news) {
            $article = Article::where('slug', $slug)->where('status', 'published')->first();
            if ($article) {
                return redirect()->route('artikel.detail', ['slug' => $article->slug], 301);
            }

            $research = Research::where('slug', $slug)->first();
            if ($research && !empty($research->slug)) {
                return redirect()->route('katalog.detail', ['slug' => $research->slug], 301);
            }

            $ticker = Ticker::where('symbol', strtoupper($slug))->first();
            if ($ticker) {
                return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($ticker->symbol), 301);
            }

            abort(404);
        }

        $isLoggedIn = auth()->check();
        $isSubscriber = false;
        $isUnlocked = false;

        if ($isLoggedIn) {
            $isSubscriber = auth()->user()->hasAccessTo('market_news');
        }

        $content = $news->content;
        $isPaid = (bool) $news->is_paid;

        // Logic akses News:
        // Premium -> Hanya untuk Subscriber
        // Free -> Terbuka untuk semua (Guest)
        if ($isPaid) {
            if ($isSubscriber) {
                $isUnlocked = true;
            } else {
                $content = $this->truncateForGuest($content);
                $isUnlocked = false;
            }
        } else {
            $isUnlocked = true;
        }

        $content = $this->cleanHtmlForDarkMode($content);

        $ip = request()->ip();
        $userId = auth()->id();
        $alreadyViewed = \App\Models\NewsViewLog::where('news_id', $news->id)
            ->where(function ($query) use ($userId, $ip) {
                if ($userId) {
                    $query->where('user_id', $userId);
                } else {
                    $query->where('ip_address', $ip)->whereNull('user_id');
                }
            })
            ->where('created_at', '>=', now()->subHours(24))
            ->exists();

        if (! $alreadyViewed) {
            \App\Models\NewsViewLog::create([
                'news_id' => $news->id,
                'user_id' => $userId,
                'ip_address' => $userId ? null : $ip,
            ]);
        }

        $commentsCount = $news->comments()->count();
        $comments = $news->comments()->latest()->get()->map(function ($comment) {
            return [
                'id' => $comment->id,
                'author_name' => $comment->guest_name ?: 'Guest',
                'content' => $comment->content,
                'date' => $comment->created_at->diffForHumans(),
            ];
        });
        $viewsCount = \App\Models\NewsViewLog::where('news_id', $news->id)->count();
        $likesCount = $news->likes()->count();
        $sharesCount = $news->shares()->count();
        $isLiked = $news->likes()->where(function ($query) use ($userId, $ip) {
            if ($userId) {
                $query->where('user_id', $userId);
            } else {
                $query->where('guest_ip', $ip)->whereNull('user_id');
            }
        })->exists();

        $isBookmarked = $userId
            ? \App\Models\NewsBookmark::where('news_id', $news->id)->where('user_id', $userId)->exists()
            : false;

        $relatedNews = News::query()
            ->where('status', 'published')
            ->whereNotNull('author_id')
            ->whereKeyNot($news->getKey())
            ->when($news->category, fn ($query, $category) => $query
                ->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$category]))
            ->orderByDesc('published_at')
            ->limit(3)
            ->get(['id', 'title', 'slug', 'category', 'published_at', 'is_paid'])
            ->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'slug' => $item->slug,
                'category' => $item->category,
                'published_at' => $item->published_at?->format('d M Y'),
                'is_paid' => (bool) $item->is_paid,
            ]);

        $news->author?->asPublicAuthor();

        $robotsDirective = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

        return Inertia::render('V2/NewsDetail', [
            'news' => [
                'id' => $news->id,
                'title' => $news->title,
                'slug' => $news->slug,
                'category' => $news->category,
                'source' => $news->source,
                'source_url' => $news->source_url,
                'sentiment' => $news->sentiment,
                'published_at' => $news->published_at ? $news->published_at->format('d M Y') : null,
                'content' => $content,
                'cover_image' => $news->cover_image,
                'author' => $news->author,
                'is_paid' => $isPaid,
                'is_unlocked' => $isUnlocked,
                'comments' => $comments,
                'comments_count' => $commentsCount,
                'views_count' => $viewsCount,
                'likes_count' => $likesCount,
                'shares_count' => $sharesCount,
                'is_liked' => $isLiked,
                'is_bookmarked' => $isBookmarked,
            ],
            'relatedNews' => $relatedNews,
            'newsAdSlot' => \App\Http\Controllers\AdTrackingController::getActiveNewsSlot(),
        ])->withViewData([
                    'meta' => [
                        'title' => $news->resolved_seo_title . ' | Avenir Research',
                        'description' => $news->resolved_meta_description,
                        'keywords' => $news->resolved_seo_keywords,
                        'canonical' => $news->resolved_canonical_url,
                        'robots' => $robotsDirective,
                        'og_title' => $news->resolved_og_title,
                        'og_description' => $news->resolved_og_description,
                        'image' => $news->resolved_og_image,
                        'type' => 'article',
                        'json_ld' => $news->generateJsonLdSchema(),
                    ]
                ]);
    }

    /**
     * API Endpoint to fetch historical OHLC chart data.
     */
    public function marketChartApi(Request $request, $symbol)
    {
        $range = $request->query('range', '1D');
        $service = new \App\Services\MarketDataService();
        $data = $service->getHistoricalData($symbol, $range);
        return response()->json($data);
    }

    /**
     * Render tentang page.
     */
    public function tentang()
    {
        return Inertia::render('V2/About')->withViewData([
            'meta' => [
                'title' => 'Tentang Kami | Avenir Research',
                'description' => 'Pelajari lebih lanjut tentang visi, misi, dan tim profesional di balik Avenir Research.',
            ]
        ]);
    }

    /**
     * Render mitra page.
     */
    public function mitra()
    {
        $contributors = \App\Models\Partner::whereHas('user')
            ->with(['user' => function($q) {
                $q->withCount([
                    'articles as articles_count' => function ($query) {
                        $query->where('status', 'published');
                    },
                    'researches as researches_count'
                ]);
            }])
            ->where('is_verified', true)
            ->get()
            ->filter(fn ($partner) => $partner->user !== null)
            ->map(function ($partner) {
                $user = $partner->user;
                $kanal = [];
                $researchesCount = $user->researches_count ?? 0;
                $articlesCount = $user->articles_count ?? 0;

                if ($researchesCount > 0) {
                    $kanal[] = 'Katalog';
                }
                if ($articlesCount > 0) {
                    $kanal[] = 'Artikel';
                }
                $kanalStr = empty($kanal) ? '-' : implode(' & ', $kanal);
                
                $specializations = is_array($partner->specializations) 
                                    ? $partner->specializations 
                                    : (json_decode($partner->specializations, true) ?? []);
                                    
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => $user->profile_photo_url,
                    'profile_url' => route('mitra.profile.public', $user->id),
                    'role' => 'Research Partner',
                    'specializations' => $specializations,
                    'konten_terbit' => $articlesCount + $researchesCount,
                    'kanal' => $kanalStr,
                ];
            })
            ->values();

        return Inertia::render('V2/Partners', [
            'contributors' => $contributors
        ])->withViewData([
            'meta' => [
                'title' => 'Mitra Analis Avenir Research | Bangun Reputasi Riset dan Monetisasi Insight Pasar Modal',
                'description' => 'Bergabung sebagai Mitra Analis Avenir Research. Terbitkan riset pasar modal, bangun reputasi analis, dan berpartisipasi dalam sistem insentif berbasis kualitas riset serta kontribusi ke paid member.',
            ]
        ]);
    }

    /**
     * Render a verified contributor's public profile and published work.
     */
    public function mitraProfile(string $contributor)
    {
        $user = \App\Models\User::with(['partner' => function ($query) {
                $query->where('is_verified', true);
            }])
            ->findOrFail($contributor);

        abort_unless($user->partner && $user->hasAnyRole(['mitra', 'kontributor']), 404);

        $researches = Research::query()
            ->where('author_id', $user->id)
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'slug', 'ticker', 'sector', 'recommendation', 'date', 'created_at', 'image']);

        $articles = Article::query()
            ->where('user_id', $user->id)
            ->where('status', 'published')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'slug', 'excerpt', 'cover_image', 'published_at', 'created_at']);

        $position = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->where('user_id', $user->id)
            ->value('position');

        return Inertia::render('V2/PartnerProfile', [
            'contributor' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->profile_photo_url,
                'role' => $position ?: 'Research Partner',
                'certification' => $user->partner->certification,
                'specializations' => $user->partner->specializations ?? [],
            ],
            'researches' => $researches,
            'articles' => $articles,
        ])->withViewData([
            'meta' => [
                'title' => $user->name . ' | Kontributor Avenir Research',
                'description' => 'Profil dan publikasi riset ' . $user->name . ' di Avenir Research.',
            ],
        ]);
    }

    /**
     * Render subscription page.
     */
    public function langganan()
    {
        $status = 'free'; // default
        $pendingSubmission = null;
        $isSubscriber = false;
        $activeSubscriptionKey = null;
        $activeSubscriptionPackageId = null;

        $isEligibleForTrial = true;
        if (auth()->check()) {
            $user = auth()->user();

            // Check if user is subscriber in user_profiles
            $profile = \Illuminate\Support\Facades\DB::table('user_profiles')
                ->where('user_id', $user->id)
                ->first();

            $isEligibleForTrial = $user->isEligibleForTrial();

            $hasActiveSubscription = $user->hasActivePremium();

            if ($hasActiveSubscription || $user->hasRole("admin")) {
                $isSubscriber = true;
                $status = 'active';
                if ($hasActiveSubscription) {
                    $activeSubscriptionPackageId = $user->activeSubscriptionPackageId();
                    $activeSubscriptionKey = $profile?->subscription_ends_at
                        ? \Carbon\Carbon::parse($profile->subscription_ends_at)->toIso8601String()
                        : 'permanent';
                }
            }

            // Check if there is a pending payment submission
            $pendingSubmission = \Illuminate\Support\Facades\DB::table('payment_submissions')
                ->where('user_id', $user->id)
                ->where('status', 'pending')
                ->orderBy('submitted_at', 'desc')
                ->first();

            if ($pendingSubmission) {
                $status = 'pending';
            }
        } else {
            $status = 'guest';
        }

        // Fetch subscription packages from the DB
        $packages = \App\Models\SubscriptionPackage::where('is_active', true)->get()->map(function ($pkg) {
            return [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'price' => $pkg->price,
                'active_price' => $pkg->active_price,
                'has_active_discount' => $pkg->has_active_discount,
                'discount_percent' => $pkg->discount_percent,
                'discount_end_at' => $pkg->discount_end_at ? $pkg->discount_end_at->format('Y-m-d H:i:s') : null,
                'priceStr' => number_format($pkg->price, 0, ',', '.'),
                'activePriceStr' => number_format($pkg->active_price, 0, ',', '.'),
                'period' => $pkg->period_text,
                'perMonth' => $pkg->computed_per_month_text,
                'saveText' => $pkg->computed_save_text ?? $pkg->save_text,
                'durationDays' => $pkg->duration_days,
                'badge' => $pkg->badge,
                'specialBg' => $pkg->special_bg,
                'image' => $pkg->image_path,
            ];
        })->toArray();

        if ($isEligibleForTrial) {
            array_unshift($packages, [
                'id' => 'trial',
                'name' => 'Free Trial 7 Hari',
                'price' => 0,
                'active_price' => 0,
                'has_active_discount' => false,
                'discount_percent' => 0,
                'discount_end_at' => null,
                'priceStr' => '0',
                'activePriceStr' => '0',
                'period' => '/ 7 Hari',
                'perMonth' => 'Coba gratis semua fitur premium',
                'saveText' => 'Akses Premium 7 Hari',
                'durationDays' => 7,
                'badge' => 'Coba Gratis',
                'specialBg' => false,
                'image' => !empty($packages) ? $packages[0]['image'] : asset('favicon.png'),
            ]);
        }

        return Inertia::render('V2/Subscription', [
            'status' => $status,
            'isSubscriber' => $isSubscriber,
            'activeSubscriptionKey' => $activeSubscriptionKey,
            'activeSubscriptionPackageId' => $activeSubscriptionPackageId,
            'packages' => $packages,
            'bankAccountInfo' => \App\Models\Setting::getValue('bank_account_info', '6282774352 A.N Avenir Fortuna Corporindo Bank BCA'),
            'whatsappNumber' => \App\Models\Setting::getValue('whatsapp_number', ''),
            'pendingSubmission' => $pendingSubmission ? [
                'paket' => $pendingSubmission->paket,
                'nominal' => $pendingSubmission->nominal,
                'submitted_at' => $pendingSubmission->submitted_at,
            ] : null
        ])->withViewData([
            'meta' => [
                'title' => 'Berlangganan | Avenir Research',
                'description' => 'Dapatkan akses penuh ke laporan riset premium, insight pasar, dan rekomendasi saham eksklusif.',
            ]
        ]);
    }

    /**
     * Handle trial activation request.
     */
    public function aktifkanTrial(Request $request)
    {
        $user = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            // Serialize activation requests even when the user has no profile yet.
            $user = \App\Models\User::query()->lockForUpdate()->findOrFail($request->user()->id);

            if (! $user->isEligibleForTrial()) {
                return null;
            }

            \Illuminate\Support\Facades\DB::table('user_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                [
                    'is_subscriber' => true,
                    'subscription_package_id' => 'trial',
                    'subscription_ends_at' => now()->addDays(7),
                    'updated_at' => now(),
                ]
            );

            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'Aktivasi Trial',
                'description' => 'User mengaktifkan trial 7 hari dari halaman Langganan.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $user;
        });

        if (! $user) {
            return back()->withErrors(['error' => 'Anda tidak memenuhi syarat trial. Pastikan email telah diverifikasi dan Anda belum pernah menikmati masa percobaan atau berlangganan.']);
        }

        $startDateFormatted = now()->translatedFormat('d F Y');
        $endDateFormatted = now()->addDays(7)->translatedFormat('d F Y');

        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(
                new \App\Mail\TrialActivatedNotification(
                    $user->name,
                    $user->email,
                    $startDateFormatted,
                    $endDateFormatted,
                    7
                )
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Gagal mengirim email aktivasi trial ke {$user->email}: " . $e->getMessage());
        }

        $tujuan = $request->session()->pull(\App\Services\Auth\PostAuthRedirect::TUJUAN);

        return ($tujuan ? redirect()->to($tujuan) : redirect()->back())
            ->with('success', 'Trial 7 hari berhasil diaktifkan. Selamat menikmati akses premium!')
            ->with('ga4_event', [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'name' => 'trial_start',
                'params' => [
                    'method' => 'free_trial_7_days',
                    'plan_id' => 'trial',
                    'duration_days' => 7,
                    'source_page' => parse_url((string) url()->previous(), PHP_URL_PATH) ?: '/profile',
                ],
            ]);
    }

    /**
     * Handle payment submission request.
     */
    public function kirimPembayaran(Request $request)
    {
        $request->validate([
            'paket' => 'required|string',
            'bukti_transfer' => 'required|image|mimes:jpeg,png,jpg,webp|max:3072',
        ], [
            'bukti_transfer.max' => 'Ukuran bukti transfer melebihi 3 MB. Perkecil dulu atau pakai tangkapan layar.',
            'bukti_transfer.*' => 'Bukti transfer tidak terbaca sebagai gambar JPG, PNG, atau WEBP. Coba pilih ulang filenya.',
        ]);

        $user = auth()->user();

        // Check if there is already a pending submission to prevent duplicates
        $existingPending = \Illuminate\Support\Facades\DB::table('payment_submissions')
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($existingPending) {
            return back()->withErrors(['error' => 'Anda masih memiliki submission yang sedang diverifikasi.']);
        }

        // Fetch package from database
        $package = \App\Models\SubscriptionPackage::find($request->input('paket'));
        if (!$package || !$package->is_active) {
            return back()->withErrors(['error' => 'Paket langganan tidak valid atau tidak tersedia.']);
        }

        $durasiHari = $package->duration_days;
        $nominal = $package->active_price; // DB calculated active price with discount

        // Store file
        $file = $request->file('bukti_transfer');
        $path = $file->store('payment_proofs', 'public');
        $url = asset('storage/' . $path);

        // Get user profile first name and last name
        $profile = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->where('user_id', $user->id)
            ->first();

        $userNama = $profile ? trim(($profile->first_name ?? '') . ' ' . ($profile->last_name ?? '')) : $user->name;
        $utmAttr = \App\Http\Middleware\CaptureUtmAttribution::resolve($request);

        // Insert using query builder
        $submittedAt = now();
        $insertData = [
            'id' => \Illuminate\Support\Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => $package->id,
            'durasi_hari' => $durasiHari,
            'nominal' => $nominal,
            'bukti_url' => $url,
            'bukti_path' => $path,
            'status' => 'pending',
            'submitted_at' => $submittedAt,
            'user_email' => $user->email,
            'user_nama' => $userNama ?: $user->name,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('payment_submissions', 'utm_campaign')) {
            $insertData['utm_source'] = $utmAttr['utm_source'];
            $insertData['utm_medium'] = $utmAttr['utm_medium'];
            $insertData['utm_campaign'] = $utmAttr['utm_campaign'];
            $insertData['email_blast_id'] = $utmAttr['email_blast_id'];
        }
        \Illuminate\Support\Facades\DB::table('payment_submissions')->insert($insertData);

        // Send notification email to admin for verification
        $adminEmail = env('ADMIN_NOTIFICATION_EMAIL');
        $ccEmail = env('ADMIN_CC_EMAIL'); // default null (disabled for development unless explicitly configured in .env)

        if (!empty($adminEmail)) {
            try {
                $mailable = new \App\Mail\AdminSubscriptionNotification(
                    userNama: $userNama ?: $user->name,
                    userEmail: $user->email,
                    packageName: $package->name,
                    nominal: $nominal,
                    buktiUrl: $url,
                    submittedAt: $submittedAt->format('d M Y, H:i') . ' WIB',
                    verifyUrl: url('/admin/payments')
                );

                $mail = \Illuminate\Support\Facades\Mail::to($adminEmail);
                if (!empty($ccEmail)) {
                    $mail->cc($ccEmail);
                }
                $mail->send($mailable);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Gagal mengirim email notifikasi langganan ke admin: ' . $e->getMessage());
            }
        }

        return redirect()->route('langganan')->with('success', 'Bukti transfer berhasil dikirim. Admin akan segera memverifikasinya.');
    }

    /**
     * Preserves raw HTML and SVG graphics content intact for rich rendering.
     */
    private function cleanHtmlForDarkMode($html)
    {
        return $html;
    }

    /**
     * Resolve the premium PDF reports available during a trial.
     *
     * @return array<int, int>
     */
    private function getTrialResearchIds(): array
    {
        $trialLimit = max(0, (int) \App\Models\Setting::getValue('trial_riset_limit', 999));

        return Research::where('is_premium', true)
            ->whereNotNull('pdf_path')
            ->where('pdf_path', '!=', '')
            ->orderByRaw("COALESCE(NULLIF(date, ''), created_at) DESC")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take($trialLimit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Download Katalog PDF with Watermark
     */
    public function downloadKatalogPdf($id)
    {
        $research = \App\Models\Research::findOrFail($id);

        $isSubscriber = false;
        $isUnlocked = false;

        if (auth()->check()) {
            $user = auth()->user();
            $isActiveTrial = $user->activeSubscriptionPackageId() === 'trial'
                && $user->hasActivePremium()
                && ! $user->hasAnyRole(['admin', 'tim_internal'])
                && ! ($user->hasRole('mitra') && $user->partner && $user->partner->is_verified);

            if ($isActiveTrial && $research->is_premium) {
                $isUnlocked = in_array((int) $research->id, $this->getTrialResearchIds(), true);
            } elseif (! $isActiveTrial && $user->hasAccessTo('research_desk')) {
                $isSubscriber = true;
                $isUnlocked = true;
            } elseif (! $isActiveTrial && $research->is_premium && $research->ticker) {
                $isUnlocked = \Illuminate\Support\Facades\DB::table('unlocked_research')
                    ->where('user_id', $user->id)
                    ->where('ticker', $research->ticker)
                    ->exists();
            }
        }

        if ($research->is_premium && !$isSubscriber && !$isUnlocked && $research->author_id !== auth()->id()) {
            abort(403, 'Anda belum memiliki akses untuk mengunduh laporan ini.');
        }

        if (!$research->pdf_path) {
            abort(404, 'File PDF tidak ditemukan.');
        }

        $absolutePath = \App\Services\ResearchPdf::resolve($research->pdf_path);

        if (!$absolutePath) {
            abort(404, 'File PDF tidak ditemukan di server.');
        }

        $pdf = new \App\Services\AlphaFpdi();
        $pdf->SetAutoPageBreak(false);
        
        try {
            $pageCount = $pdf->setSourceFile($absolutePath);
        } catch (\Exception $e) {
            // Jika ada error (misal versi PDF terlalu baru), kirim file asli saja
            return response()->download($absolutePath, $research->slug . '.pdf', ['Cache-Control' => 'private, no-store']);
        }

        $logoPath = public_path('images/logo.png');
        $userEmail = auth()->check() ? auth()->user()->email : 'Guest';
        $userName = auth()->check() ? auth()->user()->name : '';

        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $templateId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($templateId);

            $orientation = $size['width'] > $size['height'] ? 'L' : 'P';
            $pdf->AddPage($orientation, [$size['width'], $size['height']]);
            $pdf->useTemplate($templateId);

            // Diagonal Email Watermark (Tengah Halaman)
            $pdf->SetAlpha(0.15); // Transparan agar tidak menutupi tulisan
            $pdf->SetFont('Arial', 'B', 18);
            $pdf->SetTextColor(120, 120, 120);
            
            $centerX = $size['width'] / 2;
            $centerY = $size['height'] / 2;
            
            $pdf->Rotate(45, $centerX, $centerY);
            
            $watermarkText = $userEmail;
            $textWidth = $pdf->GetStringWidth($watermarkText);
            
            // Posisikan text agar pas di tengah (X = tengah - setengah lebar text, Y = tengah)
            $pdf->SetXY($centerX - ($textWidth / 2), $centerY);
            $pdf->Cell($textWidth, 10, $watermarkText, 0, 0, 'C');
            
            $pdf->Rotate(0); // Reset rotasi
            
            $pdf->SetAlpha(1); // Reset alpha
        }

        $filename = $research->slug ? $research->slug . '.pdf' : 'Katalog-Riset.pdf';
        
        // Output ke browser sebagai download
        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition('attachment', $filename, 'Katalog-Riset.pdf'),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Privacy Policy page (required for Google AdSense approval).
     */
    public function privacyPolicy()
    {
        $meta = [
            'title'       => 'Kebijakan Privasi | Avenir Research',
            'description' => 'Kebijakan privasi Avenir Research menjelaskan bagaimana kami mengumpulkan, menggunakan, dan melindungi data pribadi Anda serta penggunaan cookies dan layanan iklan Google AdSense.',
            'type'        => 'website',
        ];

        return \Inertia\Inertia::render('V2/PrivacyPolicy', compact('meta'));
    }

    /**
     * Terms of Service page (required for Google AdSense approval).
     */
    public function syaratPenggunaan()
    {
        $meta = [
            'title'       => 'Syarat & Ketentuan Penggunaan | Avenir Research',
            'description' => 'Syarat dan ketentuan penggunaan layanan Avenir Research. Harap baca dengan seksama sebelum menggunakan platform riset pasar modal kami.',
            'type'        => 'website',
        ];

        return \Inertia\Inertia::render('V2/SyaratPenggunaan', compact('meta'));
    }

    /**
     * Disclaimer page.
     */
    public function disclaimer()
    {
        $meta = [
            'title'       => 'Penafian (Disclaimer) | Avenir Research',
            'description' => 'Penafian resmi dan peringatan risiko Avenir Research. Seluruh riset, analisis emiten, data pasar, dan konten adalah sarana edukasi serta informasi, bukan ajakan membeli atau menjual efek.',
            'type'        => 'website',
        ];

        return \Inertia\Inertia::render('V2/Disclaimer', compact('meta'));
    }

    /**
     * Code of Ethics for Analysts page.
     */
    public function kodeEtikAnalis()
    {
        $meta = [
            'title'       => 'Kode Etik Analis & Pedoman Riset | Avenir Research',
            'description' => 'Kode Etik Analis dan Pedoman Riset Avenir Research. Standar integritas, independensi, pengungkapan benturan kepentingan (position disclosure), dan tata kelola analisis pasar modal.',
            'type'        => 'website',
        ];

        return \Inertia\Inertia::render('V2/KodeEtikAnalis', compact('meta'));
    }

    /**
     * Contact Us page (essential for Google AdSense compliance).
     */
    public function kontak()
    {
        $meta = [
            'title'       => 'Kontak Kami | Avenir Research',
            'description' => 'Hubungi tim riset dan redaksi Avenir Research untuk pertanyaan riset ekuitas, kerja sama institusional, bantuan langganan, dan korespondensi redaksi.',
            'type'        => 'website',
        ];

        return \Inertia\Inertia::render('V2/Contact', compact('meta'));
    }
}
