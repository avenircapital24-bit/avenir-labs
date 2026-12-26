<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman admin lama yang sudah punya tampilan baru diarahkan ke sana, supaya tautan, bookmark, dan menu lama membuka yang baru.
 * ?lama=1 tetap membuka yang lama kalau sewaktu-waktu dibutuhkan.
 */
class BukaEditorBaru
{
    private const RUTE = [
        'admin.articles.create' => ['artikel', null],
        'admin.articles.edit' => ['artikel', 'article'],
        'admin.katalog-riset.create' => ['katalog', null],
        'admin.katalog-riset.edit' => ['katalog', 'katalog_riset'],
        'admin.news.create' => ['news', null],
        'admin.news.edit' => ['news', 'news'],
    ];

    /** Halaman di menu lama => alamat halamannya di dashboard baru. {nama} diisi nomor dari alamat lamanya. Yang belum punya tampilan baru tidak ada di sini. */
    private const HALAMAN = [
        'admin.dashboard.lama' => '',
        'admin.articles.index' => '#kelola-artikel',
        'admin.articles.show' => '#kelola-artikel-{article}',
        'admin.katalog-riset.index' => '#kelola-katalog',
        'admin.katalog-riset.show' => '#kelola-katalog-{katalog_riset}',
        'admin.news.index' => '#kelola-news',
        'admin.news.show' => '#kelola-news-{news}',
        'admin.idx-financial-reports.index' => '#kelola-lapkeu',
        'admin.master-stock.index' => '#kelola-master',
        'admin.emitens.index' => '#kelola-emiten',
        'admin.emitens.create' => '#kelola-emiten-isibaru',
        'admin.emitens.edit' => '#kelola-emiten-isi{emiten}',
        'admin.emitens.show' => '#kelola-emiten-lihat{emiten}',
        'admin.payments.index' => '#kelola-pembayaran',
        'admin.packages.index' => '#member-paket',
        'admin.users.index' => '#member-daftar',
        'admin.mitra.index' => '#kelola-mitra',
        'admin.pool.index' => '#konten-penulis',
        'admin.tim-internal.index' => '#kelola-tim',
        'admin.exchange-rates.index' => '#kelola-kurs',
        'admin.eod-uploads.index' => '#kelola-eod',
        'admin.financial-ratios.index' => '#kelola-rasio',
        'admin.settings.index' => '#kelola-setting',
        'admin.activity-logs.index' => '#sistem-log',
        'admin.ai-usage.index' => '#kelola-ai',
        'admin.ai-logs.index' => '#kelola-ai-audit',
        'admin.mcp-connector.index' => '#kelola-mcp',
        'admin.pages.index' => '#kelola-setting-halaman',
        'admin.pages.create' => '#kelola-setting-halamanbaru',
        'admin.pages.edit' => '#kelola-setting-halaman{page}',
        'admin.pages.show' => '#kelola-setting-halaman{page}',
        'admin.desk-brief.index' => '#kelola-deskbrief',
        'admin.desk-brief.edit' => '#kelola-deskbrief-{id}',
        'admin.desk-brief.ownership.index' => '#kelola-ownership',
        'admin.watchlist-recap.index' => '#kelola-rekap',
        'admin.email-blasts.index' => '#kelola-email',
        'admin.email-blasts.create' => '#kelola-emailtulis-baru',
        'admin.email-blasts.edit' => '#kelola-emailtulis-{email_blast}',
        'admin.email-blasts.show' => '#kelola-emaillihat-{email_blast}',
        'admin.notifications.index' => '#kelola-notifikasi',
        'admin.order-desk.index' => '#kelola-orderdesk',
        'admin.macro.index' => '#kelola-makro',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $nama = $request->route()?->getName();
        if (! config('cms.admin_baru') || $request->boolean('lama') || ! $request->isMethod('GET')) {
            return $next($request);
        }
        if (isset(self::HALAMAN[$nama]) && ! $this->masihDiHalamanLama($request)) {
            $ke = preg_replace_callback('/\{(\w+)\}/', fn ($m) => is_object($p = $request->route($m[1])) ? $p->getKey() : (int) $p, self::HALAMAN[$nama]);

            return Inertia::location(route('admin.dashboard').$ke);
        }
        $r = self::RUTE[$nama] ?? null;
        if (! $r) {
            return $next($request);
        }

        $id = $r[1] ? $request->route($r[1]) : 'baru';
        $id = is_object($id) ? $id->getKey() : $id;

        // Inertia::location memuat ulang halaman penuh, karena editornya bukan halaman Inertia
        return Inertia::location(route('admin.cms.tulis')."#{$r[0]}/{$id}");
    }

    /** Halaman lama yang dibuka dengan ?lama=1 tetap bisa dicari, disaring, dan diganti halamannya. Permintaan itu tidak membawa ?lama=1. */
    private function masihDiHalamanLama(Request $request): bool
    {
        return $request->header('X-Inertia') && parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) === '/'.$request->path();
    }
}
