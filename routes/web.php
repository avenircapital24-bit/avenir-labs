<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Auth\MigratedPasswordController;
use App\Http\Controllers\SitemapController;

// Public product overviews (no data or subscription endpoints).
Route::get('/produk/{slug}', [\App\Http\Controllers\ProductPageController::class, 'show'])
    ->whereIn('slug', \App\Http\Controllers\ProductPageController::SLUGS)->name('produk.show');

// SEO & Legal Routes
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap-{type}.xml', [SitemapController::class, 'section'])->where('type', '[a-zA-Z0-9_-]+')->name('sitemap.section');
Route::get('/feed/news', [SitemapController::class, 'newsFeed'])->name('feed.news');
Route::get('/news/feed', [SitemapController::class, 'newsFeed'])->name('news.feed');
Route::get('/feed', [SitemapController::class, 'newsFeed'])->name('feed');
Route::get('/rss', [SitemapController::class, 'newsFeed'])->name('rss');
Route::get('/og-thumb', [\App\Http\Controllers\OgImageController::class, 'show'])->name('og.thumb');
Route::get('/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy-policy');
Route::get('/syarat-penggunaan', [HomeController::class, 'syaratPenggunaan'])->name('syarat-penggunaan');
Route::get('/disclaimer', [HomeController::class, 'disclaimer'])->name('disclaimer');
Route::get('/kode-etik-analis', [HomeController::class, 'kodeEtikAnalis'])->name('kode-etik-analis');
Route::get('/kontak', [HomeController::class, 'kontak'])->name('kontak');
Route::get('/contact', fn() => redirect()->route('kontak', [], 301))->name('contact.alias');
Route::get('/webmail', function () {
    return redirect('https://researchavenir.com/webmail/');
})->name('webmail');
Route::any('/mail/{any?}', function () {
    return redirect('https://researchavenir.com/webmail/');
})->where('any', '.*');

// Claude & MCP OAuth Metadata & Handshake Endpoints
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource', [\App\Http\Controllers\Api\McpOAuthController::class, 'protectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp', [\App\Http\Controllers\Api\McpOAuthController::class, 'protectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/sse', [\App\Http\Controllers\Api\McpOAuthController::class, 'protectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-authorization-server', [\App\Http\Controllers\Api\McpOAuthController::class, 'authorizationServer']);
Route::match(['GET', 'OPTIONS'], '/.well-known/openid-configuration', [\App\Http\Controllers\Api\McpOAuthController::class, 'authorizationServer']);

Route::match(['POST', 'OPTIONS'], '/oauth/register', [\App\Http\Controllers\Api\McpOAuthController::class, 'register']);
Route::match(['GET', 'POST', 'OPTIONS'], '/oauth/authorize', [\App\Http\Controllers\Api\McpOAuthController::class, 'authorizeClaude']);
Route::match(['POST', 'OPTIONS'], '/oauth/token', [\App\Http\Controllers\Api\McpOAuthController::class, 'token']);

