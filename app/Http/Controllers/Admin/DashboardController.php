<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdTrackingController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Services\GoogleAnalyticsDashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Display the admin dashboard home.
     */
    public function index()
    {
        $user = auth()->user();

        if (!$user->hasRole('admin')) {
            return Inertia::render('Admin/GenericDashboard', [
                'user' => $user
            ]);
        }

        $totalUsers = User::count();
        $newUsersThisMonth = User::whereMonth('created_at', now()->month)
                                 ->whereYear('created_at', now()->year)
                                 ->count();

        $paidUserIds = DB::table('payment_submissions')
            ->where('status', 'verified')
            ->pluck('user_id')
            ->unique();

        $activeSubscribers = DB::table('user_profiles')
            ->whereIn('user_id', $paidUserIds)
            ->where('is_subscriber', true)
            ->where(function($q) {
                $q->whereNull('subscription_ends_at')
                  ->orWhere('subscription_ends_at', '>=', now());
            })
            ->count();

        if ($activeSubscribers === 0 && $paidUserIds->count() > 0) {
            $activeSubscribers = DB::table('payment_submissions')
                ->where('status', 'verified')
                ->get()
                ->filter(function($sub) {
                    if (!$sub->verified_at || !$sub->durasi_hari) return true;
                    return \Carbon\Carbon::parse($sub->verified_at)->addDays($sub->durasi_hari)->isFuture();
                })
                ->pluck('user_id')
                ->unique()
                ->count();
        }

        $activeTrials = DB::table('user_profiles')
            ->whereNotIn('user_id', $paidUserIds)
            ->where('is_subscriber', true)
            ->where('subscription_ends_at', '>=', now())
            ->count();

        $totalMitra = DB::table('partners')->where('is_verified', true)->count();

        // ─── Website Traffic Counting Statistics (Excluding API & Admin) ───
        $adminUserIds = DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->whereIn('roles.name', ['admin', 'superadmin'])
            ->pluck('model_id')
            ->toArray();

        $basePageViewsQuery = DB::table('website_page_views')
            ->where('url', 'not like', '/api%')
            ->where('url', 'not like', 'api%')
            ->where('url', 'not like', '/admin%')
            ->where('url', 'not like', 'admin%')
            ->where('url', 'not like', '/mitra%')
            ->where('url', 'not like', 'mitra%')
            ->when(!empty($adminUserIds), function($q) use ($adminUserIds) {
                $q->where(function($sub) use ($adminUserIds) {
                    $sub->whereNull('user_id')
                        ->orWhereNotIn('user_id', $adminUserIds);
                });
            });

        $websiteViewsCount = (clone $basePageViewsQuery)->count();
        $websiteViewsToday = (clone $basePageViewsQuery)
            ->whereDate('created_at', now()->toDateString())
            ->count();
        $websiteViewsThisMonth = (clone $basePageViewsQuery)
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->count();
        $uniqueVisitorsCount = (clone $basePageViewsQuery)
            ->distinct('ip_address')
            ->count('ip_address');

        // Total combined pageviews (website pageviews + research/article views)
        $researchArticleViews = DB::table('research_view_logs')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
            ->count() 
            + DB::table('article_view_logs')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
            ->count();

        $totalViews = $websiteViewsCount + $researchArticleViews;

        $likesCount = DB::table('app_likes')->where('likeable_type', 'App\Models\Research')->count() + DB::table('app_likes')->where('likeable_type', 'App\Models\Article')->count();
        $commentsCount = DB::table('app_comments')->where('commentable_type', 'App\Models\Research')->count() + DB::table('app_comments')->where('commentable_type', 'App\Models\Article')->count() + DB::table('comments')->count();

        // ─── 30 Days Trend Data & Cumulative Accumulation Chart ───
        $trendData = [];
        $runningCumulativeTotal = 0;
        $runningResearchTotal = 0;
        $runningArticleTotal = 0;

        // Base cumulative initial total before 30 days window
        $baseTotalBefore30Days = (clone $basePageViewsQuery)
            ->where('created_at', '<', now()->subDays(29)->startOfDay())
            ->count();

        $runningCumulativeTotal = $baseTotalBefore30Days;

        for ($i = 29; $i >= 0; $i--) {
            $dateObj = now()->subDays($i);
            $date = $dateObj->format('Y-m-d');
            $dateLabel = $dateObj->format('d M');
            
            $countWeb = (clone $basePageViewsQuery)
                        ->whereDate('created_at', $date)
                        ->count();
            $countR = DB::table('research_view_logs')
                        ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
                        ->whereDate('created_at', $date)
                        ->count();
            $countA = DB::table('article_view_logs')
                        ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
                        ->whereDate('created_at', $date)
                        ->count();

            $dailyTotal = $countWeb + $countR + $countA;
            $runningCumulativeTotal += $dailyTotal;
            $runningResearchTotal += $countR;
            $runningArticleTotal += $countA;

            $trendData[] = [
                'date' => $dateLabel,
                'daily_views' => $dailyTotal,
                'research_views' => $countR,
                'article_views' => $countA,
                'cumulative_views' => $runningCumulativeTotal,
                'cumulative_research' => $runningResearchTotal,
                'cumulative_article' => $runningArticleTotal,
            ];
        }

        // Top 8 Visited Website Pages (Murni Halaman Website)
        $topPages = (clone $basePageViewsQuery)
            ->select('url', DB::raw('count(*) as views_count'))
            ->groupBy('url')
            ->orderByDesc('views_count')
            ->limit(8)
            ->get();

        // Top 10 Research (Excluded Admin/Internal Activity)
        $topResearchQuery = DB::table('research_view_logs')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
            ->select('research_id', DB::raw('count(*) as views_count'))
            ->groupBy('research_id')
            ->orderByDesc('views_count')
            ->limit(10)
            ->get();

        $topResearchIds = $topResearchQuery->pluck('research_id')->toArray();
        $topResearchModels = DB::table('research')
            ->leftJoin('users', 'research.author_id', '=', 'users.id')
            ->whereIn('research.id', $topResearchIds)
            ->select('research.id', 'research.title', 'research.ticker', 'users.name as author_name')
            ->get()
            ->keyBy('id');

        $topResearch = $topResearchQuery->map(function($view) use ($topResearchModels) {
            $meta = $topResearchModels->get($view->research_id);
            return [
                'id' => $view->research_id,
                'title' => $meta ? $meta->title : 'Unknown Research',
                'ticker' => $meta ? $meta->ticker : '-',
                'author_type' => $meta ? $meta->author_name : 'Tim Avenir',
                'views_count' => $view->views_count,
            ];
        });

        // Top Authors (Excluded Admin/Internal Activity)
        $topAuthorsQuery = DB::table('research_view_logs')
            ->join('research', 'research_view_logs.research_id', '=', 'research.id')
            ->leftJoin('users', 'research.author_id', '=', 'users.id')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('research_view_logs.user_id')->orWhereNotIn('research_view_logs.user_id', $adminUserIds)))
            ->select(DB::raw('COALESCE(users.name, "Tim Avenir") as author_display_name'), DB::raw('count(research_view_logs.id) as views_count'))
            ->groupBy('author_display_name')
            ->orderByDesc('views_count')
            ->limit(5)
            ->get();

        // Top 10 Articles (Excluded Admin/Internal Activity)
        $topArticlesQuery = DB::table('article_view_logs')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
            ->select('article_id', DB::raw('count(*) as views_count'))
            ->groupBy('article_id')
            ->orderByDesc('views_count')
            ->limit(10)
            ->get();

        $topArticlesIds = $topArticlesQuery->pluck('article_id')->toArray();
        $topArticlesModels = DB::table('articles')
            ->leftJoin('users', 'articles.user_id', '=', 'users.id')
            ->whereIn('articles.id', $topArticlesIds)
            ->select('articles.id', 'articles.title', 'users.name as author_name')
            ->get()
            ->keyBy('id');

        $topArticles = $topArticlesQuery->map(function($view) use ($topArticlesModels) {
            $meta = $topArticlesModels->get($view->article_id);
            return [
                'id' => $view->article_id,
                'title' => $meta ? $meta->title : 'Unknown Article',
                'author_type' => $meta ? $meta->author_name : 'Tim Avenir',
                'views_count' => $view->views_count,
            ];
        });

        // Heatmap Aktivitas
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $dayOfWeekSql = "CAST(strftime('%w', created_at) AS INTEGER) + 1";
            $hourOfDaySql = "CAST(strftime('%H', created_at) AS INTEGER)";
        } else {
            $dayOfWeekSql = "DAYOFWEEK(created_at)";
            $hourOfDaySql = "HOUR(created_at)";
        }

        $heatmapQuery = DB::table('research_view_logs')
            ->when(!empty($adminUserIds), fn($q) => $q->where(fn($sub) => $sub->whereNull('user_id')->orWhereNotIn('user_id', $adminUserIds)))
            ->select(
                DB::raw("{$dayOfWeekSql} as day_of_week"),
                DB::raw("{$hourOfDaySql} as hour_of_day"),
                DB::raw('count(*) as views_count')
            )
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('day_of_week', 'hour_of_day')
            ->get();

        // Financials (MRR approx)
        $mrr = DB::table('payment_submissions')
            ->where('status', 'verified')
            ->where('updated_at', '>=', now()->subDays(30))
            ->sum('nominal');

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'users_count' => $totalUsers,
                'new_users_this_month' => $newUsersThisMonth,
                'active_subscribers' => $activeSubscribers,
                'active_trials' => $activeTrials,
                'total_mitra' => $totalMitra,
                'total_views' => $totalViews,
                'website_views_today' => $websiteViewsToday,
                'website_views_month' => $websiteViewsThisMonth,
                'unique_visitors_count' => $uniqueVisitorsCount,
                'likes_count' => $likesCount,
                'comments_count' => $commentsCount,
                'trend_data' => $trendData,
                'top_pages' => $topPages,
                'top_research' => $topResearch,
                'top_articles' => $topArticles,
                'top_authors' => $topAuthorsQuery,
                'heatmap' => $heatmapQuery,
                'mrr' => $mrr,
            ],
            'recent_posts' => Post::with('category')->latest()->take(5)->get(),
            'google_audience' => app(GoogleAnalyticsDashboardService::class)->getAudienceReport(28),
            'google_search_console' => app(GoogleAnalyticsDashboardService::class)->getSearchConsoleReport(28, 'all'),
            'ad_performance' => AdTrackingController::getPerformanceSummary(28),
        ]);
    }

    /**
     * AJAX endpoint for interactive 7/28d & scope filtering on Admin Dashboard.
     */
    public function googleAnalytics(Request $request, GoogleAnalyticsDashboardService $googleService)
    {
        $days = in_array((int) $request->query('days', 28), [7, 28], true) ? (int) $request->query('days', 28) : 28;
        $scope = in_array((string) $request->query('scope', 'all'), ['all', 'news'], true) ? (string) $request->query('scope', 'all') : 'all';
        $forceRefresh = $request->boolean('refresh', false);

        return response()->json([
            'google_audience' => $googleService->getAudienceReport($days, $forceRefresh),
            'google_search_console' => $googleService->getSearchConsoleReport($days, $scope, $forceRefresh),
            'ad_performance' => AdTrackingController::getPerformanceSummary($days),
        ]);
    }
}