// OAuth 2.0 & RFC 9728 Discovery khusus Endpoint News MCP (/api/mcp/news/sse)
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/news/sse', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/news', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-authorization-server/oauth/news', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsAuthorizationServer']);
Route::match(['GET', 'OPTIONS'], '/oauth/news/.well-known/oauth-authorization-server', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsAuthorizationServer']);
Route::match(['POST', 'OPTIONS'], '/oauth/news/register', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsRegister']);
Route::match(['GET', 'POST', 'OPTIONS'], '/oauth/news/authorize', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsAuthorize']);
Route::match(['POST', 'OPTIONS'], '/oauth/news/token', [\App\Http\Controllers\Api\McpOAuthController::class, 'newsToken']);

// OAuth 2.0 & RFC 9728 Discovery khusus Endpoint Articles Editorial MCP (/api/mcp/articles/sse)
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/articles/sse', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/articles', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-authorization-server/oauth/articles', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesAuthorizationServer']);
Route::match(['GET', 'OPTIONS'], '/oauth/articles/.well-known/oauth-authorization-server', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesAuthorizationServer']);
Route::match(['POST', 'OPTIONS'], '/oauth/articles/register', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesRegister']);
Route::match(['GET', 'POST', 'OPTIONS'], '/oauth/articles/authorize', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesAuthorize']);
Route::match(['POST', 'OPTIONS'], '/oauth/articles/token', [\App\Http\Controllers\Api\McpOAuthController::class, 'articlesToken']);

// OAuth 2.0 & RFC 9728 Discovery khusus Endpoint Marketing MCP (/api/mcp/marketing/sse)
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/marketing/sse', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-protected-resource/api/mcp/marketing', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingProtectedResource']);
Route::match(['GET', 'OPTIONS'], '/.well-known/oauth-authorization-server/oauth/marketing', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingAuthorizationServer']);
Route::match(['GET', 'OPTIONS'], '/oauth/marketing/.well-known/oauth-authorization-server', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingAuthorizationServer']);
Route::match(['POST', 'OPTIONS'], '/oauth/marketing/register', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingRegister']);
Route::match(['GET', 'POST', 'OPTIONS'], '/oauth/marketing/authorize', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingAuthorize']);
Route::match(['POST', 'OPTIONS'], '/oauth/marketing/token', [\App\Http\Controllers\Api\McpOAuthController::class, 'marketingToken']);

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/katalog', [HomeController::class, 'katalog'])->name('katalog');
Route::get('/katalog/{slug}', [HomeController::class, 'katalogDetail'])->name('katalog.detail');
Route::get('/artikel', [HomeController::class, 'artikel'])->name('artikel');
Route::get('/artikel/{slug}', [HomeController::class, 'artikelDetail'])->name('artikel.detail');
Route::get('/news', [HomeController::class, 'news'])->name('news');
Route::get('/news/{slug}', [HomeController::class, 'newsDetail'])->name('news.detail');
// Use the web session so internal users can be excluded from ad counts.
Route::post('/api/ads/track', [\App\Http\Controllers\AdTrackingController::class, 'track'])
    ->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class)
    ->name('api.ads.track');
Route::match(['GET', 'POST'], '/email/unsubscribe', [\App\Http\Controllers\EmailUnsubscribeController::class, 'handle'])->name('email.unsubscribe');
Route::get('/api/market-chart/{symbol}', [HomeController::class, 'marketChartApi'])->name('api.market-chart');
Route::get('/api/emiten/{symbol}/financials', [\App\Http\Controllers\DeskBriefController::class, 'emitenFinancials'])->name('api.emiten.financials');
// Legacy /market URL 301 Redirect to Avenir Terminal
Route::get('/market', function (\Illuminate\Http\Request $request) {
    $sym = $request->query('search', $request->query('symbol', $request->query('s', $request->query('ticker', $request->query('code', $request->query('q', ''))))));
    $sym = strtoupper(trim((string)$sym));
    if (!empty($sym)) {
        return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($sym), 301);
    }
    return redirect()->to('/desk-brief/terminal', 301);
})->name('market.redirect');

Route::get('/market/{symbol}', function (\Illuminate\Http\Request $request, $symbol) {
    $sym = $symbol ?: $request->query('search', $request->query('symbol', $request->query('s', $request->query('ticker', $request->query('code', $request->query('q', ''))))));
    $sym = strtoupper(trim((string)$sym));
    if (!empty($sym)) {
        return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($sym), 301);
    }
    return redirect()->to('/desk-brief/terminal', 301);
})->name('market.symbol.redirect');

Route::get('/avenir-terminal', [\App\Http\Controllers\DeskBriefController::class, 'terminal'])
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->name('avenir-terminal');

// Legacy Vercel .html 301 Redirects (User & Search Engine Protection)
Route::get('/katalog.html', fn() => redirect('/katalog', 301))->name('legacy.katalog');
Route::get('/katalog-3.html', fn() => redirect('/katalog', 301))->name('legacy.katalog3');
Route::get('/artikel.html', fn() => redirect('/artikel', 301))->name('legacy.artikel');
Route::get('/news.html', fn() => redirect('/news', 301))->name('legacy.news');
Route::get('/index.html', fn() => redirect('/', 301))->name('legacy.index');
Route::get('/home.html', fn() => redirect('/', 301))->name('legacy.home');
Route::get('/tentang.html', fn() => redirect('/tentang', 301))->name('legacy.tentang');
Route::get('/mitra.html', fn() => redirect('/mitra', 301))->name('legacy.mitra');
Route::get('/langganan.html', fn() => redirect('/langganan', 301))->name('legacy.langganan');

Route::get('/{slug}.html', function ($slug) {
    $s = strtolower(trim($slug));
    if (in_array($s, ['katalog', 'katalog-3'])) return redirect('/katalog', 301);
    if ($s === 'artikel') return redirect('/artikel', 301);
    if ($s === 'news') return redirect('/news', 301);
    if (in_array($s, ['index', 'home'])) return redirect('/', 301);
    if ($s === 'tentang') return redirect('/tentang', 301);
    if ($s === 'mitra') return redirect('/mitra', 301);
    if ($s === 'langganan') return redirect('/langganan', 301);

    if (str_starts_with($s, 'news-')) {
        return redirect('/news/' . substr($slug, 5), 301);
    }
    if (str_starts_with($s, 'artikel-')) {
        return redirect('/artikel/' . substr($slug, 8), 301);
    }

    return redirect('/katalog/' . $slug, 301);
})->where('slug', '[a-zA-Z0-9_\-]+')->name('legacy.html.wildcard');

// Protected Routes (Memerlukan Login)
Route::middleware(['auth'])->group(function () {
    Route::post('/wa-group/track', function (\Illuminate\Http\Request $request) {
        $u = $request->user();
        if ($u && \Illuminate\Support\Facades\Schema::hasColumn('users', 'wa_group_joined_at')) {
            if (!$u->wa_group_joined_at) {
                $u->forceFill(['wa_group_joined_at' => now()])->save();
            }
        }
        return response()->json(['ok' => true]);
    })->name('wa-group.track');

    // Katalog Riset Detail & Download
    Route::get('/katalog/{id}/download', [HomeController::class, 'downloadKatalogPdf'])->name('katalog.download');
    Route::post('/katalog/{id}/comments', [\App\Http\Controllers\CommentController::class, 'store'])->name('comments.store');
    Route::post('/katalog/{id}/bookmark', [\App\Http\Controllers\BookmarkController::class, 'toggle'])->name('katalog.bookmark');
    Route::post('/artikel/{id}/bookmark', [\App\Http\Controllers\BookmarkController::class, 'toggleArticle'])->name('artikel.bookmark');
    Route::post('/news/{id}/bookmark', [\App\Http\Controllers\BookmarkController::class, 'toggleNews'])->name('news.bookmark');
    Route::get('/bookmarks', [\App\Http\Controllers\BookmarkController::class, 'index'])->name('bookmarks.index');
    Route::get('/tersimpan', fn() => redirect()->route('bookmarks.index'))->name('bookmarks.alias');

    // Market Intelligence is available only to verified, active subscribers.
    // hasActivePremium() also includes an active seven-day trial.
    Route::middleware(['verified', 'premium:desk_brief'])->group(function () {
        Route::get('/desk-brief', [\App\Http\Controllers\DeskBriefController::class, 'index'])->name('desk-brief.index');
        Route::get('/desk-brief/what-changed', [\App\Http\Controllers\DeskBriefController::class, 'whatChanged'])->name('desk-brief.what-changed');
        Route::get('/dashboard-makro/domestik', [\App\Http\Controllers\DashboardMakroController::class, 'domestik'])->name('dashboard-makro.domestik');
        Route::get('/dashboard-makro/global', [\App\Http\Controllers\DashboardMakroController::class, 'global'])->name('dashboard-makro.global');
        Route::get('/dashboard-makro/data/{wilayah}', [\App\Http\Controllers\DashboardMakroController::class, 'data'])->whereIn('wilayah', ['domestik', 'global'])->name('dashboard-makro.data');
        Route::get('/dashboard-makro/raw/domestik', [\App\Http\Controllers\DashboardMakroController::class, 'rawDomestik'])->name('dashboard-makro.raw.domestik');
        Route::get('/dashboard-makro/raw/global', [\App\Http\Controllers\DashboardMakroController::class, 'rawGlobal'])->name('dashboard-makro.raw.global');
        Route::get('/dashboard-makro/pasar-saham-data', [\App\Http\Controllers\DeskBriefController::class, 'data'])->name('dashboard-makro.pasar-saham-data');
        Route::get('/dashboard-makro/live-data', [\App\Http\Controllers\DashboardMakroController::class, 'liveData'])->name('dashboard-makro.live-data');
    });
    Route::middleware(['verified', 'premium:ownership'])->group(function () {
        Route::get('/desk-brief/ownership-intelligence', [\App\Http\Controllers\DeskBriefController::class, 'ownership'])->name('desk-brief.ownership');
        Route::get('/api/emiten/{symbol}/profile-ownership', [\App\Http\Controllers\DeskBriefController::class, 'emitenProfileOwnership'])->name('api.emiten.profile-ownership');
    });
    Route::middleware(['verified', 'premium:terminal'])->group(function () {
        Route::get('/desk-brief/terminal', [\App\Http\Controllers\DeskBriefController::class, 'terminal'])->name('desk-brief.terminal');
    });

    // Personal User Watchlist (Saham Favorit Pilihan User)
    Route::get('/watchlist', [\App\Http\Controllers\WatchlistController::class, 'myWatchlist'])->name('watchlist.index');
    Route::post('/watchlist/toggle/{tickerId}', [\App\Http\Controllers\WatchlistController::class, 'toggle'])->name('watchlist.toggle');

    // Subscription Actions
    Route::post('/langganan/trial', [HomeController::class, 'aktifkanTrial'])->middleware('verified')->name('langganan.trial');
    Route::post('/langganan/kirim', [HomeController::class, 'kirimPembayaran'])->name('langganan.kirim');

    // Interactions
    Route::post('/interaction/{type}/{id}/like', [\App\Http\Controllers\InteractionController::class, 'toggleLike'])->name('interaction.like');
    Route::post('/interaction/{type}/{id}/comment', [\App\Http\Controllers\InteractionController::class, 'addComment'])->name('interaction.comment');
});

require __DIR__ . '/my-avenir.php';

Route::get('/desk-brief-mockup', [\App\Http\Controllers\DeskBriefController::class, 'mockup'])
    ->middleware(['auth', 'verified', 'premium:desk_brief'])
    ->name('desk-brief.mockup');
Route::get('/desk-brief/ownership-intelligence-mockup', [\App\Http\Controllers\DeskBriefController::class, 'ownershipMockup'])
    ->middleware(['auth', 'verified', 'premium:ownership'])
    ->name('desk-brief.ownership-mockup');

// Menu Technical Labs (dulu Watchlist). Alamat dan nama akses premium tetap memakai watchlist
Route::get('/desk-brief/watchlist', [\App\Http\Controllers\WatchlistController::class, 'index'])
    ->middleware(['auth', 'verified', 'premium:watchlist'])
    ->name('desk-brief.watchlist');
Route::get('/api/watchlist/stock/{symbol}', [\App\Http\Controllers\WatchlistController::class, 'showStock'])
    ->middleware(['auth', 'verified', 'premium:watchlist'])
    ->name('watchlist.api.stock');
Route::middleware(['auth', 'verified', 'premium:watchlist'])->prefix('/api/watchlist')->name('watchlist.v3.')->group(function () {
    Route::post('/ai-assist', [\App\Http\Controllers\WatchlistV3Controller::class, 'analis'])->name('analis');
    Route::get('/v3/data/{bagian}', [\App\Http\Controllers\WatchlistV3Controller::class, 'data'])->whereIn('bagian', ['ai', 'investing', 'picks', 'pola'])->name('data');
    Route::get('/v3/{jenis}/{tanggal}', [\App\Http\Controllers\WatchlistV3Controller::class, 'harian'])->whereIn('jenis', ['hari', 'tesis'])->where('tanggal', '\d{4}-\d{2}-\d{2}')->name('harian');
    Route::get('/v3/saham/{symbol}', [\App\Http\Controllers\WatchlistV3Controller::class, 'saham'])->where('symbol', '[A-Za-z]{4}')->name('saham');
});

Route::middleware(['auth', 'verified', 'premium:ownership'])->group(function () {
    Route::get('/desk-brief/ownership-intelligence/data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getOwnershipData'])->name('desk-brief.ownership.public-data');
    Route::get('/desk-brief/ownership-intelligence/history', [\App\Http\Controllers\Admin\OwnershipController::class, 'getOwnershipHistoryData'])->name('desk-brief.ownership.history-data');
    Route::get('/desk-brief/ownership-intelligence/lbre-data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getLbreData'])->name('desk-brief.ownership.lbre-data');
    Route::get('/desk-brief/ownership-intelligence/eod-data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getEodData'])->name('desk-brief.ownership.eod-data');
    Route::get('/desk-brief/ownership-intelligence/via-data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getViaData'])->name('desk-brief.ownership.via-data');
    Route::get('/desk-brief/ownership-intelligence/konglo-data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getKongloData'])->name('desk-brief.ownership.konglo-data');
});

Route::middleware(['auth', 'verified', 'premium:terminal'])->prefix('api/terminal/assets')->group(function () {
    Route::get('/data.js', [\App\Http\Controllers\TerminalAssetController::class, 'data']);
    Route::get('/engine.js', [\App\Http\Controllers\TerminalAssetController::class, 'engine']);
    Route::get('/sinyal.json', [\App\Http\Controllers\TerminalAssetController::class, 'sinyal']);
    Route::get('/ticker/{code}.json', [\App\Http\Controllers\TerminalAssetController::class, 'ticker'])
        ->where('code', '[A-Za-z0-9^._-]{1,30}');
});

Route::get('/api/terminal/realtime-chart/{symbol}', [\App\Http\Controllers\DeskBriefController::class, 'realtimeChart'])
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->name('terminal.realtime-chart');

Route::middleware(['auth', 'verified', 'premium:terminal'])->group(function () {
    Route::get('/api/terminal/chart-drawings/{symbol}', [\App\Http\Controllers\Api\ChartDrawingController::class, 'show'])
        ->name('terminal.chart-drawings.show');
    Route::put('/api/terminal/chart-drawings/{symbol}', [\App\Http\Controllers\Api\ChartDrawingController::class, 'update'])
        ->name('terminal.chart-drawings.update');
    Route::get('/api/terminal/chart-indicators', [\App\Http\Controllers\Api\ChartDrawingController::class, 'showIndicators'])
        ->name('terminal.chart-indicators.show');
    Route::put('/api/terminal/chart-indicators', [\App\Http\Controllers\Api\ChartDrawingController::class, 'updateIndicators'])
        ->name('terminal.chart-indicators.update');
    Route::get('/api/terminal/chart-favorit', [\App\Http\Controllers\Api\ChartDrawingController::class, 'showFavorites'])
        ->name('terminal.chart-favorit.show');
    Route::put('/api/terminal/chart-favorit', [\App\Http\Controllers\Api\ChartDrawingController::class, 'updateFavorites'])
        ->name('terminal.chart-favorit.update');
    Route::get('/api/terminal/proyeksi/{symbol}', [\App\Http\Controllers\Api\ProyeksiHargaController::class, 'show'])
        ->name('terminal.proyeksi');
});

Route::get('/api/terminal/flow-sme/{symbol}', [\App\Http\Controllers\Api\AvenirTerminalFlowController::class, 'show'])
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->name('terminal.flow-sme');

Route::get('/api/terminal/laporan-keuangan/{symbol}', [\App\Http\Controllers\Api\LaporanKeuanganController::class, 'show'])
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->where('symbol', '[A-Za-z0-9]{2,8}')
    ->name('terminal.laporan-keuangan');

Route::get('/api/terminal/pembanding-return', \App\Http\Controllers\Api\PembandingReturnController::class)
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->name('terminal.pembanding-return');

Route::get('/api/terminal/content/{symbol}', [\App\Http\Controllers\Api\AvenirTerminalContentController::class, 'show'])
    ->middleware(['auth', 'verified', 'premium:terminal'])
    ->name('terminal.content');

// Market Tickers API for News Marquee
Route::get('/api/market-tickers', [\App\Http\Controllers\EmitenHubController::class, 'tickers'])->name('emiten.tickers');

// Public Ringkasan Saham & RRG 130-Day API
Route::get('/api/ringkasan-saham', [\App\Http\Controllers\Api\StockHistoricalController::class, 'index'])->name('api.ringkasan-saham.index');
Route::get('/api/ringkasan-saham/rrg', [\App\Http\Controllers\Api\StockHistoricalController::class, 'rrg'])->name('api.ringkasan-saham.rrg');

// Master Stock API — emiten list dengan sektor, sub-industry, logo (publik, no auth)
Route::get('/api/master-stocks', [\App\Http\Controllers\Admin\MasterStockController::class, 'apiList'])->name('master-stock.api-list');

// Legacy ticker URLs still redirect to Avenir Terminal.
Route::get('/emiten/{symbol}', function (\Illuminate\Http\Request $request, $symbol) {
    $sym = strtoupper(trim((string)$symbol));
    return redirect()->to('/desk-brief/terminal?symbol=' . urlencode($sym), 301);
})->name('emiten.show');
Route::get('/ki-brief', [\App\Http\Controllers\KIBriefController::class, 'index'])->name('ki-brief.index');
Route::get('/disclosure-radar', [\App\Http\Controllers\DisclosureController::class, 'index'])->name('disclosure.index');

Route::get('/p/{slug}', [\App\Http\Controllers\PageController::class, 'show'])->name('page.show');
Route::get('/tentang', [HomeController::class, 'tentang'])->name('tentang');
Route::get('/mitra', [HomeController::class, 'mitra'])->name('mitra');
Route::get('/mitra/profil/{contributor}', [HomeController::class, 'mitraProfile'])->name('mitra.profile.public');
Route::get('/mitra/contributor', function () {
    if (auth()->check() && auth()->user()->hasRole('mitra')) {
        return redirect()->route('mitra.dashboard');
    }
    return redirect()->route('mitra');
})->name('mitra.contributor');
Route::get('/langganan', [HomeController::class, 'langganan'])->name('langganan');


Route::post('/register', [AuthController::class, 'register']);

Route::get('/auth/google', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'redirect'])->name('google.login');
Route::get('/auth/google/callback', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'callback'])->name('google.callback');

Route::get('/dashboard', function () {
    $user = auth()->user();
    if ($user->hasRole('admin') || $user->hasRole('tim_internal')) {
        return redirect()->route('admin.dashboard');
    } elseif ($user->hasRole('mitra')) {
        return redirect()->route('mitra.dashboard');
    }
    // Redirect standard verified user to home (/)
    return redirect('/');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::match(['patch', 'post'], '/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Authenticated Mitra Register Routes
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/mitra/register', [\App\Http\Controllers\MitraController::class, 'create'])->name('mitra.register');
    Route::post('/mitra/register', [\App\Http\Controllers\MitraController::class, 'store'])->name('mitra.register.store');
});

// Authenticated Mitra Routes
Route::middleware(['auth'])->prefix('mitra')->name('mitra.')->group(function () {
    // Route mitra lainnya yang butuh role 'mitra'
    Route::middleware(['role:mitra', \App\Http\Middleware\BukaMitraBaru::class, \App\Http\Middleware\BukaTulisMitra::class])->group(function () {
        require __DIR__ . '/mitra-dasbor.php';
        require __DIR__ . '/mitra-tulis.php';
        Route::post('articles/upload-editor-image', [\App\Http\Controllers\Mitra\ArticleController::class, 'uploadEditorImage'])->name('articles.upload-image');
        Route::post('articles/upload-base64-image', [\App\Http\Controllers\Mitra\ArticleController::class, 'uploadBase64Image'])->name('articles.upload-base64');
        Route::delete('articles/bulk-delete', [\App\Http\Controllers\Mitra\ArticleController::class, 'bulkDestroy'])->name('articles.bulk-destroy');
        Route::patch('articles/{article}/toggle-editor-pick', [\App\Http\Controllers\Mitra\ArticleController::class, 'toggleEditorPick'])->name('articles.toggle-editor-pick');
        Route::resource('articles', \App\Http\Controllers\Mitra\ArticleController::class);

        Route::delete('researches/bulk-delete', [\App\Http\Controllers\Mitra\ResearchController::class, 'bulkDestroy'])->name('researches.bulk-destroy');
        Route::resource('researches', \App\Http\Controllers\Mitra\ResearchController::class);
        Route::get('/honor', [\App\Http\Controllers\Mitra\HonorController::class, 'index'])->name('honor');
        Route::get('/profile', [\App\Http\Controllers\MitraController::class, 'profile'])->name('profile');
    });
});


// Admin CMS Routes
Route::prefix('admin')->name('admin.')->group(function () {

    // Shared Routes for Admin & Tim Internal
    Route::middleware(['auth', 'role:admin|tim_internal', \App\Http\Middleware\BukaEditorBaru::class])->group(function () {
        Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('index');
        Route::get('/dashboard', [\App\Http\Controllers\Admin\Cms\HalamanController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard-lama', [DashboardController::class, 'index'])->name('dashboard.lama');
        require __DIR__ . '/admin-cms.php';
        Route::get('/dashboard/google-analytics', [DashboardController::class, 'googleAnalytics'])->name('dashboard.google-analytics');
        Route::get('/dashboard/ads-export', [\App\Http\Controllers\AdTrackingController::class, 'exportCsv'])->name('dashboard.ads-export');
        Route::post('/dashboard/ads-campaign', [\App\Http\Controllers\AdTrackingController::class, 'updateCampaign'])->name('dashboard.ads-campaign');

        // Katalog Riset
        Route::delete('katalog-riset/bulk-delete', [\App\Http\Controllers\Admin\ResearchController::class, 'bulkDestroy'])->name('katalog-riset.bulk-destroy');
        Route::post('katalog-riset/{katalog_riset}/approve', [\App\Http\Controllers\Admin\ResearchController::class, 'approve'])->name('katalog-riset.approve');
        Route::post('katalog-riset/{katalog_riset}/reject', [\App\Http\Controllers\Admin\ResearchController::class, 'reject'])->name('katalog-riset.reject');
        Route::resource('katalog-riset', \App\Http\Controllers\Admin\ResearchController::class);

        // News (Berita Pasar)
        Route::delete('news/bulk-delete', [\App\Http\Controllers\Admin\NewsController::class, 'bulkDestroy'])->name('news.bulk-destroy');
        Route::patch('news/{news}/toggle-featured', [\App\Http\Controllers\Admin\NewsController::class, 'toggleFeatured'])->name('news.toggle-featured');
        Route::resource('news', \App\Http\Controllers\Admin\NewsController::class);

        // Artikel Edukasi
        Route::post('articles/upload-editor-image', [\App\Http\Controllers\Admin\ArticleController::class, 'uploadEditorImage'])->name('articles.upload-image');
        Route::post('articles/upload-base64-image', [\App\Http\Controllers\Admin\ArticleController::class, 'uploadBase64Image'])->name('articles.upload-base64');
        Route::delete('articles/bulk-delete', [\App\Http\Controllers\Admin\ArticleController::class, 'bulkDestroy'])->name('articles.bulk-destroy');
        Route::patch('articles/{article}/toggle-editor-pick', [\App\Http\Controllers\Admin\ArticleController::class, 'toggleEditorPick'])->name('articles.toggle-editor-pick');
        Route::get('articles/{article}/preview', [\App\Http\Controllers\Admin\ArticleController::class, 'preview'])->name('articles.preview');
        Route::post('articles/{article}/quick-metadata', [\App\Http\Controllers\Admin\ArticleController::class, 'updateMetadata'])->name('articles.quick-metadata');
        Route::post('articles/{article}/approve', [\App\Http\Controllers\Admin\ArticleController::class, 'approve'])->name('articles.approve');
        Route::post('articles/{article}/reject', [\App\Http\Controllers\Admin\ArticleController::class, 'reject'])->name('articles.reject');
        Route::resource('articles', \App\Http\Controllers\Admin\ArticleController::class);

        // Posts & Categories
        Route::resource('posts', PostController::class);
        Route::post('categories', [PostController::class, 'storeCategory'])->name('categories.store');
        Route::delete('categories/{category}', [PostController::class, 'destroyCategory'])->name('categories.destroy');

        // Research Generator
        Route::get('/research-generator', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'index'])->name('research-generator.index');
        Route::get('/research-generator/create', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'create'])->name('research-generator.create');
        Route::post('/research-generator', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'store'])->name('research-generator.store');
        Route::get('/research-generator/{project}', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'show'])->name('research-generator.show');
        Route::post('/research-generator/{project}/generate', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'generate'])->name('research-generator.generate');
        Route::post('/research-generator/{project}/publish', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'publishToKatalog'])->name('research-generator.publish');
        Route::put('/research-generator/{project}/draft/{draft}', [\App\Http\Controllers\Admin\ResearchGeneratorController::class, 'updateDraft'])->name('research-generator.update-draft');

        // News Generator
        Route::get('/news-generator', [\App\Http\Controllers\Admin\NewsGeneratorController::class, 'index'])->name('news-generator.index');
        Route::post('/news-generator/generate', [\App\Http\Controllers\Admin\NewsGeneratorController::class, 'generate'])->name('news-generator.generate');
        Route::post('/news-generator/publish', [\App\Http\Controllers\Admin\NewsGeneratorController::class, 'publish'])->name('news-generator.publish');

        // Desk Brief
        Route::get('/desk-brief', [\App\Http\Controllers\Admin\DeskBriefController::class, 'index'])->name('desk-brief.index');
        Route::post('/desk-brief/upload-pdf', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadPdf'])->name('desk-brief.upload-pdf');
        Route::post('/desk-brief/upload-ihsg-csv', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadIhsgCsv'])->name('desk-brief.upload-ihsg-csv');
        Route::post('/desk-brief/upload-masterlist', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadMasterlist'])->name('desk-brief.upload-masterlist');
        Route::post('/desk-brief/upload-foreign-flow', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadForeignFlow'])->name('desk-brief.upload-foreign-flow');
        Route::post('/desk-brief/upload-ringkasan-saham', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadRingkasanSaham'])->name('desk-brief.upload-ringkasan-saham');
        Route::post('/desk-brief/upload-data-makro', [\App\Http\Controllers\Admin\DeskBriefController::class, 'uploadDataMakro'])->name('desk-brief.upload-data-makro');

        Route::get('/desk-brief/{id}/edit', [\App\Http\Controllers\Admin\DeskBriefController::class, 'edit'])->name('desk-brief.edit');
        Route::put('/desk-brief/{id}', [\App\Http\Controllers\Admin\DeskBriefController::class, 'update'])->name('desk-brief.update');
        Route::delete('/desk-brief/{id}', [\App\Http\Controllers\Admin\DeskBriefController::class, 'destroy'])->name('desk-brief.destroy');
        Route::post('/desk-brief/{id}/publish', [\App\Http\Controllers\Admin\DeskBriefController::class, 'publish'])->name('desk-brief.publish');
        Route::post('/desk-brief/tester/run', [\App\Http\Controllers\Admin\DeskBriefController::class, 'runTester'])->name('desk-brief.tester.run');

        // Order Desk (F1-F7 Avenir Picks & Investing - CMS Admin Inertia Vue)
        Route::get('/order-desk', [\App\Http\Controllers\OrderDeskController::class, 'index'])->name('order-desk.index');
        Route::get('/order-desk/standalone', [\App\Http\Controllers\Admin\OrderDeskController::class, 'index'])->name('order-desk.standalone');
        Route::get('/order-desk/data', [\App\Http\Controllers\Admin\OrderDeskController::class, 'getData'])->name('order-desk.data');
        Route::post('/order-desk/orders', [\App\Http\Controllers\Admin\OrderDeskController::class, 'saveOrder'])->name('order-desk.orders.save');
        Route::delete('/order-desk/orders/{id}', [\App\Http\Controllers\Admin\OrderDeskController::class, 'deleteOrder'])->name('order-desk.orders.delete');
        Route::post('/order-desk/config/{pf}', [\App\Http\Controllers\Admin\OrderDeskController::class, 'saveConfig'])->name('order-desk.config.save');
        Route::post('/order-desk/plans/{id}', [\App\Http\Controllers\Admin\OrderDeskController::class, 'savePlan'])->name('order-desk.plans.save');

        // Desk Brief - Ownership Intelligence
        Route::get('/desk-brief/ownership', [\App\Http\Controllers\Admin\OwnershipController::class, 'index'])->name('desk-brief.ownership.index');
        Route::get('/desk-brief/ownership/data', [\App\Http\Controllers\Admin\OwnershipController::class, 'getOwnershipData'])->name('desk-brief.ownership.data');
        Route::get('/desk-brief/ownership/download-konglo', [\App\Http\Controllers\Admin\OwnershipController::class, 'downloadMasterKonglo'])->name('desk-brief.ownership.download-konglo');
        Route::post('/desk-brief/ownership/upload', [\App\Http\Controllers\Admin\OwnershipController::class, 'upload'])->name('desk-brief.ownership.upload');
        Route::delete('/desk-brief/ownership/{id}', [\App\Http\Controllers\Admin\OwnershipController::class, 'destroy'])->name('desk-brief.ownership.destroy');
        Route::post('/desk-brief/ownership/manual', [\App\Http\Controllers\Admin\OwnershipController::class, 'storeManualInput'])->name('desk-brief.ownership.manual.store');
        Route::delete('/desk-brief/ownership/manual/{id}', [\App\Http\Controllers\Admin\OwnershipController::class, 'deleteManualInput'])->name('desk-brief.ownership.manual.destroy');
        Route::post('/desk-brief/ownership/manual/import', [\App\Http\Controllers\Admin\OwnershipController::class, 'importManualInputs'])->name('desk-brief.ownership.manual.import');

        // Master Stock (Emiten)
        Route::get('/master-stock', [\App\Http\Controllers\Admin\MasterStockController::class, 'index'])->name('master-stock.index');
        Route::get('/master-stock/{code}/financials', [\App\Http\Controllers\Admin\MasterStockController::class, 'getFinancialHistory'])->name('master-stock.financials');
        Route::post('/master-stock/import', [\App\Http\Controllers\Admin\MasterStockController::class, 'import'])->name('master-stock.import');
        Route::post('/master-stock/sync-logos', [\App\Http\Controllers\Admin\MasterStockController::class, 'syncLogos'])->name('master-stock.sync-logos');
        Route::post('/master-stock/sync-financials', [\App\Http\Controllers\Admin\MasterStockController::class, 'syncFinancials'])->name('master-stock.sync-financials');
        Route::put('/master-stock/{code}', [\App\Http\Controllers\Admin\MasterStockController::class, 'update'])->name('master-stock.update');
        Route::delete('/master-stock/{code}', [\App\Http\Controllers\Admin\MasterStockController::class, 'destroy'])->name('master-stock.destroy');

        // EOD Uploads
        Route::delete('/eod-uploads/bulk-delete', [\App\Http\Controllers\Admin\EodUploadController::class, 'bulkDestroy'])->name('eod-uploads.bulk-destroy');
        Route::get('/eod-uploads', [\App\Http\Controllers\Admin\EodUploadController::class, 'index'])->name('eod-uploads.index');
        Route::post('/eod-uploads', [\App\Http\Controllers\Admin\EodUploadController::class, 'store'])->name('eod-uploads.store');
        Route::put('/eod-uploads/{id}', [\App\Http\Controllers\Admin\EodUploadController::class, 'update'])->name('eod-uploads.update');
        Route::post('/eod-uploads/upload-ksei', [\App\Http\Controllers\Admin\EodUploadController::class, 'uploadKseiFile'])->name('eod-uploads.upload-ksei');
        Route::post('/eod-uploads/upload-broker-summary', [\App\Http\Controllers\Admin\EodUploadController::class, 'uploadBrokerSummary'])->name('eod-uploads.upload-broker-summary');
        Route::delete('/eod-uploads/{id}', [\App\Http\Controllers\Admin\EodUploadController::class, 'destroy'])->name('eod-uploads.destroy');
        Route::post('/eod-uploads/{id}/reprocess', [\App\Http\Controllers\Admin\EodUploadController::class, 'reprocess'])->name('eod-uploads.reprocess');
        Route::post('/eod-uploads/recalculate-watchlist', [\App\Http\Controllers\Admin\EodUploadController::class, 'recalculateWatchlist'])->name('eod-uploads.recalculate-watchlist');
        Route::post('/eod-uploads/rebuild-terminal', [\App\Http\Controllers\Admin\EodUploadController::class, 'rebuildTerminalDataset'])->name('eod-uploads.rebuild-terminal');
        Route::post('/eod-uploads/sectors-sync', [\App\Http\Controllers\Admin\EodUploadController::class, 'syncSectorsEmiten'])->name('eod-uploads.sectors-sync');
        Route::get('/eod-uploads/sectors/{code}/detail', [\App\Http\Controllers\Admin\EodUploadController::class, 'sectorsEmitenDetail'])->name('eod-uploads.sectors-detail');
        Route::get('/eod-uploads/broker-detail/{code}/{date}', [\App\Http\Controllers\Admin\EodUploadController::class, 'brokerSummaryDetail'])->name('eod-uploads.broker-detail');
        Route::get('/eod-uploads/broker-emiten-detail/{code}', [\App\Http\Controllers\Admin\EodUploadController::class, 'brokerEmitenDetail'])->name('eod-uploads.broker-emiten-detail');
        Route::delete('/eod-uploads/broker-delete', [\App\Http\Controllers\Admin\EodUploadController::class, 'brokerSummaryDelete'])->name('eod-uploads.broker-delete');
        Route::post('/eod-uploads/sync-broker-api', [\App\Http\Controllers\Admin\EodUploadController::class, 'syncBrokerFromApi'])->name('eod-uploads.sync-broker-api');
        Route::post('/eod-uploads/estimate-broker-tokens', [\App\Http\Controllers\Admin\EodUploadController::class, 'estimateBrokerTokens'])->name('eod-uploads.estimate-broker-tokens');

        // Financial Ratios Uploads & Sectors API Sync
        Route::get('/financial-ratios', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'index'])->name('financial-ratios.index');
        Route::get('/financial-ratios/export-missing', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'exportMissing'])->name('financial-ratios.export-missing');
        Route::post('/financial-ratios', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'store'])->name('financial-ratios.store');
        Route::post('/financial-ratios/{id}/retry', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'retry'])->name('financial-ratios.retry');
        Route::post('/financial-ratios/retry-all-failed', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'retryAllFailed'])->name('financial-ratios.retry-all-failed');
        Route::post('/financial-ratios/sectors-sync', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'syncSectorsEmiten'])->name('financial-ratios.sectors-sync');
        Route::get('/financial-ratios/sectors/{code}/detail', [\App\Http\Controllers\Admin\FinancialRatioUploadController::class, 'sectorsEmitenDetail'])->name('financial-ratios.sectors-detail');

        // MCP Connector & Sektor Engine
        Route::get('/mcp-connector', [\App\Http\Controllers\Admin\McpConnectorController::class, 'index'])->name('mcp-connector.index');
        Route::post('/mcp-connector/calculate', [\App\Http\Controllers\Admin\McpConnectorController::class, 'calculateSector'])->name('mcp-connector.calculate');
        Route::post('/mcp-connector/pe-distribution', [\App\Http\Controllers\Admin\McpConnectorController::class, 'peDistribution'])->name('mcp-connector.pe-distribution');


        // IDX Financial Reports Monitoring & Notification
        Route::get('/idx-financial-reports', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'index'])->name('idx-financial-reports.index');
        Route::post('/idx-financial-reports/fetch', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'fetch'])->name('idx-financial-reports.fetch');
        Route::patch('/idx-financial-reports/{id}/mark-read', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'markAsRead'])->name('idx-financial-reports.mark-read');
        Route::post('/idx-financial-reports/mark-selected-read', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'markSelectedAsRead'])->name('idx-financial-reports.mark-selected-read');
        Route::post('/idx-financial-reports/mark-all-read', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'markAllAsRead'])->name('idx-financial-reports.mark-all-read');
        Route::get('/idx-financial-reports/recent-unread', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'recentUnread'])->name('idx-financial-reports.recent-unread');
        Route::post('/idx-financial-reports/test-telegram', [\App\Http\Controllers\Admin\IdxFinancialReportController::class, 'testTelegram'])->name('idx-financial-reports.test-telegram');

        // Internal APIs
        Route::get('/api/stocks/{code}/historical', [\App\Http\Controllers\Api\StockHistoricalController::class, 'show'])->name('api.stocks.historical');

        // Email Marketing & Broadcasts (Brevo Integration)
        Route::get('/email-blasts/api/brevo-ping', [\App\Http\Controllers\Admin\EmailBlastController::class, 'brevoPing'])->name('email-blasts.brevo-ping');
        Route::post('/email-blasts/upload-image', [\App\Http\Controllers\Admin\EmailBlastController::class, 'uploadImage'])->name('email-blasts.upload-image');
        Route::post('/email-blasts/upload-attachment', [\App\Http\Controllers\Admin\EmailBlastController::class, 'uploadAttachment'])->name('email-blasts.upload-attachment');
        Route::post('/email-blasts/send-quick-test', [\App\Http\Controllers\Admin\EmailBlastController::class, 'sendQuickTest'])->name('email-blasts.send-quick-test');
        Route::post('/email-blasts/{email_blast}/send-test', [\App\Http\Controllers\Admin\EmailBlastController::class, 'sendTest'])->name('email-blasts.send-test');
        Route::post('/email-blasts/{email_blast}/dispatch', [\App\Http\Controllers\Admin\EmailBlastController::class, 'dispatchBlast'])->name('email-blasts.dispatch');
        Route::post('/email-blasts/{email_blast}/cancel', [\App\Http\Controllers\Admin\EmailBlastController::class, 'cancel'])->name('email-blasts.cancel');
        Route::resource('email-blasts', \App\Http\Controllers\Admin\EmailBlastController::class);

    });


    // Admin Only Routes
    Route::middleware(['auth', 'role:admin', \App\Http\Middleware\BukaEditorBaru::class])->group(function () {
        // Kurs Valuta USD/IDR (Frankfurter API & Manual Edit)
        Route::get('/exchange-rates', [\App\Http\Controllers\Admin\ExchangeRateController::class, 'index'])->name('exchange-rates.index');
        Route::post('/exchange-rates', [\App\Http\Controllers\Admin\ExchangeRateController::class, 'store'])->name('exchange-rates.store');
        Route::put('/exchange-rates/{id}', [\App\Http\Controllers\Admin\ExchangeRateController::class, 'update'])->name('exchange-rates.update');
        Route::post('/exchange-rates/sync-frankfurter', [\App\Http\Controllers\Admin\ExchangeRateController::class, 'syncFrankfurter'])->name('exchange-rates.sync');

        // AI Logs (Audit)
        Route::get('/ai-logs', [\App\Http\Controllers\Admin\AILogController::class, 'index'])->name('ai-logs.index');

        // Activity Logs
        Route::get('/activity-logs', [\App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('activity-logs.index');


        // Payments
        Route::get('/payments', [\App\Http\Controllers\Admin\PaymentController::class, 'index'])->name('payments.index');
        Route::post('/payments/{id}/verify', [\App\Http\Controllers\Admin\PaymentController::class, 'verify'])->name('payments.verify');
        Route::post('/payments/{id}/reject', [\App\Http\Controllers\Admin\PaymentController::class, 'reject'])->name('payments.reject');

        // Subscription Packages
        Route::get('/packages', [\App\Http\Controllers\Admin\SubscriptionPackageController::class, 'index'])->name('packages.index');
        Route::put('/packages/{id}', [\App\Http\Controllers\Admin\SubscriptionPackageController::class, 'update'])->name('packages.update');

        // Mitra Analis
        Route::get('/mitra', [\App\Http\Controllers\Admin\MitraController::class, 'index'])->name('mitra.index');
        Route::post('/mitra/provision', [\App\Http\Controllers\Admin\MitraController::class, 'provision'])->name('mitra.provision');
        Route::get('/mitra/{id}/statistik', [\App\Http\Controllers\Admin\MitraController::class, 'statistics'])->name('mitra.statistics');
        Route::get('/mitra/{id}/statistik/pdf', [\App\Http\Controllers\Admin\MitraController::class, 'exportPdf'])->name('mitra.statistics.pdf');
        Route::post('/mitra/{id}/payouts', [\App\Http\Controllers\Admin\MitraController::class, 'storePayout'])->name('mitra.payouts.store');
        Route::get('/mitra/payout-batches/{batchId}/proof', [\App\Http\Controllers\Admin\MitraController::class, 'downloadPayoutProof'])->name('mitra.payout-proofs.download');
        Route::put('/mitra/{id}/evaluasi/{contentType}/{contentId}', [\App\Http\Controllers\Admin\MitraController::class, 'updateEvaluation'])->name('mitra.evaluation.update');
        Route::post('/mitra/{id}/approve', [\App\Http\Controllers\Admin\MitraController::class, 'approve'])->name('mitra.approve');
        Route::post('/mitra/{id}/revoke', [\App\Http\Controllers\Admin\MitraController::class, 'revoke'])->name('mitra.revoke');
        Route::put('/mitra/{id}', [\App\Http\Controllers\Admin\MitraController::class, 'update'])->name('mitra.update');
        Route::delete('/mitra/{id}', [\App\Http\Controllers\Admin\MitraController::class, 'destroy'])->name('mitra.destroy');

        // Pool Mitra
        Route::get('/pool', [\App\Http\Controllers\Admin\PoolController::class, 'index'])->name('pool.index');
        Route::post('/pool', [\App\Http\Controllers\Admin\PoolController::class, 'store'])->name('pool.store');

        // Tim Internal
        Route::resource('tim-internal', \App\Http\Controllers\Admin\TimInternalController::class)->except(['create', 'show', 'edit']);

        // Users
        Route::get('/users/export', [\App\Http\Controllers\Admin\UserController::class, 'export'])->name('users.export');
        Route::get('/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
        Route::put('/users/{id}/role', [\App\Http\Controllers\Admin\UserController::class, 'updateRole'])->name('users.update-role');
        Route::put('/users/{id}/position', [\App\Http\Controllers\Admin\UserController::class, 'updatePosition'])->name('users.update-position');
        Route::put('/users/{id}/toggle-activation', [\App\Http\Controllers\Admin\UserController::class, 'toggleActivation'])->name('users.toggle-activation');
        Route::post('/users/{user}/toggle-wa-group', function (\App\Models\User $user) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'wa_group_joined_at')) {
                $user->forceFill([
                    'wa_group_joined_at' => $user->wa_group_joined_at ? null : now(),
                ])->save();
            }
            return back();
        })->name('users.toggle-wa-group');
        Route::post('/users/{user}/update-phone', function (\Illuminate\Http\Request $request, \App\Models\User $user) {
            $validated = $request->validate([
                'phone_number' => ['nullable', 'string', 'max:32'],
            ]);
            $phone = trim((string) ($validated['phone_number'] ?? ''));
            \Illuminate\Support\Facades\DB::table('user_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                ['phone_number' => $phone !== '' ? $phone : null, 'updated_at' => now()]
            );
            return back();
        })->name('users.update-phone');
        Route::delete('/users/bulk-destroy', [\App\Http\Controllers\Admin\UserController::class, 'bulkDestroy'])->name('users.bulk-destroy');
        Route::delete('/users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('users.destroy');

        // Notifications
        Route::get('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'store'])->name('notifications.store');
        Route::post('/notifications/{id}/blast', [\App\Http\Controllers\Admin\NotificationController::class, 'blast'])->name('notifications.blast');
        Route::put('/notifications/{id}', [\App\Http\Controllers\Admin\NotificationController::class, 'update'])->name('notifications.update');
        Route::delete('/notifications/{id}', [\App\Http\Controllers\Admin\NotificationController::class, 'destroy'])->name('notifications.destroy');

        // Settings
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

        // Pages
        Route::resource('pages', PageController::class);
        Route::put('pages/{page}/sections/{section}', [PageController::class, 'updateSection'])->name('pages.sections.update');

        // Emiten (Ticker)
        Route::post('/emitens/import', [\App\Http\Controllers\Admin\TickerController::class, 'import'])->name('emitens.import');
        Route::post('/emitens/generate-ai', [\App\Http\Controllers\Admin\TickerController::class, 'generateWithAI'])->name('emitens.generate-ai');
        Route::resource('emitens', \App\Http\Controllers\Admin\TickerController::class);
    });
});

require __DIR__ . '/auth.php';

Route::get('/mitra-pool-simulator', function () {
    $service = new \App\Services\Mitra\MitraPayoutService();
    $engine = new \App\Services\Mitra\MitraScoringEngine();

    $period = \App\Models\PartnerPayoutPeriod::firstOrCreate(
        ['period_month' => '2026-07-01'],
        ['net_subscription_revenue' => 25000000, 'pool_rate' => 0.20]
    );

    $partner1 = \App\Models\PartnerProfile::firstOrCreate(
        ['display_name' => 'Fikri Analyst (Demo)'],
        ['analyst_level' => 'Avenir Select Analyst']
    );

    $partner2 = \App\Models\PartnerProfile::firstOrCreate(
        ['display_name' => 'Hasan Analyst (Demo)'],
        ['analyst_level' => 'Contributor']
    );

    // Score calculation
    $score1 = $engine->calculateFinalScore(150, 80, 90, 50, 90, 'Equity Research', $partner1->analyst_level);
    $score2 = $engine->calculateFinalScore(80, 70, 50, 20, 80, 'Market Note', $partner2->analyst_level);

    $partnerScores = [
        $partner1->id => $score1,
        $partner2->id => $score2,
    ];

    $processedPeriod = $service->processPayoutPeriod($period, $partnerScores);
    $payouts = $processedPeriod->payouts()->with('partner')->get();

    $html = "<div style='font-family: Arial; padding: 40px;'>";
    $html .= "<h2>Avenir Mitra Pool Simulator (Demo)</h2>";
    $html .= "<p>Net Subscription Revenue: <b>Rp " . number_format($processedPeriod->net_subscription_revenue, 0, ',', '.') . "</b></p>";
    $html .= "<p>Mitra Pool Amount (20%): <b>Rp " . number_format($processedPeriod->mitra_pool_amount, 0, ',', '.') . "</b></p>";
    $html .= "<hr><table border='1' cellpadding='10' cellspacing='0' style='width: 100%; text-align: left;'>";
    $html .= "<tr style='background: #f4f4f4;'><th>Mitra Name</th><th>Analyst Level</th><th>Partner Score</th><th>Payout Amount</th></tr>";

    foreach ($payouts as $payout) {
        $html .= "<tr>";
        $html .= "<td>" . $payout->partner->display_name . "</td>";
        $html .= "<td>" . $payout->partner->analyst_level . "</td>";
        $html .= "<td>" . number_format($payout->partner_score, 2) . "</td>";
        $html .= "<td><b>Rp " . number_format($payout->payout_amount, 0, ',', '.') . "</b></td>";
        $html .= "</tr>";
    }

    $html .= "</table></div>";

    return $html;
});

// Helper route to completely clear cache on both server and browser
Route::get('/clear-cache', function () {
    @set_time_limit(60);
    \Illuminate\Support\Facades\Artisan::call('cache:clear');
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    \Illuminate\Support\Facades\Artisan::call('config:clear');
    \Illuminate\Support\Facades\Artisan::call('route:clear');

    $redirectUrl = url()->previous() !== url('/clear-cache') ? url()->previous() : '/';

    return response(
        '<html><head><title>Cache Cleared</title></head><body>' .
        '<script>' .
        'localStorage.clear();' .
        'sessionStorage.clear();' .
        'alert("Sistem: Cache Laravel & Browser HTTP Cache berhasil dibersihkan!");' .
        'window.location.href = "' . $redirectUrl . '";' .
        '</script>' .
        '</body></html>'
    )->withHeaders([
        'Clear-Site-Data' => '"cache"'
    ]);
});

require __DIR__.'/auth.php';
